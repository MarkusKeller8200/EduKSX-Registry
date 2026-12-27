<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Sicherungen vor einem Update (docker/entrypoint.sh, nur mit SQLite) nach der Höchstdauer löschen. Sie enthalten den ganzen Bestand;
 * ohne Altersgrenze blieben gelöschte Angaben der Kinder darin liegen. Läuft täglich, weil ein Container monatelang ohne Neustart läuft.
 */
class PruneUpdateBackupsCommand extends Command
{
    protected $signature = 'registry:sicherungen-aufraeumen';

    protected $description = 'Sicherungen vor einem Update nach Ablauf der Höchstdauer löschen';

    public function handle(): int
    {
        $limit = now()->subDays(max(1, (int) config('registry.retention.backup_days', 30)))->getTimestamp();
        $deleted = 0;
        $failed = 0;
        foreach (glob(storage_path('app/backups/vor-update-*.sqlite')) ?: [] as $file) {
            if (($time = self::takenAt($file)) !== null && $time < $limit) {
                @unlink($file) ? $deleted++ : $failed++;
            }
        }
        $this->info("Sicherungen gelöscht: {$deleted}.");
        if ($failed > 0) {
            $this->error("Nicht löschbare Sicherungen: {$failed}.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /** Zeitpunkt aus dem Dateinamen (UTC), sonst Änderungszeit der Datei. */
    private static function takenAt(string $file): ?int
    {
        if (preg_match('/vor-update-(\d{8}T\d{6})Z\.sqlite$/', $file, $match) === 1) {
            $time = \DateTimeImmutable::createFromFormat('!Ymd\THis', $match[1], new \DateTimeZone('UTC'));
            if ($time !== false) {
                return $time->getTimestamp();
            }
        }

        return @filemtime($file) ?: null;
    }
}
