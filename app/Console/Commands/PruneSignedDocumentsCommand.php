<?php

namespace App\Console\Commands;

use App\Models\SignedDocument;
use Illuminate\Console\Command;

/**
 * Signierte PDFs nach der Löschfrist löschen (#16, Auflage 154, vorläufig nach DATENSCHUTZ § 7): delete_after ist die
 * früheste von 30 Tagen nach der Übertragung nach Escola, 6 Monaten nach dem Ende der Einschulung und (Rückseite)
 * dem 31. Oktober des ersten Sek-Jahres. Der Nachweis (Prüfsumme, Zeitpunkt) bleibt in signature_requests.
 * Läuft täglich (routes/console.php).
 */
class PruneSignedDocumentsCommand extends Command
{
    protected $signature = 'registry:signierte-dokumente-aufraeumen';

    protected $description = 'Signierte PDFs nach Ablauf der Löschfrist löschen';

    public function handle(): int
    {
        $deleted = 0;
        SignedDocument::query()->withoutContent()->where('delete_after', '<=', now())
            ->each(function (SignedDocument $document) use (&$deleted): void {
                $document->delete();
                $deleted++;
            });
        $this->info("Signierte Dokumente gelöscht: {$deleted}.");

        return self::SUCCESS;
    }
}
