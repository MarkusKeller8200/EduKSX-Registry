<?php

namespace App\Console\Commands;

use App\Models\User;
use EduKSX\Core\Auth\LocalLogin;
use EduKSX\Core\Auth\PasswordRules;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Lokales Konto der Verwaltung Sek anlegen bzw. zurücksetzen (Entscheid U6). Gibt ein einmaliges Passwort aus; den
 * zweiten Faktor (TOTP) richtet die Person beim ersten Anmelden ein. Keine Registrierung über die Oberfläche.
 * Sensible Rollen (school_head, special_needs) nur mit --auftrag (Referenz des schriftlichen Auftrags, Auflage 84);
 * die Referenz steht im Sicherheitsprotokoll.
 */
class CreateAccountCommand extends Command
{
    protected $signature = 'registry:konto-anlegen
        {email : Dienstliche E-Mail-Adresse}
        {--name= : Anzeigename (Vorgabe: Teil vor dem @)}
        {--rolle=reader : reader, editor, admin, school_head oder special_needs}
        {--zuruecksetzen : Bestehendes Konto: neues Passwort, zweiten Faktor neu einrichten}
        {--auftrag= : Referenz des schriftlichen Auftrags (Pflicht für school_head und special_needs)}';

    protected $description = 'Lokales Konto der Verwaltung anlegen oder zurücksetzen (einmaliges Passwort, TOTP beim ersten Anmelden)';

    public function handle(): int
    {
        $email = Str::lower(trim($this->text($this->argument('email'))));
        $role = $this->text($this->option('rolle'));
        $validator = Validator::make(['email' => $email, 'role' => $role], [
            'email' => ['required', 'email', 'max:254'],
            'role' => ['required', 'in:'.implode(',', User::ROLES)],
        ], [
            'role.in' => 'Rolle muss reader, editor, admin, school_head oder special_needs sein.',
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $mandate = trim($this->text($this->option('auftrag')));
        $sensitive = in_array($role, User::SENSITIVE_ROLES, true);
        if ($sensitive && mb_strlen($mandate) < 3) {
            $this->error('Für die Rolle '.$role.' ist --auftrag mit der Referenz des schriftlichen Auftrags nötig.');

            return self::FAILURE;
        }

        $password = $this->newPassword();
        $user = User::query()->where('email', $email)->first();

        if ($user !== null) {
            if (! $this->option('zuruecksetzen')) {
                $this->error('Das Konto besteht schon. Mit --zuruecksetzen neues Passwort und zweiten Faktor neu einrichten.');

                return self::FAILURE;
            }
            $previousRole = $user->role;
            $user->forceFill([
                'password' => $password,
                'role' => $role,
                'two_factor_secret' => null,
                'two_factor_confirmed_at' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_last_step' => null,
                'disabled_at' => null,
            ])->save();
            LocalLogin::log('password.reset', $user->organization_id, null, ['user_id' => $user->id], 'registry:konto-anlegen');
            LocalLogin::log('mfa.reset', $user->organization_id, null, ['user_id' => $user->id], 'registry:konto-anlegen');
            if ($previousRole !== $role) {
                LocalLogin::log('roles.changed', $user->organization_id, null, ['user_id' => $user->id, 'from' => $previousRole, 'to' => $role, 'via' => 'command'], $this->reason($mandate));
            }
            $this->info('Konto zurückgesetzt.');
        } else {
            $name = trim($this->text($this->option('name')));
            $user = User::query()->create([
                'name' => $name !== '' ? mb_substr($name, 0, 120) : Str::before($email, '@'),
                'email' => $email,
                'password' => $password,
                'role' => $role,
            ]);
            LocalLogin::log('account.created', $user->organization_id, null, ['user_id' => $user->id, 'role' => $role], $this->reason($mandate));
            $this->info('Konto angelegt.');
        }

        $this->line('Rolle: '.$role);
        $this->line('Einmaliges Passwort (wird nur jetzt angezeigt): '.$password);
        $this->line('Beim ersten Anmelden unter /anmelden richtet die Person den zweiten Faktor (TOTP) ein.');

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
