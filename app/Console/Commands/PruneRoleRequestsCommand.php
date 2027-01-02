<?php

namespace App\Console\Commands;

use App\Access\Ident\IdentHandover;
use App\Models\DeliveryReviewGrant;
use App\Models\RoleRequest;
use Illuminate\Console\Command;

/**
 * Entschiedene Rollenanträge (bestätigt, abgelehnt, verfallen) nach der Frist löschen (Vorgabe 365 Tage nach dem
 * Entscheid, wie das Sicherheitsprotokoll; Datenschutz-Register Nr. 98, App\Data\Purposes). Offene Anträge bleiben.
 * Läuft täglich (routes/console.php).
 */
class PruneRoleRequestsCommand extends Command
{
    protected $signature = 'registry:rollenantraege-aufraeumen';

    protected $description = 'Entschiedene Rollenanträge nach der Frist löschen (Vorgabe 1 Jahr nach Entscheid)';

    public function handle(): int
    {
        $limit = now()->subDays(max(1, (int) config('registry.accounts.role_request_retention_days', 365)));

        $deleted = RoleRequest::query()->acrossOrganizations()
            ->where('status', '<>', 'pending')
            ->where('decided_at', '<', $limit)
            ->delete();
        DeliveryReviewGrant::query()->acrossOrganizations()
            ->whereNotIn('status', ['pending', 'approved'])
            ->whereRaw('coalesce(ended_at, decided_at) < ?', [$limit->copy()->utc()->toDateTimeString()])
            ->delete();
        IdentHandover::prune();   // Bestätigung der Zuordnung zu Ident gilt 7 Tage (#433)

        $this->info("Rollenanträge gelöscht: {$deleted}.");

        return self::SUCCESS;
    }
}
