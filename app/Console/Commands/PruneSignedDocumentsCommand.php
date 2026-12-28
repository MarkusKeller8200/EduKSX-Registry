<?php

namespace App\Console\Commands;

use App\Models\SignatureRequest;
use App\Models\SignedDocument;
use App\Retention\Holds;
use App\Retention\RestrictionHold;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Signierte PDFs nach der Löschfrist löschen (#16, Auflage 154, vorläufig nach DATENSCHUTZ § 7): delete_after ist die
 * früheste von 30 Tagen nach der Übertragung nach Escola, 3 Monaten nach dem Beginn des Sek-Schuljahrs und (Rückseite)
 * dem 31. Oktober des ersten Sek-Jahres. Der Nachweis (Prüfsumme, Zeitpunkt) bleibt in signature_requests.
 * Zurückgestellt, solange ein Rekurs läuft (Auflagen 915, 1628), ausser der Rückseite (U14) und nach Escola übertragenen.
 * Läuft täglich (routes/console.php).
 */
class PruneSignedDocumentsCommand extends Command
{
    protected $signature = 'registry:signierte-dokumente-aufraeumen';

    protected $description = 'Signierte PDFs nach Ablauf der Löschfrist löschen';

    public function handle(): int
    {
        $deleted = 0;
        SignedDocument::query()->withoutContent()->with('request')->where('delete_after', '<=', now())
            ->lazyById()->each(function (SignedDocument $document) use (&$deleted): void {
                $request = $document->request;
                if (RestrictionHold::pending(RestrictionHold::STUDENTS, $request->transition_student_id, CarbonImmutable::now(), $document->delete_after)) {
                    return;
                }
                if ($document->transferred_at === null && $request->document_kind !== SignatureRequest::KIND_SPECIAL_NEEDS
                    && Holds::appealPending($request->transition_student_id, CarbonImmutable::now())) {
                    return;
                }
                $document->delete();
                $deleted++;
            });
        $this->info("Signierte Dokumente gelöscht: {$deleted}.");

        return self::SUCCESS;
    }
}
