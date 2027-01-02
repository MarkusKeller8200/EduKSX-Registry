<?php

namespace App\Access\Ident;

use App\Access\AccountAdministration;
use App\Access\AccountLog;
use App\Mail\AccountNoticeMail;
use App\Models\User;
use App\Support\Organization;
use App\Support\RegistrySettings;
use App\Testing\TestMode;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Federation\AccountNotice;
use EduKSX\Core\Federation\ModuleAssignment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Neue Konten der Verwaltung Sek bei der ersten Anmeldung über EduKSX-Ident (#432, Plan C2 N1 bis N3). Ab Werk aus
 * (`REGISTRY_IDENT_NEW_ACCOUNTS`). Name und Adresse kommen erst nach der bestätigten Hinweisseite; das Konto hat weder ein
 * bekanntes Passwort noch einen eigenen zweiten Faktor ({@see User::isIdentOnly()}). Rechte gibt nur das Token je Sitzung.
 * Für eine gelöste, nicht freigegebene Verknüpfung weist der Core vorher ab (VK4, 1444).
 */
final class IdentNewAccounts
{
    /** Funktionen, die ein Konto begründen. `audit_hold` und `developer` allein genügen nicht; `emergency` vergibt nur der Server. */
    public const ROLES = [
        'reader', 'editor', 'secretariat', 'manager', 'technician', 'account_manager', 'school_head', 'special_needs', 'approver',
        'subject_access', 'primary_office_inviter', 'transition_access_reviewer',
    ];

    /** Funktion nur für den Halt im Sicherheitsprotokoll */
    public const HOLD = 'audit_hold';

    /** Entwicklermodus (#537): zeigt keine Daten und wirkt nie in Produktion, begründet darum allein kein Konto (§ 8 IDG) */
    public const DEVELOPER = 'developer';

    /** Personen einer Primarschulgemeinde brauchen eine Gemeinde und eine Bestätigung (#433). */
    public const EXCLUDED = ['primary_office', 'primary_staff_manager', 'primary_proposer', 'transition_teacher', 'delivery_reviewer', 'guest_entry_releaser', 'guest_code_issuer'];

    /** Angaben für ein neues Konto: der Anzeigename, wie ihn die Registry speichert, und die Adresse. */
    public const CLAIMS = ['email', 'name'];

    public static function wanted(): bool
    {
        return config(IdentRoles::SWITCH.'.enabled') === true && config(IdentRoles::SWITCH.'.new_accounts') === true;
    }

    /** @return list<string> was zum Einschalten fehlt */
    public static function problems(): array
    {
        return array_values(array_filter([
            IdentRoles::enabled() ? null : 'Rollen aus EduKSX-Ident sind nicht wirksam.',
            IdentRoles::leads() ? null : 'Die Schule ist EduKSX-Ident nicht zugeordnet.',
            AccountAdministration::allowedDomains() === [] ? 'Die erlaubten Domains der Schule fehlen (Administration › Einstellungen).' : null,
            RegistrySettings::privacyUrl() === null ? 'Der Datenschutzhinweis der Schule fehlt (Administration › Einstellungen).' : null,
        ]));
    }

    public static function enabled(): bool
    {
        return self::wanted() && self::problems() === [];
    }

    /** Begründet diese Zuweisung ein Konto der Verwaltung Sek (N1)? Auch für die Rückkehr nach einer Sperre (N13). */
    public static function qualifies(?ModuleAssignment $assignment): bool
    {
        return $assignment !== null
            && strtolower((string) $assignment->organizationId) === strtolower(Organization::id())
            && array_intersect($assignment->roles, self::ROLES) !== []
            && array_intersect($assignment->roles, self::EXCLUDED) === [];
    }

    /** @param  array<mixed>  $roles  Rollen der Registry aus dem Token: eine für den Halt, aber keine der Verwaltung Sek? */
    public static function onlyHold(array $roles): bool
    {
        return in_array(self::HOLD, $roles, true) && array_intersect($roles, self::ROLES) === [];
    }

    /** Hinweis vor dem Anlegen; null = kein Konto, es bleibt das Verknüpfen. */
    public static function notice(ModuleAssignment $assignment): ?AccountNotice
    {
        $url = RegistrySettings::privacyUrl();
        if (! self::enabled() || ! self::qualifies($assignment) || $url === null) {
            return null;
        }
        $contact = RegistrySettings::contact();

        return new AccountNotice(
            purpose: 'Die Schule führt mit der Registry den Übertritt in die Sekundarschule. Ihr Name zeigt, wer etwas bearbeitet hat. Die E-Mail-Adresse braucht es für Mitteilungen zu Ihrem Konto.',
            visibleTo: 'Personen der Schule, die mit der Registry arbeiten, soweit ihre Funktion es verlangt, und der technische Betrieb.',
            retention: 'Solange Sie eine Funktion in der Registry haben. Fällt sie weg oder melden Sie sich 12 Monate nicht an, sperrt die Registry das Konto; danach prüft die Schule die Löschung. Nachweise zu Ihren Bearbeitungen bleiben, solange sie nötig sind.',
            rights: 'Auskunft und Löschung verlangen Sie bei der zuständigen Stelle: '.$contact,
            correction: 'Falsche Angaben berichtigt die Administration der Registry. Zuständig: '.$contact,
            privacyUrl: $url,
        );
    }

    /**
     * Konto anlegen; in der Transaktion des Core, der es gleich danach verknüpft. Ersetzt es ausdrücklich ein bisheriges (VK4 a, #477),
     * darf es dessen Adresse übernehmen; das bisherige sperrt danach {@see IdentReplacement::retire()}.
     *
     * @param  array<string, ?string>  $profile
     */
    public static function create(#[\SensitiveParameter] array $profile, ModuleAssignment $assignment, ?string $replaces = null): ?User
    {
        $name = trim((string) ($profile['name'] ?? ''));
        $email = Str::lower(trim((string) ($profile['email'] ?? '')));
        if (! self::enabled() || ! self::qualifies($assignment) || $name === '' || mb_strlen($name) > 120 || ! self::usable($email, $replaces)) {
            return null;
        }
        if ($replaces !== null) {
            IdentReplacement::releaseAddress($replaces, $email);
        }
        $user = new User;
        $user->forceFill([
            'name' => $name,
            'email' => $email,
            'password' => AccountAdministration::unusablePassword(),
            'role' => 'reader',   // ohne Wirkung: Rechte gibt nur das Token (GR11)
            'ident_only_at' => now(),
        ])->save();
        AccountLog::log('account.created', $user->organization_id, Actor::system(), ['user_id' => $user->id, 'via' => IdentLogin::PROVIDER]);
        Mail::to($user->email)->queue((new AccountNoticeMail('ident_created', $user->name))->afterCommit());

        return $user;
    }

    /** Dienstliche Adresse, die noch zu keinem Konto gehört. Ohne Liste der Domains gilt keine (1447). */
    public static function usable(string $email, ?string $except = null): bool
    {
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false && mb_strlen($email) <= 254
            && AccountAdministration::allowedDomains() !== [] && AccountAdministration::isAllowedEmail($email)
            && ! TestMode::inPersonaDomain($email)
            && ! User::query()->whereRaw('lower(email) = ?', [$email])->when($except !== null, fn (Builder $q) => $q->whereKeyNot($except))->exists();
    }
}
