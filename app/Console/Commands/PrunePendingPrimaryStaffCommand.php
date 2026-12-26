<?php

namespace App\Console\Commands;

use App\Access\PrimaryStaff;
use Illuminate\Console\Command;

/**
 * Von der Primar-Verwaltung erfasste Personen, die die Schulverwaltung Sek nicht innert 30 Tagen bestätigt hat, samt
 * Konto und Angaben löschen (#159 Teil A, Auflage 436); dazu direkt angelegte Konten ohne bestätigte Adresse (#593, Auflage 1646). Läuft täglich (routes/console.php).
 */
class PrunePendingPrimaryStaffCommand extends Command
{
    protected $signature = 'registry:primar-personen-aufraeumen';

    protected $description = 'Unbestätigte Personen der Primar-Verwaltung und direkt angelegte Konten ohne bestätigte Adresse nach 30 Tagen löschen';

    public function handle(): int
    {
        ['deleted' => $deleted, 'failed' => $failed] = PrimaryStaff::purgePending();
        $this->info("Unbestätigte Personen gelöscht: {$deleted}.");
        ['deleted' => $deleted, 'failed' => $more] = PrimaryStaff::purgeUnconfirmed();
        $this->info("Direkt angelegte Konten ohne bestätigte Adresse gelöscht: {$deleted}.");
        $failed += $more;
        if ($failed > 0) {
            $this->error("Nicht gelöscht wegen eines Fehlers: {$failed}. Der nächste Lauf versucht es erneut.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
