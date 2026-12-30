<?php

namespace App\Console\Commands;

use App\Models\PaperScan;
use App\Models\SignedOriginal;
use App\Retention\Holds;
use App\Retention\RestrictionHold;
use App\Signature\SignedOriginals;
use App\Support\Organization;
use App\Transition\Form\DocumentCodes;
use App\Transition\Scan\PaperScans;
use Carbon\CarbonImmutable;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Console\Command;

/**
 * Scans unterschriebener Blätter nach der Löschfrist löschen (#231, Auflage 773, vorläufig wie Auflage 154):
 * delete_after aus App\Transition\Scan\PaperScans::deleteAfter. Läuft täglich (routes/console.php).
 * Zurückgestellt, solange ein Rekurs läuft (Auflagen 915, 1628), ausser der Rückseite (U14).
 *
 * Dazu alte Scans des Formulars, auf denen die AHV-Nummer stehen kann (#520, Auflage 1530, Entscheid Projektverantwortliche:r
 * vom 26.12.2026): gelöscht unabhängig von der Frist, auch nach dem Zurückspielen einer Sicherung. «Papier liegt vor» steht am
 * Formular und bleibt.
 */
class PruneScansCommand extends Command
{
    protected $signature = 'registry:scans-aufraeumen';

    protected $description = 'Scans unterschriebener Blätter nach Ablauf der Löschfrist löschen';

    public function handle(): int
    {
        $deleted = 0;
        // lazyById: Löschen während des Blätterns überspringt keine Zeilen
        PaperScan::query()->withoutContent()->where('delete_after', '<=', now())
            ->lazyById()->each(function (PaperScan $scan) use (&$deleted): void {
                if (RestrictionHold::pending(RestrictionHold::STUDENTS, $scan->transition_student_id, CarbonImmutable::now(), $scan->delete_after)) {
                    return;
                }
                if ($scan->document !== DocumentCodes::SPECIAL_NEEDS && Holds::appealPending($scan->transition_student_id, CarbonImmutable::now())) {
                    return;
                }
                $scan->delete();
                $deleted++;
            });
        $this->info("Scans gelöscht: {$deleted}.");
        $this->info('Unterschriebene Blätter gelöscht: '.$this->originals().'.');

        $old = 0;
        PaperScan::query()->withoutContent()->where('document', DocumentCodes::FORM)
            ->lazyById()->each(function (PaperScan $scan) use (&$old): void {
                if ($scan->mayShowSocialSecurityNumber()) {
                    $scan->delete();
                    $old++;
                }
            });
        if ($old > 0) {
            SecurityLog::record('paper_scans.deleted', Organization::id(), ['document' => DocumentCodes::FORM, 'count' => $old, 'cause' => 'old_form']);
        }
        $this->info("Alte Formulare gelöscht: {$old}.");

        return self::SUCCESS;
    }

    /** Unterschriebene Blätter, geltende und ersetzte (#833, Auflage 2434), mit denselben Sperren wie Scans. */
    private function originals(): int
    {
        $deleted = 0;
        SignedOriginal::query()->withoutContent()->where('delete_after', '<=', now())
            ->lazyById()->each(function (SignedOriginal $original) use (&$deleted): void {
                if (RestrictionHold::pending(RestrictionHold::STUDENTS, $original->transition_student_id, CarbonImmutable::now(), $original->delete_after)) {
                    return;
                }
                // früher fällig als üblich: liegt schon im Escola-Dossier, darum ohne Rekurs-Sperre (wie signed_documents)
                $transferred = $original->source === SignedOriginals::DEEPSIGN
                    && $original->delete_after->lessThan(PaperScans::deleteAfter($original->student, $original->document)->subMinute());
                if (! $transferred && $original->document !== DocumentCodes::SPECIAL_NEEDS && Holds::appealPending($original->transition_student_id, CarbonImmutable::now())) {
                    return;
                }
                $original->delete();
                $deleted++;
            });

        return $deleted;
    }
}
