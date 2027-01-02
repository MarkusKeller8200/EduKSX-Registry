<?php

namespace Tests\Feature\RouteMatrix;

use EduKSX\Core\Testing\RouteMatrix;

/** Testmatrix: Wege der Klassenlehrperson ohne Konto zur Beilage «Fördermassnahmen» (#1044), die es nur mit dem Schalter gibt. */
final class GuestSupplementTeacherRoutesTest extends RouteMatrixCase
{
    use GuestSupplementScene;

    public function matrix(): RouteMatrix
    {
        $matrix = RouteMatrix::make(login: '/uebertritt')
            ->actor('Klassenlehrperson 6a', fn () => $this->enterGuest($this->class, confirmed: true))
            ->actor('Klassenlehrperson 6b', fn () => $this->enterGuest($this->foreignStudent->transitionClass));
        $this->guard($matrix, ['DELETE /uebertritt/kinder/{student}/rueckseite', 'GET /uebertritt/kinder/{student}/rueckseite/code', 'POST /uebertritt/kinder/{student}/rueckseite/code'],
            as: 'Klassenlehrperson 6a', foreign: 'Klassenlehrperson 6b', because: 'im Bereich gibt es nur die Klassenlehrperson, keine tiefere Rolle');

        return $matrix;
    }
}
