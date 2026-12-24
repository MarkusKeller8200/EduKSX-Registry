<?php

namespace App\Console\Commands;

use App\Transition\RoundClosing;
use Illuminate\Console\Command;

/** Wiedergeöffnete Einschulungen 30 Tage nach dem Wiederöffnen selbsttätig schliessen (#510, Entscheid 24.12.2026); läuft täglich. */
class CloseReopenedRoundsCommand extends Command
{
    protected $signature = 'registry:wiedergeoeffnete-schliessen';

    protected $description = 'Wiedergeöffnete Einschulungen nach 30 Tagen schliessen';

    public function handle(RoundClosing $closing): int
    {
        $this->info('Einschulungen geschlossen: '.$closing->closeExpired().'.');

        return self::SUCCESS;
    }
}
