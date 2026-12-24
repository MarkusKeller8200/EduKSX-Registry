<?php

namespace App\Console\Commands;

use App\Console\Concerns\RunsForOrganization;
use App\Support\Organization;
use App\Transition\RestoreHold;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Throwable;

/** Nach pg_restore, vor dem Start (#510, Auflage 1516): Zugänge zu offenen Einschulungen sperren, bis die Schule den Stand bestätigt. */
class HoldRestoredRoundsCommand extends Command
{
    use RunsForOrganization;

    protected $signature = 'registry:einschulungen-nach-wiederherstellung
        {--sicherung= : Zeitpunkt der Sicherung in Ortszeit, z. B. "2027-02-01 03:00"}
        {--organization= : nur diese Schule; ohne Angabe alle Schulen der Installation}';

    protected $description = 'Nach dem Zurückspielen einer Sicherung: Zugänge zu offenen Einschulungen sperren, bis die Schule den Stand bestätigt';

    public function handle(): int
    {
        $given = trim((string) $this->option('sicherung'));
        $backupAt = null;
        if ($given !== '') {
            try {
                $backupAt = CarbonImmutable::createFromFormat('!Y-m-d H:i', $given, 'Europe/Zurich');
            } catch (Throwable) {
                $backupAt = null;
            }
            if ($backupAt === null || $backupAt->format('Y-m-d H:i') !== $given || $backupAt->isFuture()) {
                $this->error('Bitte den Zeitpunkt der Sicherung als "JJJJ-MM-TT HH:MM" angeben, nicht in der Zukunft. Es wurde nichts gesperrt.');

                return self::FAILURE;
            }
        }
        $hold = function () use ($backupAt): int {
            $this->info((Organization::multiTenant() ? 'Schule '.Organization::id().': ' : '').'Gesperrte Einschulungen: '.RestoreHold::hold($backupAt).'.');

            return self::SUCCESS;
        };
        if (trim((string) $this->option('organization')) !== '' || Organization::current() !== null) {
            $result = $this->forOrganization($hold);
        } else {
            // anders als sonst ohne Angabe alle Schulen: Eine vergessene bliebe offen
            Organization::eachTenant($hold);
            $result = self::SUCCESS;
        }
        if ($result === self::SUCCESS) {
            $this->info('Die Schulverwaltung bestätigt den Stand bei jeder Einschulung.');
            if ($backupAt === null) {
                $this->warn('Ohne --sicherung= sieht die Schule nicht, seit wann Änderungen fehlen.');
            }
        }

        return $result;
    }
}
