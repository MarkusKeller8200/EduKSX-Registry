<?php

namespace App\Access;

use App\Access\Ident\IdentRoles;
use App\Mail\AccountNoticeMail;
use App\Models\PrimaryOfficeProfile;
use App\Models\TransitionLeadBinding;
use App\Models\TransitionRound;
use App\Models\User;
use App\Retention\RetentionDates;
use App\Support\Organization;
use App\Transition\Access\TransitionCodes;
use Carbon\CarbonImmutable;
use EduKSX\Core\Access\AccessState;
use EduKSX\Core\Access\Assignment;
use EduKSX\Core\Access\Assignments;
use EduKSX\Core\Accounts\AccountManagement;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Federation\IdentityLinks;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Ende der Zugänge der Primarschulen nach einem Übertritt (Entscheid 26.12.2026, Auflage 1630):
 *
 * - Zugang der Schulgemeinde: das Konto mit der Funktions-E-Mail der Schulgemeinde. Es wird am angekündigten Tag ausgesetzt
 *   (gesperrt; Name, Angaben zur Person, Passwort, zweiter Faktor und Verknüpfung mit Ident gelöscht, Zuweisungen beendet). Die
 *   Einladung zum nächsten Lieferauftrag ersetzt es durch ein neues Konto mit derselben Adresse, damit nichts auf die nächste Person
 *   übergeht (#616); ohne Einladung wird es nach 12 Monaten gelöscht.
 * - persönliches Konto: jedes andere, auch ein gesperrtes. Es wird am angekündigten Tag gelöscht, weil im neuen Schuljahr
 *   andere Personen zuständig sein können.
 *
 * Führt EduKSX-Ident die Schule, kommen neue Leitungen nur noch über eine Einladung mit Ident. Darum enden die Zugänge dann erst,
 * wenn dieser Weg offen ist ({@see blockedByIdent()}), und werden immer gelöscht, nie ausgesetzt.
 *
 * Ein Konto gehört zum Übertritt, wenn es vor dessen Stichtag entstand und für keinen neueren eingeladen ist. Gleich endet ein
 * Konto nach 12 Monaten ohne Anmeldung. Jedes Ende wird 30 Tage vorher angekündigt.
 */
final class PrimaryAccessEnd
{
    public const PAUSE = 'pause';

    public const DELETE = 'delete';

    /** Tag, an dem die Zugänge zu diesem Übertritt enden sollen (Stichtag + 3 Monate). */
    public static function endsOn(TransitionRound $round): CarbonImmutable
    {
        return RetentionDates::cutoff($round)->addMonths(RetentionDates::int('primary_end_months_after_cutoff', 3));
    }

    public static function noticeDays(): int
    {
        return RetentionDates::int('primary_notice_days', 30);
    }

    /** Jüngster Übertritt, dessen Ende jetzt angekündigt werden muss. */
    public static function endingRound(CarbonImmutable $asOf): ?TransitionRound
    {
        return TransitionRound::query()->orderByDesc('school_year_start')->get()
            ->first(fn (TransitionRound $round): bool => $asOf->gte(self::endsOn($round)->subDays(self::noticeDays())));
    }

    /** Eingeladen für einen Übertritt, dessen Zugänge noch nicht enden, oder mit laufendem Zugang über EduKSX-Ident, auch einem angehaltenen (#510). */
    public static function invitedForNewer(User $user, CarbonImmutable $asOf): bool
    {
        if (TransitionLeadBinding::query()->where('user_id', $user->id)->where('ends_on', '>=', $asOf->toDateString())->exists()) {
            return true;
        }
        $rounds = DB::table('municipality_deliveries')->where('organization_id', $user->organization_id)
            ->where('invited_user_id', $user->id)->pluck('transition_round_id');

        return TransitionRound::query()->whereIn('id', $rounds)->get()
            ->contains(fn (TransitionRound $round): bool => $asOf->lt(self::endsOn($round)->subDays(self::noticeDays())));
    }

    /** Führt Ident die Schule ohne Weg für neue Leitungen, endet kein laufender Zugang: Die Schulgemeinde käme nicht mehr hinein. */
    public static function blockedByIdent(): bool
    {
        return IdentRoles::leads() && ! TransitionCodes::active();
    }

    /**
     * Zeile unter Administration › System (#616): Zusage in § 11 der Vereinbarung, dass die Zugänge enden.
     *
     * @return array{status: 'ok'|'warning', text: string}|null
     */
    public static function check(): ?array
    {
        if (! IdentRoles::leads()) {
            return null;
        }
        $count = AccountRights::primaryOffices()->where('organization_id', Organization::id())->where('is_test_persona', false)->whereNull('transition_linked_on')
            ->when(self::blockedByIdent(), fn (Builder $q) => $q->whereNull('disabled_at'))->count();   // gesperrte löscht der Lauf auch dann
        if ($count === 0) {
            return null;
        }

        return self::blockedByIdent()
            ? ['status' => 'warning', 'text' => "Bisherige Konten der Primarschulen: {$count}. Ihre Zugänge enden nicht von selbst, solange Leitungen nicht über EduKSX-Ident eingeladen werden können (REGISTRY_IDENT_TRANSITION_ACCESS). Nach dem Übertritt von Hand sperren."]
            : ['status' => 'ok', 'text' => "Bisherige Konten der Primarschulen: {$count}. Sie werden nach dem Übertritt angekündigt und gelöscht."];
    }

    /** Konto mit der Funktions-E-Mail der Schulgemeinde; gesperrte und Konten ohne eigenes Passwort gelten als persönlich. */
    public static function isMunicipalityAccess(User $user): bool
    {
        return self::hasMunicipalityAddress($user) && ($user->isActive() || $user->primary_access_paused_at !== null);
    }

    private static function hasMunicipalityAddress(User $user): bool
    {
        $contact = Str::lower(trim((string) $user->municipality?->contact_email));

        return $contact !== '' && $contact === Str::lower($user->email) && ! $user->isIdentOnly();
    }

    /** Seit 12 Monaten nicht angemeldet (ohne Anmeldung: seit der Anlage bzw. der Bestätigung), 30 Tage vorher gerechnet. */
    public static function unused(User $user, CarbonImmutable $asOf): bool
    {
        $since = $user->last_login_on ?? collect([$user->created_at, $user->primaryProfile?->confirmed_at])->filter()->max();

        return $since !== null && $asOf->gte(CarbonImmutable::instance($since)->setTimezone(RetentionDates::TIMEZONE)->startOfDay()
            ->addMonths(RetentionDates::int('primary_delete_months_after_login', 12))->subDays(self::noticeDays()));
    }

    /**
     * Ende festlegen und ankündigen, nie vor Ablauf der Ankündigungsfrist. Gesperrte und unbestätigte ohne Mail; öffnet oder
     * bestätigt sie jemand, fällt die Ankündigung weg (User::booted) und der nächste Lauf kündigt mit Mail an.
     */
    public static function announce(User $user, ?TransitionRound $round, CarbonImmutable $asOf): void
    {
        $day = $asOf->addDays(self::noticeDays())->startOfDay();
        if ($round !== null) {
            $day = $day->max(self::endsOn($round));
        }
        $end = self::endOf($user);
        $user->forceFill(['primary_access_ends_on' => $day->toDateString(), 'primary_access_end' => $end])->save();
        AccountLog::record('account.end_announced', $user->organization_id, ['user_id' => $user->id, 'end' => $end, 'ends_on' => $day->toDateString()]);
        if ($user->isActive() && ! $user->isUnconfirmed()) {
            Mail::to($user->email)->queue(new AccountNoticeMail($end === self::PAUSE ? 'primary_access_pause' : 'primary_access_deletion', $user->name, dueOn: $day->format('d.m.Y')));
        }
    }

    /** Der Grund für das Ende gilt nicht mehr: Ankündigung aufheben. */
    public static function withdraw(User $user): void
    {
        $user->forceFill(['primary_access_ends_on' => null, 'primary_access_end' => null])->save();
        AccountLog::record('account.end_withdrawn', $user->organization_id, ['user_id' => $user->id]);
    }

    /** Gilt noch, was angekündigt wurde? Nein, wenn die Funktions-E-Mail der Schulgemeinde seither geändert hat. */
    public static function stillAnnounced(User $user): bool
    {
        // am angekündigten Tag nur gesperrt ({@see lock()}): das Aussetzen steht noch aus und wird nicht zum Löschen
        $waiting = $user->primary_access_end === self::PAUSE && $user->disabled_at !== null && $user->locked_by_id === null && $user->lock_cause === null && $user->primary_access_ends_on !== null
            && $user->disabled_at->copy()->setTimezone(RetentionDates::TIMEZONE)->toDateString() >= $user->primary_access_ends_on->toDateString();

        return $user->primary_access_end === self::endOf($user, $waiting);
    }

    /** @return self::PAUSE|self::DELETE */
    private static function endOf(User $user, bool $waiting = false): string
    {
        return ($waiting ? self::hasMunicipalityAddress($user) : self::isMunicipalityAccess($user)) && ! IdentRoles::leads() ? self::PAUSE : self::DELETE;
    }

    /** Nur sperren, nichts leeren: bei eingeschränkter Bearbeitung (#506). Die Ankündigung bleibt, damit der Lauf das Konto wieder findet. */
    public static function lock(User $user, string $via = 'retention'): void
    {
        if ($user->disabled_at !== null) {
            return;
        }
        $user->forceFill(['disabled_at' => now()])->save();
        app(AccountAdministration::class)->endSessions($user);
        AccountLog::record('account.disabled', $user->organization_id, ['user_id' => $user->id, 'via' => $via] + ($user->primary_access_end === self::PAUSE ? ['paused' => true] : []));
    }

    public static function pause(User $user): void
    {
        IdentityLinks::forgetAccount($user->id);
        self::endAssignments($user);
        AccountManagement::forgetAccount($user->id);   // der Faktor entsteht mit der nächsten Einladung neu (#532)
        $user->forceFill([
            'name' => Str::limit('Schulverwaltung '.$user->municipality?->name, 100, ''),
            'password' => AccountAdministration::unusablePassword(),
            'two_factor_secret' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_last_step' => null,
            'last_login_on' => null,
            'disabled_at' => now(),
            'primary_access_ends_on' => null,
            'primary_access_end' => null,
            'primary_access_paused_at' => now(),
        ])->save();
        $user->primaryProfile?->forceFill(array_fill_keys(PrimaryOfficeProfile::EDITABLE, null))->save();
        AccountLog::record('account.disabled', $user->organization_id, ['user_id' => $user->id, 'via' => 'retention', 'paused' => true]);
    }

    /**
     * Offene Zuweisungen im neuen Rollenmodell beenden (#616), wie der Core eine ruhende beendet. Kein Entzug durch eine Person:
     * Der Grund ist die abgelaufene Frist, darum handelt das System.
     */
    private static function endAssignments(User $user): void
    {
        $rows = DB::table('access_assignments')->where('actor', Assignment::PERSON)->where('subject', $user->id)
            ->whereIn('state', [Assignments::REQUESTED, Assignments::ACTIVE, Assignments::SUSPENDED])->orderBy('id')->lockForUpdate()->get(['id', 'organization_id', 'state']);
        $now = now()->utc()->startOfSecond();
        foreach ($rows as $row) {
            $open = $row->state === Assignments::REQUESTED;
            DB::table('access_assignments')->where('id', $row->id)->update([
                ...($open ? ['state' => Assignments::REJECTED, 'decided_by_id' => 'system', 'decided_at' => $now] : ['state' => Assignments::REVOKED, 'ended_by_id' => 'system', 'ended_at' => $now]),
                'updated_at' => $now, 'updated_by_id' => 'system', 'lock_version' => DB::raw('lock_version + 1'),
            ]);
            if (AccessState::enabled() && AccessState::local()) {
                AccessState::record((string) $row->organization_id, AccessState::ASSIGNMENT, 'revoked', (string) $row->id);
            }
            SecurityLog::step($open ? 'access.assignment.rejected' : 'access.assignment.revoked', ['type' => 'assignment', 'id' => (string) $row->id], 'ok',
                (string) $row->organization_id, ['via' => 'retention'], null, Actor::system());
        }
    }
}
