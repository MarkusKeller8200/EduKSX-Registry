<?php

namespace App\Console\Commands;

use App\Models\EscolaTransfer;
use Illuminate\Console\Command;

/**
 * Protokoll der Escola-Übertragungen nach der Frist löschen (#17, vorläufig 1 Jahr nach der Übertragung,
 * registry.escola.transfer_retention_days). Läuft täglich (routes/console.php).
 */
class PruneEscolaTransfersCommand extends Command
{
    protected $signature = 'registry:escola-protokoll-aufraeumen';

    protected $description = 'Protokoll der Escola-Übertragungen nach Ablauf der Frist löschen';

    public function handle(): int
    {
        $days = max(1, (int) config('registry.escola.transfer_retention_days', 365));
        $deleted = EscolaTransfer::query()->where('performed_at', '<', now()->subDays($days))->delete();
        $this->info("Einträge im Escola-Protokoll gelöscht: {$deleted}.");

        return self::SUCCESS;
    }
}
