<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Abbruch von `registry:datenbank-umziehen` (#368) mit einem eigenen Text ohne Inhalte. Nur diese Meldung darf der
 * Befehl ausgeben; Meldungen der Datenbank können Werte enthalten (Auflagen 916, 1259).
 */
final class MoveDatabaseAborted extends RuntimeException {}
