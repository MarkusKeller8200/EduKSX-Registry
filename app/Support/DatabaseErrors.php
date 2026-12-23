<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;
use PDOException;
use Throwable;

/**
 * Datenbankfehler ohne Meldung protokollieren (#441): Sie enthält die Abfrage mit den Werten (Name, Adresse, AHV-Nummer),
 * auch wenn der Fehler in einem anderen steckt. Ins Protokoll kommen nur Klasse, SQLSTATE, Nummer der Datenbank und die Stelle im Code.
 */
final class DatabaseErrors
{
    /** @return false|null false = selbst protokolliert, null = kein Datenbankfehler */
    public static function report(Throwable $error): ?bool
    {
        $summary = self::summary($error);
        if ($summary === null) {
            return null;
        }
        Log::error('registry.database_error', $summary);

        return false;
    }

    /** @return array{exception: class-string, cause: class-string, sqlstate: string, code: ?int, at: ?string}|null null = kein Datenbankfehler */
    public static function summary(Throwable $error): ?array
    {
        for ($cause = $error; $cause !== null && ! $cause instanceof PDOException; $cause = $cause->getPrevious());

        return $cause === null ? null : [
            'exception' => $error::class,
            'cause' => $cause::class,
            'sqlstate' => (string) preg_replace('/[^0-9A-Za-z]/', '', (string) ($cause->errorInfo[0] ?? $cause->getCode())),
            // SQLite nennt für fast alles HY000; erst die Nummer sagt z. B. «gesperrt» (5)
            'code' => is_int($code = $cause->errorInfo[1] ?? null) ? $code : null,
            'at' => self::origin($cause),
        ];
    }

    /** Erste Stelle im Code der Registry, sonst in Migrationen, Routen oder eduksx/core; null, wenn keine beteiligt ist. */
    private static function origin(Throwable $error): ?string
    {
        foreach (['app/', 'database/', 'routes/', 'vendor/eduksx/'] as $folder) {
            foreach ($error->getTrace() as $frame) {
                if (str_starts_with($frame['file'] ?? '', base_path($folder))) {
                    return substr($frame['file'], strlen(base_path()) + 1).':'.($frame['line'] ?? 0);
                }
            }
        }

        return null;
    }
}
