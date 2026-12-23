<?php

namespace App\Console\Commands;

use App\Access\Ident\IdentRoles;
use EduKSX\Core\Events\IdentReconciliation;
use Illuminate\Console\Command;

/**
 * Nach dem Zurückspielen einer Sicherung mit pg_restore (#431): Die Anmeldung über EduKSX-Ident bleibt zu, bis ein Abgleich
 * gelungen ist. `eduksx:wiederherstellen` setzt das selbst.
 */
class IdentRestoredCommand extends Command
{
    protected $signature = 'registry:ident-nach-wiederherstellung';

    protected $description = 'Nach dem Zurückspielen einer Sicherung: Bestandsabgleich mit EduKSX-Ident erzwingen';

    public function handle(): int
    {
        if (IdentReconciliation::enabled() && ! IdentReconciliation::installed()) {
            $this->error('Tabellen des Bestandsabgleichs fehlen: zuerst migrieren, dann diesen Befehl wiederholen.');

            return self::FAILURE;
        }
        if (! IdentReconciliation::enabled() || ! IdentRoles::leads()) {
            $this->warn('Kein Konto geprüft: Der Bestandsabgleich ist aus, oder EduKSX-Ident führt die Schule noch nicht. Ist die Anmeldung über Ident an, Sperren und Löschungen von Hand nachziehen, bevor die Instanz erreichbar ist.');

            return self::INVALID;
        }
        IdentReconciliation::markRestored();
        if (IdentReconciliation::restorePending()) {
            $this->error('Der Abgleich ist nicht gelungen. Die Anmeldung über EduKSX-Ident bleibt gesperrt, der Zeitplan versucht es weiter.');

            return self::FAILURE;
        }
        $this->info('Abgleich mit EduKSX-Ident gelungen. Von Hand nachziehen: in Ident gesperrte Konten, gelöste Verknüpfungen und Konten der Primar-Verwaltung.');

        return self::SUCCESS;
    }
}
