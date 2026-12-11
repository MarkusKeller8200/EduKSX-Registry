<?php

namespace App\Console\Commands;

use App\Models\PaperScan;
use Illuminate\Console\Command;

/**
 * Scans unterschriebener Blätter nach der Löschfrist löschen (#231, Auflage 773, vorläufig wie Auflage 154):
 * delete_after aus App\Transition\Scan\PaperScans::deleteAfter. Läuft täglich (routes/console.php).
 */
class PruneScansCommand extends Command
{
    protected $signature = 'registry:scans-aufraeumen';

    protected $description = 'Scans unterschriebener Blätter nach Ablauf der Löschfrist löschen';

    public function handle(): int
    {
        $deleted = 0;
        // lazyById: Löschen während des Blätterns überspringt keine Zeilen
        PaperScan::query()->withoutContent()->where('delete_after', '<=', now())
            ->lazyById()->each(function (PaperScan $scan) use (&$deleted): void {
                $scan->delete();
                $deleted++;
            });
        $this->info("Scans gelöscht: {$deleted}.");

        return self::SUCCESS;
    }
}
