<?php

namespace App\Console\Commands;

use App\Transition\Parents\Access\ParentAccessService;
use Illuminate\Console\Command;

/**
 * Abgelaufene Links des Elternzugangs aufräumen (#224, Abschlussprüfung R3, Auflage 744): Hash und Ablauf des
 * Zugangslinks (`link_token_hash`, `link_expires_at`) bzw. des Bestätigungslinks (`confirm_token_hash`,
 * `confirm_expires_at`) leeren, sobald der Link abgelaufen ist. Der Zugang selbst bleibt (Code, Bestätigung, Stand).
 * Läuft täglich je Schule (routes/console.php).
 */
class PruneParentAccessTokensCommand extends Command
{
    protected $signature = 'registry:elternzugaenge-aufraeumen';

    protected $description = 'Abgelaufene Links des Elternzugangs (Hash und Ablauf) leeren';

    public function handle(): int
    {
        $cleared = ParentAccessService::pruneExpiredTokens();
        $this->info("Abgelaufene Links geleert: {$cleared}.");

        return self::SUCCESS;
    }
}
