<?php

namespace App\Escola;

use InvalidArgumentException;

/** Das signierte Formular zeigt Nationalität und Erstsprache, deren Leserecht fehlt oder nicht festzuhalten ist (#322, Auflage 1357). */
final class FormRightMissingException extends InvalidArgumentException
{
    public function __construct()
    {
        parent::__construct(EscolaBatch::LABELS['form_right_missing']);
    }
}
