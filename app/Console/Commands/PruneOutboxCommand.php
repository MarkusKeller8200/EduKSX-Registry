<?php

namespace App\Console\Commands;

use App\Models\OutboxEvent;
use Illuminate\Console\Command;

/**
 * Outbox nach Frist löschen (#82, Purposes outbox_events, vorläufig): zugestellte Ereignisse 30 Tage nach Zustellung,
 * nicht zugestellte und fehlgeschlagene 90 Tage nach Erfassung. Läuft täglich (routes/console.php).
 */
class PruneOutboxCommand extends Command
{
    protected $signature = 'registry:ereignisse-aufraeumen';

    protected $description = 'Zugestellte und abgelaufene Ereignisse der Outbox löschen';

    public function handle(): int
    {
        $delivered = OutboxEvent::query()
            ->where('delivered_at', '<=', now()->subDays((int) config('outbox.retention_delivered_days', 30)))
            ->delete();
        $stale = OutboxEvent::query()->whereNull('delivered_at')
            ->where('created_at', '<=', now()->subDays((int) config('outbox.retention_pending_days', 90)))
            ->delete();
        $this->info("Ereignisse gelöscht: zugestellt {$delivered}, nicht zugestellt {$stale}.");

        return self::SUCCESS;
    }
}
