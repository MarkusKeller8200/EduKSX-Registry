<?php

namespace App\Signature;

use InvalidArgumentException;

/** Beim Zurückziehen zeigt sich: Das Dokument ist bei Deepsign gerade fertig unterschrieben. Es wird übernommen, der Rückzug abgebrochen (#989). */
final class SignedMeanwhile extends InvalidArgumentException
{
    public const MESSAGE = 'Das Dokument wurde bei Deepsign gerade fertig unterschrieben. Es wird übernommen und nicht zurückgezogen. Bitte die Seite in einigen Minuten neu laden. Soll es nicht gelten, öffnen Sie danach das Formular wieder.';

    public function __construct()
    {
        parent::__construct(self::MESSAGE);
    }
}
