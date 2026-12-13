<?php

namespace App\Retention\Categories;

use App\Models\TransitionRound;
use App\Models\User;
use App\Retention\OrganizationRetentionCategory;
use App\Retention\RetentionCount;
use App\Retention\RetentionDates;
use App\Support\Organization;
use Carbon\CarbonImmutable;
use EduKSX\Core\Data\DataChanges;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Konten der Primar-Verwaltung (primary_office, primary_office_admin; Story 22-9, A7, Auflagen 258, 960, 961), zwei
 * Kategorien in einer Klasse:
 *
 * - «primary_lock» sperren (disabled_at): 3 Monate nach dem Stichtag der neuesten Einschulung der Schule (nicht im
 *   Papierkorb), sofern das Konto seit 3 Monaten unverändert ist (letzte Anmeldung, Anlage, Änderung, z. B. Entsperren
 *   durch die Sek). Sitzungen werden beendet. Ohne Einschulung wird nichts gesperrt.
 * - «primary_accounts» löschen: 12 Monate nach der letzten Anmeldung (ohne Anmeldung: nach der Anlage), gesperrt oder
 *   nicht. Profil und Rollenanträge gehen über den Fremdschlüssel mit, Verweise auf das Konto werden leer (SET NULL);
 *   der Bezug in der Historie wird pseudonymisiert (DataChanges::forget). Zurückgestellt («andere Frist», Auflage
 *   962), solange ein offener Lieferauftrag (nicht geliefert, Stichtag der Einschulung nicht erreicht) das Konto
 *   einlädt.
 *
 * Nie: Testpersonen und geschützte Konten (Auflage 85). Nachweis je Konto nur mit Konto-ID (account.disabled bzw.
 * primary_staff.expired, via «retention»), dazu die Zahlen in retention.deleted; nie Name oder Adresse.
 */
final class PrimaryAccountCategory implements OrganizationRetentionCategory
{
    public function __construct(private readonly bool $lock) {}

    public function key(): string
    {
        return $this->lock ? 'primary_lock' : 'primary_accounts';
    }

    public function process(CarbonImmutable $asOf, bool $apply): RetentionCount
    {
        $count = new RetentionCount;
        $query = $this->candidates($asOf);
        if ($query === null) {
            return $count;
        }
        foreach ($query->orderBy('id')->pluck('id') as $id) {
            if (! $apply) {
                $user = $this->candidates($asOf)?->whereKey($id)->first();
                if ($user instanceof User && ! self::shielded($user, $asOf)) {
                    $count->tally($this->hold($user, $asOf));
                }

                continue;
            }
            try {
                $reason = DB::transaction(function () use ($id, $asOf): ?string {
                    $user = $this->candidates($asOf)?->whereKey($id)->lockForUpdate()->first();
                    if (! $user instanceof User || self::shielded($user, $asOf)) {
                        return 'gone';
                    }
                    $reason = $this->hold($user, $asOf);
                    if ($reason === null) {
                        $this->lock ? $this->disable($user) : $this->erase($user);
                    }

                    return $reason;
                });
                if ($reason !== 'gone') {
                    $count->tally($reason);
                }
            } catch (Throwable $e) {
                $count->failed++;
                $count->errors[class_basename($e)] = true;
            }
        }

        return $count;
    }

    /** @return Builder<User>|null */
    private function candidates(CarbonImmutable $asOf): ?Builder
    {
        // ausdrücklich nur die eigene Schule, nicht nur über den globalen Scope
        $query = User::query()->where('organization_id', Organization::id())
            ->whereIn('role', User::PRIMARY_OFFICE_ROLES)->where('is_test_persona', false)
            ->where(fn (Builder $q) => $q->whereNull('protected_until')->orWhere('protected_until', '<=', $asOf));
        if (! $this->lock) {
            $before = $asOf->subMonths(RetentionDates::int('primary_delete_months_after_login', 12));

            return $query->where(fn (Builder $q) => $q->where('last_login_on', '<=', $before->toDateString())
                ->orWhere(fn (Builder $n) => $n->whereNull('last_login_on')->where('created_at', '<=', $before)));
        }
        $latest = TransitionRound::query()->where('organization_id', Organization::id())->orderByDesc('school_year_start')->first();
        $months = RetentionDates::int('primary_lock_months_after_cutoff', 3);
        if ($latest === null || $asOf->lt(RetentionDates::cutoff($latest)->addMonths($months))) {
            return null;
        }
        $before = $asOf->subMonths($months);

        return $query->whereNull('disabled_at')->where('created_at', '<=', $before)->where('updated_at', '<=', $before)
            ->where(fn (Builder $q) => $q->whereNull('last_login_on')->orWhere('last_login_on', '<=', $before->toDateString()));
    }

    /**
     * Geschützt wie User::isProtectedAccount, aber zum Zeitpunkt $asOf statt jetzt: Vorschau und Lauf entscheiden
     * gleich (Auflage 85).
     */
    private static function shielded(User $user, CarbonImmutable $asOf): bool
    {
        return in_array($user->role, User::ESCALATING_ROLES, true) || $user->role === User::TEST_ALL
            || ($user->protected_until !== null && $user->protected_until->gt($asOf));
    }

    private function hold(User $user, CarbonImmutable $asOf): ?string
    {
        if ($this->lock) {
            return null;
        }
        $invitations = DB::table('municipality_deliveries')->where('organization_id', Organization::id())
            ->where('invited_user_id', $user->id)->whereNull('delivered_at')->pluck('transition_round_id');
        foreach (TransitionRound::query()->whereIn('id', $invitations)->get() as $round) {
            if ($asOf->lt(RetentionDates::cutoff($round))) {
                return 'dependency';
            }
        }

        return null;
    }

    private function disable(User $user): void
    {
        $user->forceFill(['disabled_at' => now()])->save();
        self::endSessions($user);
        SecurityLog::record('account.disabled', $user->organization_id, ['user_id' => $user->id, 'via' => 'retention']);
    }

    private function erase(User $user): void
    {
        SecurityLog::record('primary_staff.expired', $user->organization_id, ['user_id' => $user->id, 'via' => 'retention']);
        self::endSessions($user);
        DataChanges::forget($user->id);
        $user->delete();
    }

    private static function endSessions(User $user): void
    {
        if (config('session.driver') === 'database') {
            DB::table((string) config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        }
    }
}
