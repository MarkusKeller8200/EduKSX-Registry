<?php

namespace App\Console\Commands;

use App\Models\ImportRow;
use App\Models\ImportRun;
use App\Transition\ImportStatus;
use Illuminate\Console\Command;

/**
 * Zwischenstand der Importe löschen, der älter als die Frist ist (Vorgabe 24 Stunden, Datenschutz-Auflage 22), und
 * offene Läufe als verworfen markieren. Läuft stündlich (routes/console.php).
 */
class PruneImportStagingCommand extends Command
{
    protected $signature = 'registry:import-aufraeumen';

    protected $description = 'Zwischenstand von Importen nach der Frist löschen (Vorgabe 24 Stunden)';

    public function handle(): int
    {
        $limit = now()->subHours((int) config('registry.import.staging_hours', 24));

        $rows = ImportRow::query()->withoutGlobalScope('organization')->where('created_at', '<', $limit)->delete();
        $runs = ImportRun::query()->withoutGlobalScope('organization')
            ->whereIn('status', [ImportStatus::Mapping->value, ImportStatus::Preview->value])
            ->where('created_at', '<', $limit)
            ->get();
        foreach ($runs as $run) {
            $run->rows()->withoutGlobalScope('organization')->delete();
            $run->forceFill(['status' => ImportStatus::Discarded, 'discarded_at' => now()])->save();
        }

        $this->info("Zwischenstand gelöscht: {$rows} Zeilen, {$runs->count()} offene Importe verworfen.");

        return self::SUCCESS;
    }
}
