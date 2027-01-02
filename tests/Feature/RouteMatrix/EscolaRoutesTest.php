<?php

namespace Tests\Feature\RouteMatrix;

use App\Escola\EscolaAllowlist;
use App\Escola\EscolaClient;
use App\Escola\FakeEscolaClient;
use App\Models\EscolaTransfer;
use EduKSX\Core\Testing\RouteMatrix;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** Testmatrix: Übertragung ins Escola-Dossier (/verwaltung/escola), mit dem Ersatz für Escola statt einer Verbindung. */
final class EscolaRoutesTest extends RouteMatrixCase
{
    use OfficeScene;

    public function matrix(): RouteMatrix
    {
        $matrix = $this->officeMatrix();
        $tooLow = ['Sekretariat', 'Schulleitung'];

        $this->guard($matrix, [
            'GET /verwaltung/escola', 'POST /verwaltung/escola/abmelden', 'POST /verwaltung/escola/anmelden', 'POST /verwaltung/escola/methode', 'POST /verwaltung/escola/code',
            'POST /verwaltung/escola/code/erneut', 'GET /verwaltung/escola/protokoll', 'GET /verwaltung/escola/status', 'GET /verwaltung/escola/zuordnung',
        ], as: 'Administration', tooLow: $tooLow);
        $this->guard($matrix, [
            'GET|POST /verwaltung/escola/einschulungen/{round}/sammellauf', 'GET /verwaltung/escola/kinder/{student}',
            'POST /verwaltung/escola/kinder/{student}/probelauf', 'POST /verwaltung/escola/kinder/{student}/suche', 'POST /verwaltung/escola/kinder/{student}/uebertragen',
            'POST /verwaltung/escola/kinder/{student}/zuordnung', 'POST /verwaltung/escola/transfers/{transfer}/rueckgaengig',
            'POST /verwaltung/escola/sammellauf/{batch}/kinder/{student}/probelauf', 'POST /verwaltung/escola/sammellauf/{batch}/kinder/{student}/uebertragen',
        ], as: 'Administration', tooLow: $tooLow, foreign: 'Administration, andere Schule');
        $this->guard($matrix, ['POST /verwaltung/escola/sammellauf/{batch}/beenden', 'POST /verwaltung/escola/sammellauf/{batch}/freigeben'], as: 'Administration', tooLow: $tooLow,
            because: 'Kennung des Laufs in der eigenen Sitzung; es gibt keinen Lauf eines anderen Kontos');

        $this->guard($matrix, ['GET /verwaltung/escola/kinder/{student}/probelauf', 'GET /verwaltung/escola/kinder/{student}/suche'], as: 'Administration', tooLow: $tooLow,
            because: 'leitet nach dem Neuladen nur auf die Seite des Kindes weiter, ohne es zu lesen; dort gilt die Prüfung der Schule');

        return $matrix;
    }

    protected function scene(): void
    {
        Http::preventStrayRequests();
        $this->createOffice();
        $this->app->instance(EscolaClient::class, new FakeEscolaClient(EscolaAllowlist::fromConfig()));
        $transfer = EscolaTransfer::query()->forceCreate(['transition_student_id' => $this->student->id, 'document_kind' => 'form', 'escola_student_id' => 650, 'escola_file_id' => 1,
            'dry_run' => false, 'status' => 'succeeded', 'performed_at' => now()]);
        $this->values += ['transfer' => $transfer->id, 'batch' => (string) Str::uuid7()];
    }
}
