<?php

namespace App\Console\Commands;

use App\Transition\Parents\Pending\PendingSubmissions;
use App\Transition\Parents\Reports\ParentReports;
use App\Transition\Parents\Second\PersonInvitations;
use Illuminate\Console\Command;

/**
 * Entschiedene Meldungen der Eltern (übernommen oder verworfen, Wert bereits geleert) 30 Tage nach dem Entscheid löschen
 * (#225, Paket E2, Auflage 741, O9). Offene Meldungen bleiben bis zum Entscheid, zum Abschluss der Einschulung oder bis
 * «nicht eintretend». Läuft täglich je Schule (routes/console.php).
 */
class PruneParentReportsCommand extends Command
{
    protected $signature = 'registry:elternmeldungen-aufraeumen';

    protected $description = 'Entschiedene Meldungen der Eltern 30 Tage nach dem Entscheid löschen, abgelaufene Einladungen leeren';

    public function handle(): int
    {
        $deleted = ParentReports::prune();
        $this->info("Meldungen der Eltern gelöscht: {$deleted}.");
        // abgelaufene Einladungen einer zweiten Person: Namen, Adresse, Link und Code leeren (#846, Auflage 2220)
        $this->info('Einladungen beendet: '.PersonInvitations::prune().'.');

        // ohne Brief gesendet und nicht bestätigt (#1046)
        $this->info('Unbestätigte Eingaben gelöscht: '.PendingSubmissions::prune().'.');

        return self::SUCCESS;
    }
}
