<?php

namespace App\Console\Commands;

use App\Escola\EscolaSession;
use App\Escola\Lists\EscolaListSession;
use Illuminate\Console\Command;

/**
 * Scheduler-Absicherung der Escola-Anmeldung (#17, Auflage 156): meldet Sitzungen, deren 15 Minuten abgelaufen sind,
 * bei Escola ab – auch wenn die Person den Browser geschlossen hat. Läuft jede Minute (routes/console.php).
 */
class EscolaLogoutCommand extends Command
{
    protected $signature = 'registry:escola-abmelden';

    protected $description = 'Abgelaufene Escola-Anmeldungen bei Escola abmelden';

    public function handle(EscolaSession $session, EscolaListSession $lists): int
    {
        $count = $session->logoutExpired() + $lists->logoutExpired();
        $this->info("Escola-Sitzungen abgemeldet: {$count}.");

        return self::SUCCESS;
    }
}
