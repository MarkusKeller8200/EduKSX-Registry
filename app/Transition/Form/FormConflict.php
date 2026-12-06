<?php

namespace App\Transition\Form;

use RuntimeException;

/**
 * Das Formular wurde seit dem Laden in einem anderen Fenster bzw. von einer anderen Person gespeichert (#26).
 */
final class FormConflict extends RuntimeException
{
    public const string MESSAGE = 'Das Formular wurde inzwischen in einem anderen Fenster gespeichert. Bitte laden Sie die Seite neu; Ihre Eingaben hier sind noch nicht gespeichert.';

    public function __construct()
    {
        parent::__construct(self::MESSAGE);
    }
}
