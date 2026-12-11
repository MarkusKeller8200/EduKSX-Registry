<?php

namespace App\Console\Commands;

use App\Transition\Parents\Reports\ParentReports;
use Illuminate\Console\Command;

/**
 * Entschiedene Meldungen der Eltern (übernommen oder verworfen, Wert bereits geleert) 30 Tage nach dem Entscheid löschen
 * (#225, Paket E2, Auflage 741, O9). Offene Meldungen bleiben bis zum Entscheid, zum Abschluss der Einschulung oder bis
 * «nicht eintretend». Läuft täglich je Schule (routes/console.php).
 */
class PruneParentReportsCommand extends Command
{
    protected $signature = 'registry:elternmeldungen-aufraeumen';

    protected $description = 'Entschiedene Meldungen der Eltern 30 Tage nach dem Entscheid löschen';

    public function handle(): int
    {
        $deleted = ParentReports::prune();
        $this->info("Meldungen der Eltern gelöscht: {$deleted}.");

        return self::SUCCESS;
    }
}
