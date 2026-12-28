<?php

namespace App\Console\Commands;

use App\Transition\Access\LeadAccounts;
use App\Transition\Access\TeacherAccounts;
use App\Transition\Access\TransitionAccesses;
use App\Transition\TransitionReporting;
use Illuminate\Console\Command;

/** Übertritte für EduKSX-Ident aufräumen (#510, Auflage 1512); läuft täglich. */
class PruneTransitionScopesCommand extends Command
{
    protected $signature = 'registry:uebertritte-aufraeumen';

    protected $description = 'Kennungen abgeschlossener Übertritte 30 Tage nach der Bestätigung durch EduKSX-Ident löschen';

    public function handle(): int
    {
        $pruned = TransitionReporting::prune();
        $ended = TransitionAccesses::prune();
        $accounts = TeacherAccounts::prune() + LeadAccounts::prune();
        $this->info("Letzte Stände gelöscht: {$pruned['reports']}. Übertritte ohne Einschulung gelöscht: {$pruned['scopes']}. Verfallene Einladungen, Vorschläge und abgelaufene Zugänge beendet: {$ended}. Konten abgebender Schulgemeinden ohne Zugang gelöscht: {$accounts}.");

        return self::SUCCESS;
    }
}
