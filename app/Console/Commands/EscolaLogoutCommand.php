<?php

namespace App\Console\Commands;

use App\Escola\EscolaSession;
use Illuminate\Console\Command;

/**
 * Scheduler-Absicherung der Escola-Anmeldung (#17, Auflage 129): meldet Sitzungen, deren 15 Minuten abgelaufen sind,
 * bei Escola ab – auch wenn die Person den Browser geschlossen hat. Läuft jede Minute (routes/console.php).
 */
class EscolaLogoutCommand extends Command
{
    protected $signature = 'registry:escola-abmelden';

    protected $description = 'Abgelaufene Escola-Anmeldungen bei Escola abmelden';

    public function handle(EscolaSession $session): int
    {
        $count = $session->logoutExpired();
        $this->info("Escola-Sitzungen abgemeldet: {$count}.");

        return self::SUCCESS;
    }
}
