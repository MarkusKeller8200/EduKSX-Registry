<?php

namespace App\Transition\Form\Templates;

use Symfony\Component\HttpKernel\Exception\HttpException;

/** Unterschriebenes Formular, dessen Fassung zurückgezogen ist (#933, Auflage 2332): nie still mit einer anderen Fassung ausgeben. */
final class FormTemplateWithdrawn extends HttpException
{
    public const string MESSAGE = 'Die Fassung dieses unterschriebenen Formulars wurde zurückgezogen. Es lässt sich nicht mehr ausgeben. Öffnen Sie das Formular wieder und lassen Sie es neu unterschreiben.';

    public function __construct()
    {
        parent::__construct(409, self::MESSAGE);
    }
}
