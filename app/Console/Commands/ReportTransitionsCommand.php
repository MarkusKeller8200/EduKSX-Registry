<?php

namespace App\Console\Commands;

use App\Console\Concerns\RunsForOrganization;
use App\Transition\Access\TransitionCodes;
use App\Transition\TransitionDelivery;
use App\Transition\TransitionReporting;
use Illuminate\Console\Command;

/** Übertritte an EduKSX-Ident melden (#510 Paket 4): jede Minute, was aussteht; mit --abgleich täglich der Vergleich mit Ident. */
class ReportTransitionsCommand extends Command
{
    use RunsForOrganization;

    protected $signature = 'registry:uebertritte-melden
        {--abgleich : bestätigte Stände mit EduKSX-Ident vergleichen}
        {--erfassen : beim Einschalten offene Einschulungen ohne Übertritt aufnehmen}
        {--organization= : Schule, wenn die Installation mehrere hat}';

    protected $description = 'Offene und abgeschlossene Übertritte an EduKSX-Ident melden';

    public function handle(): int
    {
        return $this->forOrganization($this->report(...));
    }

    private function report(): int
    {
        if ($this->option('erfassen')) {
            if (! TransitionReporting::active()) {
                $this->error('Die Meldung ist nicht eingeschaltet oder gesperrt (REGISTRY_IDENT_TRANSITIONS). Es wurde nichts aufgenommen.');

                return self::FAILURE;
            }
            $this->info('Einschulungen aufgenommen: '.TransitionDelivery::adopt().'.');
        }
        if ($this->option('abgleich')) {
            $compared = TransitionDelivery::reconcile();
            $this->info("Abweichungen: {$compared['differences']}. Nicht prüfbar: {$compared['failed']}.");
            $accesses = TransitionCodes::reconcile();
            $this->info("Codes nur in EduKSX-Ident, zum Löschen vorgemerkt: {$accesses['lost']}. Zugänge beendet: {$accesses['ended']}. Nicht prüfbar: {$accesses['failed']}.");
        }
        $result = TransitionDelivery::send();
        $this->info("Bestätigt: {$result['confirmed']}. Weiter ausstehend: {$result['failed']}.");
        $codes = TransitionCodes::cleanUp();
        $this->info("Codes und Zugänge bei EduKSX-Ident beendet: {$codes['done']}. Weiter ausstehend: {$codes['failed']}.");

        return self::SUCCESS;
    }
}
