<?php

namespace App\Transition\Import;

use RuntimeException;

/** Datei lässt sich nicht als Schülerliste lesen; die Meldung ist für die Oberfläche gedacht (ohne Inhalte). */
final class ImportFileException extends RuntimeException {}
