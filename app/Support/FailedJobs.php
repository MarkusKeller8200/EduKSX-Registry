<?php

namespace App\Support;

use EduKSX\Core\Data\Masking;
use Illuminate\Queue\Failed\DatabaseUuidFailedJobProvider;
use Throwable;

/**
 * Liste fehlgeschlagener Aufträge mit möglichst wenig Angaben zum Fehler (#443, Auflage 1338): Datenbankfehler nur mit
 * Klasse, SQLSTATE und Stelle, übrige Meldungen maskiert und der Ablauf ohne die Werte der Aufrufe. Wiederholen und
 * Aufräumen bleiben wie bei Laravel. Gilt nur für den Treiber `database-uuids`. Namen in freien Meldungen erkennt die
 * Maskierung nicht: Eigene Fehler nennen darum nie Personen.
 */
final class FailedJobs extends DatabaseUuidFailedJobProvider
{
    /**
     * @param  string  $connection
     * @param  string  $queue
     * @param  string  $payload
     * @param  Throwable  $exception
     */
    public function log($connection, $queue, $payload, $exception): ?string
    {
        $uuid = json_decode($payload, true)['uuid'];
        $this->getTable()->insert([   // wie bei Laravel, nur mit eigenem Text zum Fehler
            'uuid' => $uuid, 'connection' => $connection, 'queue' => $queue, 'payload' => $payload,
            'exception' => self::describe($exception), 'failed_at' => now(),
        ]);

        return $uuid;
    }

    public static function describe(Throwable $error): string
    {
        $database = DatabaseErrors::summary($error);
        if ($database !== null) {
            return sprintf('%s (%s), SQLSTATE %s%s, %s', $database['exception'], $database['cause'], $database['sqlstate'], $database['code'] !== null ? ' ('.$database['code'].')' : '', $database['at'] ?? 'Stelle unbekannt');
        }
        $parts = [];
        for (; $error !== null; $error = $error->getPrevious()) {
            $lines = [$error::class.': '.Masking::text(mb_scrub($error->getMessage(), 'UTF-8')), 'in '.self::place($error->getFile(), $error->getLine())];
            foreach ($error->getTrace() as $i => $frame) {
                $lines[] = "#{$i} ".self::place($frame['file'] ?? '[intern]', $frame['line'] ?? 0).' '.($frame['class'] ?? '').($frame['type'] ?? '').$frame['function'].'()';
            }
            $parts[] = implode("\n", $lines);
        }

        return str_replace("\0", '', implode("\n\nUrsache: ", $parts));   // Name anonymer Klassen; PostgreSQL nimmt kein NUL
    }

    private static function place(string $file, int $line): string
    {
        return str_replace(base_path().DIRECTORY_SEPARATOR, '', $file).":{$line}";
    }
}
