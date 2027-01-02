<?php

namespace App\Console\Commands;

use App\Access\AccountAdministration;
use App\Access\AccountLog;
use App\Access\AuditHoldArea;
use App\Access\Ident\IdentAbsence;
use App\Access\Ident\IdentHeld;
use App\Access\Ident\IdentLinks;
use App\Access\Ident\IdentReturn;
use App\Access\Ident\IdentRoles;
use App\Access\PrimaryStaff;
use App\Access\RegistryAccounts;
use App\Access\RoleModel;
use App\Approvals\RealDataGate;
use App\Mail\AccountNoticeMail;
use App\Models\RoleRequest;
use App\Models\User;
use App\Testing\TestMode;
use App\Transition\Access\LeadAccounts;
use EduKSX\Core\Auth\PasswordRules;
use EduKSX\Core\Data\Actor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Lokales Konto der Verwaltung Sek anlegen, sein Passwort zurücksetzen oder es entsperren (Entscheid U6, #532). Gibt ein einmaliges Passwort
 * aus; den zweiten Faktor (TOTP) richtet die Person beim ersten Anmelden ein. Zurückgesetzt wird er nur über eduksx:zweiter-faktor. Keine Registrierung über die Oberfläche.
 * Sensible Rollen (school_head, special_needs, secretariat) nur mit --auftrag (Referenz des schriftlichen Auftrags, Auflage 84:
 * Geschäftsnummer, keine Namen), ebenso Konten mit einer Zuweisung für den Halt im Sicherheitsprotokoll (#415); die Referenz steht im Sicherheitsprotokoll. E-Mail nur aus den erlaubten Domains
 * (Administration › Einstellungen «Erlaubte Domains der Schule», #320). Ein Rollenwechsel setzt role_changed_at (Sperrfrist für Bestätigungen).
 */
class CreateAccountCommand extends Command
{
    protected $signature = 'registry:konto-anlegen
        {email : Dienstliche E-Mail-Adresse}
        {--name= : Anzeigename (Vorgabe: Teil vor dem @)}
        {--rolle= : Vorgabe für neue Konten reader, bei bestehenden bleibt die Rolle; reader, editor, admin, school_head, special_needs oder secretariat}
        {--zuruecksetzen : Bestehendes Konto: neues Passwort; der zweite Faktor bleibt (dafür eduksx:zweiter-faktor)}
        {--entsperren : Bestehendes, gesperrtes Konto öffnen, wenn es in der Benutzerverwaltung nicht geht; nur mit --auftrag}
        {--auftrag= : Referenz des schriftlichen Auftrags (Pflicht für school_head, special_needs, secretariat und Konten mit Zuweisung für den Halt)}
        {--person= : E-Mail-Adresse der Person der Schule, die das Zurücksetzen bzw. Entsperren beauftragt (Pflicht, wenn das Konto mit EduKSX-Ident verknüpft ist oder war oder nach einem Sicherheitsvorfall gesperrt wurde)}';

    protected $description = 'Lokales Konto der Verwaltung anlegen, Passwort zurücksetzen oder entsperren';

    public function handle(): int
    {
        $email = Str::lower(trim($this->text($this->argument('email'))));
        $given = $this->text($this->option('rolle'));
        $user = User::query()->where('email', $email)->first();
        $role = $given !== '' ? $given : $user->role ?? 'reader';
        $assigned = RoleModel::active();   // Rechte geben nur die Zuweisungen (#322 M18)
        if ($assigned && ! in_array($given, ['', 'reader'], true)) {
            $this->error('--rolle gibt es nicht mehr. '.RoleModel::moved().' Ohne Organisations-Admin siehe DEPLOY.md.');

            return self::FAILURE;
        }
        $validator = Validator::make(['email' => $email, 'role' => $role], [
            'email' => ['required', 'email', 'max:254'],
            'role' => $given === '' && $user !== null ? [] : ['required', 'in:'.implode(',', User::STAFF_ROLES)],
        ], [
            'role.in' => 'Rolle muss reader, editor, admin, school_head, special_needs oder secretariat sein.',
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        if (TestMode::inPersonaDomain($email)) {
            $this->error('Diese Domain ist für Testpersonen des Testmodus reserviert.');

            return self::FAILURE;
        }
        if (! AccountAdministration::isAllowedEmail($email)) {
            $this->error('Diese E-Mail-Domain ist nicht erlaubt. Erlaubt: '.implode(', ', AccountAdministration::allowedDomains()).'.');

            return self::FAILURE;
        }

        $mandate = trim($this->text($this->option('auftrag')));
        $sensitive = in_array($role, User::SENSITIVE_ROLES, true) && ! $assigned;
        if ($sensitive && mb_strlen($mandate) < 3) {
            $this->error('Für die Rolle '.$role.' ist --auftrag mit der Referenz des schriftlichen Auftrags nötig.');

            return self::FAILURE;
        }
        if ($mandate !== '' && preg_match(RoleRequest::REFERENCE_PATTERN, $mandate) !== 1) {
            $this->error('--auftrag: nur Geschäfts- oder Beschlussnummer (Buchstaben, Ziffern, Leerzeichen, Punkt, Schrägstrich, Bindestrich; höchstens 50 Zeichen), keine Namen.');

            return self::FAILURE;
        }

        if ($user?->isEmergency() === true) {
            $this->error('Das ist ein Notfallkonto. Dafür gibt es eduksx:notfallkonto.');

            return self::FAILURE;
        }
        if ($user === null && IdentRoles::leads()) {
            $this->error(IdentRoles::GRANTED_THERE);

            return self::FAILURE;
        }
        $password = $this->newPassword();

        if ($user !== null) {
            $unlock = (bool) $this->option('entsperren');
            if ($unlock === (bool) $this->option('zuruecksetzen')) {
                $this->error('Das Konto besteht schon. Mit --zuruecksetzen ein neues Passwort setzen oder mit --entsperren öffnen. Den zweiten Faktor setzt eduksx:zweiter-faktor zurück.');

                return self::FAILURE;
            }
            if ($unlock && ($user->isActive() || mb_strlen($mandate) < 3)) {
                $this->error($user->isActive() ? 'Das Konto ist nicht gesperrt.' : 'Für --entsperren ist --auftrag mit der Referenz des schriftlichen Auftrags nötig.');

                return self::FAILURE;
            }
            if (PrimaryStaff::isPending($user) || $user->primary_access_paused_at !== null) {
                $this->error('Der Zugang dieser Person ist noch nicht bestätigt oder ausgesetzt. Beides regelt die Seite «Schulgemeinde».');

                return self::FAILURE;
            }
            if (! $unlock && $user->isIdentOnly()) {
                $this->error(IdentLinks::ONLY_LOGIN);

                return self::FAILURE;
            }
            if ($user->lock_reason === IdentReturn::REPLACED && ! LeadAccounts::correctable($user)) {
                $this->error(AccountAdministration::REPLACED);

                return self::FAILURE;
            }
            if ($user->ident_held === IdentHeld::DELETE) {
                $this->error('EduKSX-Ident hat dieses Konto als gelöscht gemeldet. Zuerst entscheidet die Schule unter Administration › Benutzer › «Löschen».');

                return self::FAILURE;
            }
            if (IdentReturn::onlyByLogin($user)) {
                $this->error(AccountAdministration::returnByLogin($user));

                return self::FAILURE;
            }
            if (mb_strlen($mandate) < 3 && AuditHoldArea::assigned($user)) {
                $this->error('Dieses Konto hat eine Zuweisung für den Halt im Sicherheitsprotokoll. Dafür ist --auftrag mit der Referenz des schriftlichen Auftrags nötig.');

                return self::FAILURE;
            }
            if (IdentReturn::exhausted($user) || IdentReturn::reopening($user) !== null) {
                $this->error(IdentReturn::exhausted($user) ? AccountAdministration::NO_REOPENING : 'Dieses Konto wartet auf eine Anmeldung über EduKSX-Ident. Bitte zuerst unter Administration › Benutzer entsperren; dabei beginnt die Frist.');

                return self::FAILURE;
            }
            if (IdentAbsence::pauses($user)) {
                $this->error('Der Zugang ruht nach dem Bestandsabgleich mit EduKSX-Ident. Zuerst klären, ob das Konto dort noch besteht: Ein weiterer Abgleich (eduksx:bestandsabgleich) hebt die Ruhe auf, oder die Schule entscheidet unter Benutzer › «Behalten».');

                return self::FAILURE;
            }
            if (! $unlock && ! $user->isActive()) {
                $this->error('Das Konto ist gesperrt. Entsperren unter Administration › Benutzer; geht es dort nicht, mit --entsperren und --auftrag.');

                return self::FAILURE;
            }
            // nach einem Sicherheitsvorfall nennt der Betrieb, wer es beauftragt: nie die Person, die gesperrt hat (ZF9)
            $incident = $unlock && $user->lock_cause === 'suspected_misuse';
            $person = IdentLinks::mandators($user)->where('email', Str::lower(trim($this->text($this->option('person')))))->first();
            if (! $person instanceof User && (trim($this->text($this->option('person'))) !== '' || ((IdentLinks::needsMandator($user) || $incident || (! $unlock && RegistryAccounts::recentlyReset($user))) && IdentLinks::mandators($user)->exists()))) {
                $this->error('--person mit der E-Mail-Adresse eines anderen, aktiven Kontos der Verwaltung Sek angeben: die Person, die den Auftrag erteilt. Sie gibt eine neue Verknüpfung mit EduKSX-Ident nicht frei.');

                return self::FAILURE;
            }
            if ($incident && $person !== null && $person->id === $user->locked_by_id) {
                $this->error('Diese Person hat das Konto gesperrt. Den Auftrag zum Entsperren gibt eine andere.');

                return self::FAILURE;
            }
            if (! $unlock && $person !== null && ! RegistryAccounts::mayChangeCredentials($person, $user)) {
                $this->error('Diese Person hat vor kurzem den zweiten Faktor dieses Kontos zurückgesetzt. Den Auftrag für ein neues Passwort gibt eine andere.');

                return self::FAILURE;
            }
            $actor = $person !== null ? new Actor('user', $person->id) : null;
            if ($unlock) {
                // alle Prüfungen oben gelten nur für den gelesenen Stand
                $opened = DB::transaction(function () use ($user): bool {
                    $locked = User::query()->lockForUpdate()->find($user->id);
                    if (! $locked instanceof User || $locked->getAttributes() != $user->getAttributes()) {
                        return false;
                    }
                    IdentReturn::open($user, null);

                    return true;
                });
                if (! $opened) {
                    $this->error('Das Konto hat sich eben geändert. Bitte nochmals ausführen.');

                    return self::FAILURE;
                }
                AccountLog::log('account.enabled', $user->organization_id, $actor, ['user_id' => $user->id, 'via' => 'command'], $this->reason($mandate));
                AccountAdministration::notify($user, new AccountNoticeMail('enabled', $user->name));
                $this->info('Konto entsperrt. Passwort und zweiter Faktor sind unverändert.');

                return self::SUCCESS;
            }
            $previousRole = $user->role;
            $role = $assigned ? $previousRole : $role;
            $renewed = $previousRole !== $role || RoleModel::dormant($user);
            $user->forceFill([
                'password' => $password,
                'confirmed_email' => null,
                'email_unconfirmed_since' => null,   // Ausnahme (AD47): Notweg auf dem Server
                'role' => $role,
                'role_changed_at' => $renewed ? now() : $user->role_changed_at,
            ]);
            DB::transaction(function () use ($user, $person): void {
                $user->save();
                app(AccountAdministration::class)->endSessions($user);
                if ($person !== null) {
                    IdentLinks::noteMandator($user, $person);
                }
            });
            // ohne Person: PasswordLinks erkennt daran, dass kein Link zum Setzen offen ist
            AccountLog::log('password.reset', $user->organization_id, null, ['user_id' => $user->id], $this->reason($mandate));
            if ($renewed) {
                AccountLog::log('roles.changed', $user->organization_id, $actor, ['user_id' => $user->id, 'from' => $previousRole, 'to' => $role, 'via' => 'command'], $this->reason($mandate));
            }
            $this->info('Neues Passwort gesetzt.');
        } else {
            $name = trim($this->text($this->option('name')));
            $user = new User;
            $user->forceFill([
                'name' => $name !== '' ? mb_substr($name, 0, 120) : Str::before($email, '@'),
                'email' => $email,
                'password' => $password,
                'role' => $role,
                'role_changed_at' => now(),
            ]);
            $role === 'admin' ? RealDataGate::forServerCommand(fn (): bool => $user->save()) : $user->save();
            AccountLog::log('account.created', $user->organization_id, null, ['user_id' => $user->id, 'role' => $role], $this->reason($mandate));
            $this->info('Konto angelegt.');
        }

        $this->line($assigned ? 'Ohne Rechte, bis eine Funktion zugewiesen ist. '.RoleModel::moved() : 'Rolle: '.$role);
        $this->line('Einmaliges Passwort (wird nur jetzt angezeigt): '.$password);
        $this->line($user->hasTwoFactor()
            ? 'Der zweite Faktor bleibt. Ist er verloren: php artisan eduksx:zweiter-faktor '.$user->id.' --organisation='.$user->organization_id.' --auftrag=… --kuerzel=…'
            : 'Beim ersten Anmelden unter /anmelden richtet die Person den zweiten Faktor (TOTP) ein.');

        return self::SUCCESS;
    }

    /** Grund im Protokoll: Befehl und, falls angegeben, die Auftragsreferenz. */
    private function reason(string $mandate): string
    {
        return 'registry:konto-anlegen'.($mandate !== '' ? ', Auftrag '.mb_substr($mandate, 0, 100) : '');
    }

    private function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    /** Zufälliges Passwort nach PasswordRules (ohne Sonderzeichen, gut abzutippen). */
    private function newPassword(): string
    {
        do {
            $password = Str::password(24, true, true, false);
        } while (PasswordRules::isBlocked($password));

        return $password;
    }
}
