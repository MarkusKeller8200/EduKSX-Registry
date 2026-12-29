<?php

namespace App\Transition\Form\Templates;

use Symfony\Component\HttpKernel\Exception\HttpException;

/** Die Fassung hat keine Stelle für ein Kreuz des Entscheids (#933, Auflage 2336): lieber kein Blatt als ein unvollständiges. */
final class FormTemplateIncomplete extends HttpException
{
    public function __construct(string $label)
    {
        parent::__construct(409, "Auf dem Formular fehlt das Feld «{$label}». Die Schulverwaltung der Sekundarschule ergänzt es unter «Übertrittsformulare».");
    }
}
