<?php

namespace App\Console\Commands;

use App\Models\RoleRequest;
use App\Models\User;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Zusatzrolle «Auskunft» je Person zuweisen oder entziehen (#23, Entscheid U60, Datenschutz-Auflage 949). Nur für
 * aktive Konten der Verwaltung Sek (nicht Primar-Verwaltung, keine Testpersonen). Zuweisen nur mit --auftrag
 * (Geschäfts- oder Beschlussnummer, keine Namen, wie Auflage 84); die Referenz steht im Sicherheitsprotokoll. Ein
 * Wechsel der Hauptrolle entzieht die Zusatzrolle automatisch (User::booted).
 */
class SubjectAccessRoleCommand extends Command
{
    protected $signature = 'registry:auskunft-rolle
        {email : Dienstliche E-Mail-Adresse des Kontos}
        {--auftrag= : Referenz des schriftlichen Auftrags (Pflicht beim Zuweisen)}
        {--entziehen : Zusatzrolle entziehen}';

    protected $description = 'Zusatzrolle «Auskunft» (Recht subject_access.export) einem Konto der Verwaltung Sek zuweisen oder entziehen';

    public function handle(): int
    {
        $email = Str::lower(trim(is_string($this->argument('email')) ? $this->argument('email') : ''));
        $user = User::query()->where('email', $email)->first();
        if ($user === null) {
            $this->error('Kein Konto mit dieser E-Mail-Adresse.');

            return self::FAILURE;
        }
        $mandate = trim(is_string($this->option('auftrag')) ? $this->option('auftrag') : '');
        if ($mandate !== '' && preg_match(RoleRequest::REFERENCE_PATTERN, $mandate) !== 1) {
            $this->error('--auftrag: nur Geschäfts- oder Beschlussnummer (Buchstaben, Ziffern, Leerzeichen, Punkt, Schrägstrich, Bindestrich; höchstens 50 Zeichen), keine Namen.');

            return self::FAILURE;
        }

        if ($this->option('entziehen')) {
            if ($user->subject_access_at === null) {
                $this->info('Das Konto hat die Zusatzrolle «Auskunft» nicht.');

                return self::SUCCESS;
            }
            $user->forceFill(['subject_access_at' => null])->save();
            SecurityLog::record('subject_access.role_revoked', $user->organization_id, ['user_id' => $user->id, 'via' => 'command'], $this->reason($mandate));
            $this->info('Zusatzrolle «Auskunft» entzogen.');

            return self::SUCCESS;
        }

        if (mb_strlen($mandate) < 3) {
            $this->error('Für die Zusatzrolle «Auskunft» ist --auftrag mit der Referenz des schriftlichen Auftrags nötig.');

            return self::FAILURE;
        }
        if (! in_array($user->role, User::STAFF_ROLES, true) || $user->is_test_persona || ! $user->isActive()) {
            $this->error('Die Zusatzrolle «Auskunft» gibt es nur für aktive Konten der Verwaltung Sek (keine Primar-Verwaltung, keine Testpersonen).');

            return self::FAILURE;
        }
        if ($user->subject_access_at !== null) {
            $this->info('Das Konto hat die Zusatzrolle «Auskunft» schon.');

            return self::SUCCESS;
        }
        $user->forceFill(['subject_access_at' => now()])->save();
        SecurityLog::record('subject_access.role_granted', $user->organization_id, ['user_id' => $user->id, 'role' => $user->role, 'via' => 'command'], $this->reason($mandate));
        $this->info('Zusatzrolle «Auskunft» zugewiesen (zusammen mit der Rolle '.$user->role.').');

        return self::SUCCESS;
    }

    private function reason(string $mandate): string
    {
        return 'registry:auskunft-rolle'.($mandate !== '' ? ', Auftrag '.$mandate : '');
    }
}
