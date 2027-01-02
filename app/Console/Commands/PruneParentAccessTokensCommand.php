<?php

namespace App\Console\Commands;

use App\Transition\Access\GuestAccesses;
use App\Transition\Parents\Access\ParentAccessService;
use Illuminate\Console\Command;

/**
 * Abgelaufene Links des Elternzugangs aufräumen (#224, Abschlussprüfung R3, Auflage 744): Hash und Ablauf des
 * Zugangslinks (`link_token_hash`, `link_expires_at`) bzw. des Bestätigungslinks (`confirm_token_hash`,
 * `confirm_expires_at`) leeren, sobald der Link abgelaufen ist. Der Zugang selbst bleibt (Code, Bestätigung, Stand).
 * Danach löscht ein Abgleich Zugänge in eduksx/core, deren Eintrag über Fremdschlüssel verschwand (#440).
 * Läuft täglich je Schule (routes/console.php).
 */
class PruneParentAccessTokensCommand extends Command
{
    protected $signature = 'registry:elternzugaenge-aufraeumen';

    protected $description = 'Abgelaufene Links des Elternzugangs (Hash und Ablauf) leeren';

    public function handle(): int
    {
        $cleared = ParentAccessService::pruneExpiredTokens();
        $orphans = GuestAccesses::sweep();
        $this->info("Abgelaufene Links und Briefcodes geleert: {$cleared}. Zugänge ohne Eintrag gelöscht: {$orphans}.");

        return self::SUCCESS;
    }
}
