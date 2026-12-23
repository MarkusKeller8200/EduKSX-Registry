<?php

namespace App\Console\Commands;

use App\Access\Ident\IdentAbsence;
use Illuminate\Console\Command;

/** Konten, die EduKSX-Ident laut Bestandsabgleich nicht mehr kennt, sperren und der Schule zur Löschung vorlegen (#431). */
class ReportIdentDeletionsCommand extends Command
{
    protected $signature = 'registry:ident-geloeschte-melden';

    protected $description = 'Bestätigte Löschungen aus dem Bestandsabgleich mit EduKSX-Ident sperren und melden';

    public function handle(): int
    {
        $this->info('Neu gemeldet: '.IdentAbsence::reportDeleted());

        return self::SUCCESS;
    }
}
