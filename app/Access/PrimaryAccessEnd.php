<?php

namespace App\Access;

use App\Mail\AccountNoticeMail;
use App\Models\PrimaryOfficeProfile;
use App\Models\TransitionRound;
use App\Models\User;
use App\Retention\RetentionDates;
use Carbon\CarbonImmutable;
use EduKSX\Core\Accounts\AccountManagement;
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
        $end = self::isMunicipalityAccess($user) ? self::PAUSE : self::DELETE;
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
        return ($user->primary_access_end === self::PAUSE) === self::isMunicipalityAccess($user);
    }

    public static function pause(User $user): void
    {
        IdentityLinks::forgetAccount($user->id);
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
}
