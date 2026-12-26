<?php

namespace App\Access;

use App\Mail\AccountNoticeMail;
use App\Models\PrimaryOfficeProfile;
use App\Models\TransitionRound;
use App\Models\User;
use App\Retention\RetentionDates;
use Carbon\CarbonImmutable;
use EduKSX\Core\Federation\IdentityLinks;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Ende der Zugänge der Primarschulen nach einem Übertritt (Entscheid 26.12.2026, Auflage 1630):
 *
 * - Zugang der Schulgemeinde: das Konto mit der Funktions-E-Mail der Schulgemeinde. Es wird am angekündigten Tag ausgesetzt
 *   (gesperrt; Name, Angaben zur Person, Passwort, zweiter Faktor und Verknüpfung mit Ident gelöscht). Die Einladung zum nächsten
 *   Lieferauftrag öffnet es wieder, längstens 12 Monate lang; danach wird es gelöscht.
 * - persönliches Konto: jedes andere, auch ein gesperrtes. Es wird am angekündigten Tag gelöscht, weil im neuen Schuljahr
 *   andere Personen zuständig sein können.
 *
 * Ein Konto gehört zum Übertritt, wenn es vor dessen Stichtag entstand und für keinen neueren eingeladen ist.
 */
final class PrimaryAccessEnd
{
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

    /** Eingeladen für einen Übertritt, dessen Zugänge noch nicht enden. */
    public static function invitedForNewer(User $user, CarbonImmutable $asOf): bool
    {
        $rounds = DB::table('municipality_deliveries')->where('organization_id', $user->organization_id)
            ->where('invited_user_id', $user->id)->pluck('transition_round_id');

        return TransitionRound::query()->whereIn('id', $rounds)->get()
            ->contains(fn (TransitionRound $round): bool => $asOf->lt(self::endsOn($round)->subDays(self::noticeDays())));
    }

    /** Konto mit der Funktions-E-Mail der Schulgemeinde; gesperrte und Konten ohne eigenes Passwort gelten als persönlich. */
    public static function isMunicipalityAccess(User $user): bool
    {
        $contact = Str::lower(trim((string) $user->municipality?->contact_email));

        return $contact !== '' && $contact === Str::lower($user->email) && ! $user->isIdentOnly()
            && ($user->isActive() || $user->primary_access_paused_at !== null);
    }

    /** Ende festlegen und ankündigen, frühestens nach Ablauf der Ankündigungsfrist. Gesperrte und unbestätigte ohne Mail. */
    public static function announce(User $user, TransitionRound $round, CarbonImmutable $asOf): void
    {
        $day = self::endsOn($round)->max($asOf->addDays(self::noticeDays())->startOfDay());
        $user->forceFill(['primary_access_ends_on' => $day->toDateString()])->save();
        $kind = self::isMunicipalityAccess($user) ? 'primary_access_pause' : 'primary_access_deletion';
        AccountLog::record('account.end_announced', $user->organization_id, ['user_id' => $user->id, 'kind' => $kind, 'ends_on' => $day->toDateString()]);
        if ($user->isActive() && ! $user->isUnconfirmed()) {
            Mail::to($user->email)->queue(new AccountNoticeMail($kind, $user->name, dueOn: $day->format('d.m.Y')));
        }
    }

    public static function pause(User $user): void
    {
        IdentityLinks::forgetAccount($user->id);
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
            'primary_access_paused_at' => now(),
        ])->save();
        $user->primaryProfile?->forceFill(array_fill_keys(PrimaryOfficeProfile::EDITABLE, null))->save();
        AccountLog::record('account.disabled', $user->organization_id, ['user_id' => $user->id, 'via' => 'retention', 'paused' => true]);
    }

    /** Mit der Einladung zum nächsten Übertritt: neuer Name, neues Passwort und neuer zweiter Faktor über den Link. */
    public static function reopen(User $user, User $actor, string $name): void
    {
        $user->forceFill([
            'name' => $name,
            // wie bei einem neuen Konto: ohne aktiven Admin der Gemeinde wird die eingeladene Person Admin (#159 Teil A)
            'role' => $user->municipality !== null && ! PrimaryStaff::hasActiveAdmin($user->municipality) ? User::PRIMARY_OFFICE_ADMIN : $user->role,
            'disabled_at' => null,
            'primary_access_ends_on' => null,
            'primary_access_paused_at' => null,
        ])->save();
        $user->primaryProfile?->forceFill(['confirmed_at' => now(), 'confirmed_by_id' => $actor->id])->save();
        AccountLog::log('account.enabled', $user->organization_id, AccountAdministration::actor($actor), ['user_id' => $user->id, 'via' => 'delivery_invitation']);
    }
}
