<?php

namespace App\Demo;

/**
 * Demo gerade nicht verfügbar (#240): Zurücksetzen läuft bzw. die Sperre der Spielwiesen ist belegt. Der Einstieg
 * antwortet mit «Die Demo wird vorbereitet, bitte in einer Minute nochmals».
 */
final class DemoBusyException extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('Die Demo wird gerade vorbereitet.');
    }
}
