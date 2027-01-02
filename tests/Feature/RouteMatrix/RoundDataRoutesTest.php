<?php

namespace Tests\Feature\RouteMatrix;

use App\Support\Features;
use EduKSX\Core\Testing\RouteMatrix;

/** Testmatrix: Übertrittsdaten einer Einschulung löschen. Die Route gibt es nur ohne die Schullaufbahn, darum ein eigener Bereich. */
final class RoundDataRoutesTest extends RouteMatrixCase
{
    use OfficeScene;

    public function matrix(): RouteMatrix
    {
        $matrix = $this->officeMatrix();
        $this->guard($matrix, ['DELETE /verwaltung/einschulungen/{round}/uebertrittsdaten'], as: 'Administration', tooLow: ['Sekretariat', 'Bearbeiten', 'Lesen', 'Schulverwaltung Primar'],
            foreign: 'Administration, andere Schule');

        return $matrix;
    }

    protected function scene(): void
    {
        config(['registry.features.'.Features::CAREER => false]);
        $this->createOffice();
    }
}
