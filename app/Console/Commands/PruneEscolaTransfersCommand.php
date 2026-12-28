<?php

namespace App\Console\Commands;

use App\Models\EscolaTransfer;
use App\Retention\RestrictionHold;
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
        $old = EscolaTransfer::query()->where('performed_at', '<', now()->subDays($days));
        $waiting = (clone $old)->whereIn('transition_student_id', RestrictionHold::tracked(RestrictionHold::STUDENTS))->get(['id', 'transition_student_id', 'performed_at'])
            ->filter(fn (EscolaTransfer $t): bool => RestrictionHold::pending(RestrictionHold::STUDENTS, (string) $t->transition_student_id, now(), $t->performed_at->copy()->addDays($days)));
        $deleted = $old->whereNotIn('id', $waiting->modelKeys())->delete();
        $this->info("Einträge im Escola-Protokoll gelöscht: {$deleted}.");

        return self::SUCCESS;
    }
}
