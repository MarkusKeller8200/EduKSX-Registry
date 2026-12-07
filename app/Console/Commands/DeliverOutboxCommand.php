<?php

namespace App\Console\Commands;

use App\Outbox\OutboxDelivery;
use Illuminate\Console\Command;

/**
 * Ereignisse registry.* an connect zustellen (#82). Läuft jede Minute (routes/console.php). Liest bewusst über alle
 * Organisationen der Instanz (Outbox ohne Organisations-Scope); gesendet werden nur IDs.
 */
class DeliverOutboxCommand extends Command
{
    protected $signature = 'registry:ereignisse-zustellen';

    protected $description = 'Ereignisse registry.* aus der Outbox an connect zustellen';

    public function handle(OutboxDelivery $delivery): int
    {
        $result = $delivery->run();
        if ($result['skipped']) {
            $this->info('Kein Empfänger eingerichtet (REGISTRY_EVENTS_TARGET_URL, REGISTRY_EVENTS_SIGNING_KEYS, nur https): nichts gesendet.');

            return self::SUCCESS;
        }
        $this->info("Zugestellt: {$result['delivered']}, später erneut: {$result['retried']}, fehlgeschlagen: {$result['failed']}.");

        return self::SUCCESS;
    }
}
