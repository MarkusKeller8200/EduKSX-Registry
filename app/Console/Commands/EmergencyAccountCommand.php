<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Bisheriger Name von `eduksx:notfallkonto` (#531): reicht nur weiter und entfällt mit 0.7.0.
 */
class EmergencyAccountCommand extends Command
{
    protected $signature = 'registry:notfallkonto
        {aktion=status : status, anlegen, zuruecksetzen, sperren oder entfernen}
        {nummer? : 1 oder 2}
        {--auftrag= : Geschäftsnummer des schriftlichen Auftrags (Pflicht, ausser bei status)}';

    protected $description = 'Bisheriger Name von eduksx:notfallkonto';

    public function handle(): int
    {
        $this->warn('Der Befehl heisst neu eduksx:notfallkonto. Der bisherige Name entfällt mit Version 0.7.0.');

        return $this->call('eduksx:notfallkonto', ['aktion' => $this->argument('aktion'), 'nummer' => $this->argument('nummer'), '--auftrag' => $this->option('auftrag')]);
    }
}
