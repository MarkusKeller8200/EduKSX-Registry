<?php

namespace Tests\Feature\RouteMatrix;

use Tests\WithIdent;

/** Dieselbe Prüfung mit eingeschalteter Anbindung an EduKSX-Ident: Der Core hängt dann beim Start weitere Routen an. */
final class RouteMatrixWithIdentTest extends RouteMatrixTest
{
    use WithIdent;

    protected const WITH_IDENT = true;
}
