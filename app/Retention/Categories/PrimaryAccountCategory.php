<?php

namespace App\Retention\Categories;

use App\Access\AccountDeletion;
use App\Access\AccountRights;
use App\Access\PrimaryAccessEnd;
use App\Models\TransitionRound;
use App\Models\User;
use App\Retention\OrganizationRetentionCategory;
use App\Retention\RestrictionHold;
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
 * - «primary_accounts» löschen: am angekündigten Tag persönliche Konten, nach 12 Monaten ausgesetzte Zugänge. Profil und
 *   Rollenanträge gehen über den Fremdschlüssel mit, Verweise auf das Konto werden leer (SET NULL); der Bezug in Historie und
 *   Sicherheitsprotokoll wird entfernt (AccountDeletion).
 * - «primary_lock» aussetzen: am angekündigten Tag der Zugang der Schulgemeinde, Sitzungen beendet.
 * - «primary_notice» ankündigen: 30 Tage vor dem Ende per E-Mail. Ohne Ankündigung endet kein Zugang; kommt sie später,
 *   verschiebt sich das Ende. Hat sich seither geändert, was geschehen soll, wird neu angekündigt; fällt der Grund weg
 *   (Anmeldung, neue Einladung), fällt auch die Ankündigung weg.
 *
 * Nie: Testpersonen und geschützte Konten (Auflage 85), Konten mit einer Einladung für einen neueren Übertritt. Führt
 * EduKSX-Ident die Schule, endet ein laufender Zugang erst, wenn sich Leitungen über Ident einladen lassen (#433, #616). Nachweis je Konto ohne
 * Name, dazu die Zahlen in retention.deleted.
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
        $round = PrimaryAccessEnd::endingRound($asOf);
        foreach ($this->candidates($asOf)->orderBy('id')->pluck('id') as $id) {
            if (! $apply) {
                $user = $this->candidates($asOf)->whereKey($id)->first();
                if ($user instanceof User && $this->applies($user, $asOf, $round)) {
                    $count->tally($this->key !== 'primary_notice' && RestrictionHold::pending(RestrictionHold::ACCOUNTS, $user->id, $asOf) ? 'restricted' : null);
                }

                continue;
            }
            try {
                $done = DB::transaction(function () use ($id, $asOf, $round, $count): bool {
                    $user = $this->candidates($asOf)->whereKey($id)->lockForUpdate()->first();
                    if (! $user instanceof User) {
                        return false;
                    }
                    if ($this->key === 'primary_notice' && $user->primary_access_ends_on !== null && ! $this->due($user, $asOf, $round)) {
                        // seither angemeldet oder neu eingeladen: ohne neue Ankündigung endet später nichts
                        PrimaryAccessEnd::withdraw($user);

                        return false;
                    }
                    if (! $this->applies($user, $asOf, $round)) {
                        return false;
                    }
                    if ($this->key !== 'primary_notice' && RestrictionHold::pending(RestrictionHold::ACCOUNTS, $user->id, $asOf)) {
                        // der Zugang endet am angekündigten Tag, nur Leeren und Löschen warten (#506)
                        PrimaryAccessEnd::lock($user);
                        $count->deferredRestricted++;

                        return false;
                    }
                    $this->end($user, $asOf, $round);

                    return true;
                });
                if ($done) {
                    $count->tally(null);
                }
            } catch (Throwable $e) {
                $count->failed++;
                $count->errors[class_basename($e)] = true;
            }
        }

        return $count;
    }

    /** @return Builder<User> */
    private function candidates(CarbonImmutable $asOf): Builder
    {
        // ausdrücklich nur die eigene Schule, nicht nur über den globalen Scope
        $query = AccountRights::primaryOffices()->where('organization_id', Organization::id())
            ->where('is_test_persona', false)
            ->whereNull('transition_linked_on')   // aus einem Zugang über Ident entstanden: LeadAccounts::prune()
            ->where(fn (Builder $q) => $q->whereNull('protected_until')->orWhere('protected_until', '<=', $asOf));
        // «< morgen» statt «<= heute»: SQLite speichert das Datum mit Uhrzeit
        $ended = fn (Builder $q) => $q->whereNull('primary_access_paused_at')->where('primary_access_ends_on', '<', $asOf->addDay()->toDateString());

        return match ($this->key) {
            'primary_notice' => $query->whereNull('primary_access_paused_at'),
            'primary_lock' => $query->where($ended)->where('primary_access_end', PrimaryAccessEnd::PAUSE),
            default => $query->where(fn (Builder $q) => $q
                ->where(fn (Builder $e) => $e->where($ended)->where('primary_access_end', PrimaryAccessEnd::DELETE))
                ->orWhere('primary_access_paused_at', '<=', $asOf->subMonths(RetentionDates::int('primary_paused_months', 12)))),
        };
    }

    /** Geschützt wie User::isProtectedAccount, aber zum Zeitpunkt $asOf: Vorschau und Lauf entscheiden gleich (Auflage 85). */
    private function applies(User $user, CarbonImmutable $asOf, ?TransitionRound $round): bool
    {
        if (AccountRights::isElevated($user) || ($user->protected_until !== null && $user->protected_until->gt($asOf))) {
            return false;
        }
        if ($user->primary_access_paused_at !== null) {
            return true;   // nur «primary_accounts» wählt sie aus
        }
        if (! $this->due($user, $asOf, $round)) {
            return false;
        }
        if ($this->key !== 'primary_notice') {
            return PrimaryAccessEnd::stillAnnounced($user);
        }

        return $user->primary_access_ends_on === null || ! PrimaryAccessEnd::stillAnnounced($user);
    }

    /** Soll der laufende Zugang enden? Gilt für die Ankündigung und nochmals am angekündigten Tag. */
    private function due(User $user, CarbonImmutable $asOf, ?TransitionRound $round): bool
    {
        if (($user->isActive() && PrimaryAccessEnd::blockedByIdent()) || PrimaryAccessEnd::invitedForNewer($user, $asOf)) {
            return false;
        }

        return ($round !== null && $user->created_at?->lt(RetentionDates::cutoff($round)) === true) || PrimaryAccessEnd::unused($user, $asOf);
    }

    private function end(User $user, CarbonImmutable $asOf, ?TransitionRound $round): void
    {
        if ($this->key === 'primary_notice') {
            PrimaryAccessEnd::announce($user, $round, $asOf);

            return;
        }
        if (config('session.driver') === 'database') {
            DB::table((string) config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        }
        $this->key === 'primary_lock' ? PrimaryAccessEnd::pause($user) : AccountDeletion::delete($user, 'primary_staff.expired', ['via' => 'retention']);
    }
}
