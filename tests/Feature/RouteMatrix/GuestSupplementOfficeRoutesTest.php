<?php

namespace Tests\Feature\RouteMatrix;

use EduKSX\Core\Testing\RouteMatrix;

/** Testmatrix: Beilage ohne Konto einschalten, bestätigen, beenden und Code nennen (#1044); nur im neuen Rollenmodell und mit dem Schalter. */
final class GuestSupplementOfficeRoutesTest extends RouteMatrixCase
{
    use GuestSupplementScene;

    public function matrix(): RouteMatrix
    {
        $matrix = RouteMatrix::make(login: '/anmelden')
            ->actor('Leitung Schülerverwaltung', fn () => $this->login($this->head))
            ->actor('Sekretariat', fn () => $this->login($this->issuer))
            ->actor('Heilpädagogik', fn () => $this->login($this->account('pedagogy.special_needs_teacher')));
        $one = 'Klassen einer anderen Organisation sieht kein Konto (globaler Filter, {@see RoundRoutesTest})';

        $this->guard($matrix, ['GET /verwaltung/klassen/{class}/beilage'], as: 'Sekretariat', tooLow: 'Heilpädagogik', because: $one);
        $this->guard($matrix, ['POST /verwaltung/klassen/{class}/beilage', 'POST /verwaltung/klassen/{class}/beilage/bestaetigen', 'DELETE /verwaltung/klassen/{class}/beilage/{link}'],
            as: 'Leitung Schülerverwaltung', tooLow: ['Sekretariat', 'Heilpädagogik'], because: $one);
        $this->guard($matrix, ['POST /verwaltung/klassen/{class}/beilage/{link}/code' => ['json' => true]],
            as: 'Sekretariat', tooLow: ['Leitung Schülerverwaltung', 'Heilpädagogik'], because: $one);

        return $matrix;
    }
}
