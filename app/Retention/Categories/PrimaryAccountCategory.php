<?php

namespace App\Retention\Categories;

use App\Access\AccountDeletion;
use App\Access\AccountRights;
use App\Access\PrimaryAccessEnd;
use App\Models\TransitionRound;
use App\Models\User;
use App\Retention\OrganizationRetentionCategory;
use App\Retention\RetentionCount;
use App\Retention\RetentionDates;
use App\Support\Organization;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Zugänge der Primarschulen (primary_office, primary_office_admin; Entscheid 26.12.2026, Auflagen 960, 961, 1630), drei
 * Kategorien in einer Klasse; Regeln in {@see PrimaryAccessEnd}:
 *
 * - «primary_notice» ankündigen: 30 Tage vor dem Ende (Stichtag + 3 Monate) per E-Mail. Ohne Ankündigung endet kein Zugang;
 *   kommt sie später, verschiebt sich das Ende.
 * - «primary_lock» aussetzen: Zugang der Schulgemeinde am angekündigten Tag, Sitzungen beendet.
 * - «primary_accounts» löschen: persönliche Konten am angekündigten Tag, ausgesetzte Zugänge nach 12 Monaten, alle übrigen
 *   12 Monate nach der letzten Anmeldung (ohne Anmeldung: nach der Anlage). Profil und Rollenanträge gehen über den
 *   Fremdschlüssel mit, Verweise auf das Konto werden leer (SET NULL); der Bezug in Historie und Sicherheitsprotokoll wird
 *   entfernt (AccountDeletion). Zurückgestellt («andere Frist», Auflage 962), solange ein offener Lieferauftrag das Konto einlädt.
 *
 * Nie: Testpersonen und geschützte Konten (Auflage 85). Nachweis je Konto ohne Name, dazu die Zahlen in retention.deleted.
 */
final class PrimaryAccountCategory implements OrganizationRetentionCategory
{
    /** @param  'primary_notice'|'primary_lock'|'primary_accounts'  $key */
    public function __construct(private readonly string $key) {}

    public function key(): string
    {
        return $this->key;
    }

    public function process(CarbonImmutable $asOf, bool $apply): RetentionCount
    {
        $count = new RetentionCount;
        $round = $this->key === 'primary_notice' ? PrimaryAccessEnd::endingRound($asOf) : null;
        if ($this->key === 'primary_notice' && $round === null) {
            return $count;
        }
        foreach ($this->candidates($asOf, $round)->orderBy('id')->pluck('id') as $id) {
            if (! $apply) {
                $user = $this->candidates($asOf, $round)->whereKey($id)->first();
                if ($user instanceof User && $this->applies($user, $asOf)) {
                    $count->tally($this->hold($user, $asOf));
                }

                continue;
            }
            try {
                $reason = DB::transaction(function () use ($id, $asOf, $round): ?string {
                    $user = $this->candidates($asOf, $round)->whereKey($id)->lockForUpdate()->first();
                    if (! $user instanceof User || ! $this->applies($user, $asOf)) {
                        return 'gone';
                    }
                    $reason = $this->hold($user, $asOf);
                    if ($reason === null) {
                        $this->end($user, $asOf, $round);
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

    /** @return Builder<User> */
    private function candidates(CarbonImmutable $asOf, ?TransitionRound $round): Builder
    {
        // ausdrücklich nur die eigene Schule, nicht nur über den globalen Scope
        $query = AccountRights::primaryOffices()->where('organization_id', Organization::id())
            ->where('is_test_persona', false)
            ->where(fn (Builder $q) => $q->whereNull('protected_until')->orWhere('protected_until', '<=', $asOf));
        if ($round !== null) {
            return $query->whereNull('primary_access_ends_on')->whereNull('primary_access_paused_at')
                ->where('created_at', '<', RetentionDates::cutoff($round));
        }
        // «< morgen» statt «<= heute»: SQLite speichert das Datum mit Uhrzeit
        $ended = fn (Builder $q) => $q->whereNull('primary_access_paused_at')->where('primary_access_ends_on', '<', $asOf->addDay()->toDateString());
        if ($this->key === 'primary_lock') {
            return $query->where($ended);
        }
        $before = $asOf->subMonths(RetentionDates::int('primary_delete_months_after_login', 12));
        $paused = $asOf->subMonths(RetentionDates::int('primary_paused_months', 12));

        return $query->where(fn (Builder $q) => $q->where($ended)
            ->orWhere('primary_access_paused_at', '<=', $paused)
            ->orWhere(fn (Builder $unused) => $unused->whereNull('primary_access_paused_at')->whereNull('primary_access_ends_on')
                ->where(fn (Builder $n) => $n->where('last_login_on', '<=', $before->toDateString())
                    ->orWhere(fn (Builder $m) => $m->whereNull('last_login_on')->where('created_at', '<=', $before)))));
    }

    /**
     * Geschützt wie User::isProtectedAccount, aber zum Zeitpunkt $asOf statt jetzt: Vorschau und Lauf entscheiden
     * gleich (Auflage 85). Dazu, was sich nicht abfragen lässt: Zugang der Schulgemeinde oder persönliches Konto.
     */
    private function applies(User $user, CarbonImmutable $asOf): bool
    {
        if (AccountRights::isElevated($user) || ($user->protected_until !== null && $user->protected_until->gt($asOf))) {
            return false;
        }
        $running = $user->primary_access_ends_on !== null && $user->primary_access_paused_at === null;

        return match ($this->key) {
            'primary_notice' => ! PrimaryAccessEnd::invitedForNewer($user, $asOf),
            'primary_lock' => PrimaryAccessEnd::isMunicipalityAccess($user),
            default => ! $running || ! PrimaryAccessEnd::isMunicipalityAccess($user),
        };
    }

    private function hold(User $user, CarbonImmutable $asOf): ?string
    {
        if ($this->key !== 'primary_accounts') {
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

    private function end(User $user, CarbonImmutable $asOf, ?TransitionRound $round): void
    {
        if ($round !== null) {
            PrimaryAccessEnd::announce($user, $round, $asOf);

            return;
        }
        if (config('session.driver') === 'database') {
            DB::table((string) config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        }
        $this->key === 'primary_lock' ? PrimaryAccessEnd::pause($user) : AccountDeletion::delete($user, 'primary_staff.expired', ['via' => 'retention']);
    }
}
