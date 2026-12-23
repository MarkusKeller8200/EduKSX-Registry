<?php

namespace App\Console\Commands;

use App\Access\AccountErasure;
use App\Access\Ident\IdentAbsence;
use App\Access\Ident\IdentReturn;
use Illuminate\Console\Command;

/**
 * Konten, die EduKSX-Ident laut Bestandsabgleich nicht mehr kennt, sperren und der Schule zur Löschung vorlegen (#431); dazu Konten,
 * die der Abgleich geöffnet hat und deren Frist zur Anmeldung abgelaufen ist (#432, 1469).
 */
class ReportIdentDeletionsCommand extends Command
{
    protected $signature = 'registry:ident-geloeschte-melden';

    protected $description = 'Nach dem Bestandsabgleich mit EduKSX-Ident: bestätigte Löschungen melden, abgelaufene Fristen zur Anmeldung sperren';

    public function handle(): int
    {
        $this->info('Neu gemeldet: '.IdentAbsence::reportDeleted());
        $this->info('Verfallene Anträge auf Löschung entfernt: '.AccountErasure::forgetExpiredRequests());
        $this->info('Frist zur Anmeldung abgelaufen: '.IdentReturn::expire());

        return self::SUCCESS;
    }
}
