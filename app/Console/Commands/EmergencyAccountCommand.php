<?php

namespace App\Console\Commands;

use App\Access\EmergencyAccounts;
use App\Access\RoleModel;
use App\Models\RoleRequest;
use App\Models\User;
use EduKSX\Core\Access\AssignmentRefused;
use EduKSX\Core\Access\PlatformAssignments;
use EduKSX\Core\Auth\PasswordRules;
use EduKSX\Core\Auth\Totp;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Notfallkonten anlegen, zurücksetzen, sperren und entfernen (#432 R21, NK1–NK4): nur auf dem Server und auf Auftrag.
 * Zugangsdaten erscheinen einmal auf der Konsole; gespeichert wird erst, wenn der Code aus der App stimmt.
 */
class EmergencyAccountCommand extends Command
{
    protected $signature = 'registry:notfallkonto
        {aktion : status, anlegen, zuruecksetzen, sperren oder entfernen}
        {nummer? : 1 oder 2}
        {--auftrag= : Geschäftsnummer des schriftlichen Auftrags (Pflicht, ausser bei status)}';

    protected $description = 'Die zwei Notfallkonten für den Ausfall von EduKSX-Ident verwalten';

    private const ATTEMPTS = 3;

    public function handle(): int
    {
        $action = (string) $this->argument('aktion');
        if ($action === 'status') {
            return $this->status();
        }
        $number = (int) $this->argument('nummer');
        $reference = trim(is_string($this->option('auftrag')) ? $this->option('auftrag') : '');
        $user = in_array($number, EmergencyAccounts::NUMBERS, true) ? EmergencyAccounts::find($number) : null;
        $problem = match (true) {
            ! in_array($action, ['anlegen', 'zuruecksetzen', 'sperren', 'entfernen'], true) => 'Aktion: status, anlegen, zuruecksetzen, sperren oder entfernen.',
            ! in_array($number, EmergencyAccounts::NUMBERS, true) => 'Nummer: 1 oder 2.',
            mb_strlen($reference) < 3 || preg_match(RoleRequest::REFERENCE_PATTERN, $reference) !== 1 => '--auftrag: Geschäfts- oder Beschlussnummer angeben (höchstens 50 Zeichen), keine Namen.',
            preg_match(PlatformAssignments::REFERENCE_PATTERN, $reference) !== 1 => '--auftrag: '.PlatformAssignments::REFERENCE_HINT,   // vor den Zugangsdaten
            $action === 'entfernen' && ! RoleModel::active() => 'Entfernen geht nur im neuen Rollenmodell. Sperren geht immer.',
            $action === 'anlegen' && $user !== null => EmergencyAccounts::label($number).' besteht schon. Neue Zugangsdaten gibt es mit «zuruecksetzen».',
            $action !== 'anlegen' && $user === null => EmergencyAccounts::label($number).' besteht nicht.',
            default => null,
        };
        if ($problem !== null) {
            $this->error($problem);

            return self::FAILURE;
        }
        try {
            return $user !== null && $action !== 'zuruecksetzen' ? $this->end($action, $user, $reference) : $this->issue($number, $reference);
        } catch (AssignmentRefused $e) {
            foreach ($e->problems as $text) {
                $this->error($text);
            }

            return self::FAILURE;
        }
    }

    private function status(): int
    {
        foreach (EmergencyAccounts::NUMBERS as $number) {
            $user = EmergencyAccounts::find($number);
            $this->line(EmergencyAccounts::label($number).': '.match (true) {
                $user === null => 'nicht eingerichtet',
                ! $user->isActive() => 'gesperrt',
                default => (EmergencyAccounts::isReady($user) ? 'bereit' : 'ohne Recht, bitte zurücksetzen').($user->last_login_on !== null ? ', letzte Anmeldung am '.$user->last_login_on->format('d.m.Y') : ''),
            });
        }
        foreach (EmergencyAccounts::problems() as $problem) {
            $this->warn($problem);
        }

        return EmergencyAccounts::problems() === [] && EmergencyAccounts::ready() ? self::SUCCESS : self::FAILURE;
    }

    private function end(string $action, User $user, string $reference): int
    {
        if ($action === 'sperren') {
            $withdrawn = EmergencyAccounts::lock($user, $reference);
            $this->info($user->name.' gesperrt, Sitzungen beendet.');
            if (! $withdrawn) {
                $this->warn('Die Rolle liess sich nicht entziehen. Sie wirkt nicht, solange das Konto gesperrt ist. Im neuen Rollenmodell nochmals sperren.');
            }

            return self::SUCCESS;
        }
        if ($this->input->isInteractive() && ! $this->confirm($user->name.' endgültig entfernen?')) {
            return self::FAILURE;
        }
        EmergencyAccounts::remove($user, $reference);
        $this->info($user->name.' entfernt.');

        return self::SUCCESS;
    }

    private function issue(int $number, string $reference): int
    {
        $problems = EmergencyAccounts::problems();
        if (! $this->input->isInteractive()) {
            $problems[] = 'Der Befehl fragt nach dem Code aus der App und braucht darum eine Eingabe am Bildschirm.';
        }
        if ($problems !== []) {
            foreach ($problems as $problem) {
                $this->error($problem);
            }

            return self::FAILURE;
        }
        $login = EmergencyAccounts::loginName($number);
        $password = $this->newPassword();
        $secret = Totp::secret();
        $this->info(EmergencyAccounts::label($number).': Zugangsdaten, nur jetzt sichtbar');
        $this->line('Anmeldename: '.$login);
        $this->line('Passwort: '.$password);
        $this->line('Schlüssel für die Authenticator-App: '.trim(chunk_split($secret, 4, ' ')));
        $this->line('Passwort und Schlüssel getrennt und versiegelt hinterlegen, danach die Konsole leeren.');

        for ($attempt = 0; $attempt < self::ATTEMPTS; $attempt++) {
            $code = $this->ask('Code aus der App');
            $step = is_string($code) ? Totp::verify($secret, $code) : null;
            if ($step !== null) {
                EmergencyAccounts::store($number, ['login' => $login, 'password' => $password, 'secret' => $secret, 'step' => $step], $reference);
                $this->info(EmergencyAccounts::label($number).' ist bereit. Die Meldung geht an die Funktionsadressen.');

                return self::SUCCESS;
            }
            $this->error('Der Code stimmt nicht.');
        }
        $this->error('Abgebrochen, nichts gespeichert. Die angezeigten Zugangsdaten gelten nicht.');

        return self::FAILURE;
    }

    private function newPassword(): string
    {
        do {
            $password = Str::password(24, true, true, false);
        } while (PasswordRules::isBlocked($password));

        return $password;
    }
}
