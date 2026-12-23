<?php

namespace App\Console\Commands;

use App\Access\RoleModel;
use App\Access\SubjectAccessRole;
use App\Models\RoleRequest;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Zusatzrolle «Auskunft» je Person zuweisen oder entziehen (#23, Entscheid U60, Datenschutz-Auflage 949). Seit #261
 * nur noch **Notweg** mit schriftlichem Auftrag der Schulleitung (Auflage 929); der Regelweg ist der Vier-Augen-Antrag
 * in der Benutzerverwaltung. Nur für aktive Konten der Verwaltung Sek, auch Administration (nicht Primar-Verwaltung,
 * keine Testpersonen, nicht «Alle Rollen»; Entscheid 13.12.2026). Zuweisen und Entziehen nur mit --auftrag (Geschäfts- oder Beschlussnummer, keine
 * Namen, wie Auflage 84); die Referenz steht im Sicherheitsprotokoll (via=command). Zuweisen und Entziehen gehen als
 * Mitteilung an die Person und die Funktionsadresse der Schulleitung (Auflage 928). Ein Wechsel der Hauptrolle entzieht
 * die Zusatzrolle automatisch (User::booted).
 */
class SubjectAccessRoleCommand extends Command
{
    protected $signature = 'registry:auskunft-rolle
        {email : Dienstliche E-Mail-Adresse des Kontos}
        {--auftrag= : Referenz des schriftlichen Auftrags (Pflicht beim Zuweisen und Entziehen)}
        {--entziehen : Zusatzrolle entziehen}';

    protected $description = 'Notweg: Zusatzrolle «Auskunft» (Recht subject_access.export) einem Konto der Verwaltung Sek zuweisen oder entziehen (Regelweg: Antrag in der Benutzerverwaltung)';

    public function handle(): int
    {
        $email = Str::lower(trim($this->argument('email')));
        $user = User::query()->personal()->where('email', $email)->first();
        if ($user === null) {
            $this->error('Kein Konto mit dieser E-Mail-Adresse.');

            return self::FAILURE;
        }
        $mandate = trim(is_string($this->option('auftrag')) ? $this->option('auftrag') : '');
        if ($mandate !== '' && preg_match(RoleRequest::REFERENCE_PATTERN, $mandate) !== 1) {
            $this->error('--auftrag: nur Geschäfts- oder Beschlussnummer (Buchstaben, Ziffern, Leerzeichen, Punkt, Schrägstrich, Bindestrich; höchstens 50 Zeichen), keine Namen.');

            return self::FAILURE;
        }

        if (mb_strlen($mandate) < 3) {
            $this->error('Für die Zusatzrolle «Auskunft» ist beim Zuweisen und beim Entziehen --auftrag mit der Referenz des schriftlichen Auftrags nötig.');

            return self::FAILURE;
        }

        if ($this->option('entziehen')) {
            if (! SubjectAccessRole::revoke($user, 'command', $mandate)) {
                $this->info('Das Konto hat die Zusatzrolle «Auskunft» nicht.');

                return self::SUCCESS;
            }
            $this->info('Zusatzrolle «Auskunft» entzogen.');

            return self::SUCCESS;
        }

        if ($user->subject_access_at !== null && ! RoleModel::active() && ! RoleModel::dormant($user, User::SUBJECT_ACCESS)) {
            $this->info('Das Konto hat die Zusatzrolle «Auskunft» schon.');

            return self::SUCCESS;
        }
        $denial = SubjectAccessRole::denialReason($user);
        if ($denial !== null) {
            $this->error($denial.' Die Zusatzrolle «Auskunft» gibt es nur für aktive Konten der Verwaltung Sek (keine Primar-Verwaltung, keine Testpersonen).');

            return self::FAILURE;
        }
        SubjectAccessRole::grant($user, 'command', $mandate);
        SubjectAccessRole::notify('granted', $user, $mandate);
        $this->info('Zusatzrolle «Auskunft» zugewiesen (zusammen mit der Rolle '.$user->role.').');

        return self::SUCCESS;
    }
}
