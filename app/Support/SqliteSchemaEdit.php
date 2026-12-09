<?php

namespace App\Support;

use Closure;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Tabellendefinition unter SQLite ändern, ohne die Tabelle neu aufzubauen (#159 Teil B, Paket I2): SQLite kennt kein
 * ALTER COLUMN und kein ADD CONSTRAINT. Ein Neuaufbau (umbenennen, kopieren) würde die Verweise anderer Tabellen auf die
 * umbenannte Tabelle umbiegen; deshalb wird – wie schon für die CHECKs der Versandarten (2026_12_09_020200) – die
 * gespeicherte CREATE-Anweisung in sqlite_master ersetzt. Danach prüft SQLite die Datei (integrity_check) und die
 * Fremdschlüssel der Tabelle (foreign_key_check); scheitert eine Prüfung, bricht die Migration ab.
 *
 * Nur für Änderungen, die zu den gespeicherten Daten passen: NOT NULL entfernen, NOT NULL nach dem Befüllen setzen,
 * Fremdschlüssel ersetzen oder hinzufügen. Keine Spalten entfernen oder umordnen. Nur in Migrationen verwenden.
 */
final class SqliteSchemaEdit
{
    /**
     * @param  Closure(string): string  $transform  alte CREATE-Anweisung → neue
     */
    public static function edit(string $table, Closure $transform): void
    {
        /** @var Connection $db */
        $db = Schema::getConnection();
        if ($db->getDriverName() !== 'sqlite') {
            throw new RuntimeException('SqliteSchemaEdit nur unter SQLite.');
        }
        $create = (string) $db->scalar("select sql from sqlite_master where type = 'table' and name = ?", [$table]);
        $changed = $transform($create);
        if ($changed === $create) {
            return;
        }
        $version = (int) $db->selectOne('pragma schema_version')->schema_version;
        $db->statement('pragma writable_schema = on');
        try {
            $db->update("update sqlite_master set sql = ? where type = 'table' and name = ?", [$changed, $table]);
            $db->statement('pragma schema_version = '.($version + 1));
        } finally {
            $db->statement('pragma writable_schema = off');
        }
        if ($db->selectOne('pragma integrity_check')->integrity_check !== 'ok') {
            throw new RuntimeException("Schema von {$table} nach der Änderung nicht in Ordnung.");
        }
        if ($db->select('pragma foreign_key_check("'.$table.'")') !== []) {
            throw new RuntimeException("Fremdschlüssel von {$table} nach der Änderung verletzt.");
        }
    }

    /** Text genau einmal ersetzen; sonst Abbruch (unerwartete Tabellendefinition). */
    public static function replaceOnce(string $sql, string $search, string $replace): string
    {
        if (substr_count($sql, $search) !== 1) {
            throw new RuntimeException('Unerwartete Tabellendefinition: «'.$search.'» nicht genau einmal gefunden.');
        }

        return str_replace($search, $replace, $sql);
    }

    /** Tabellenregel (z. B. «foreign key (...) references ...») vor der schliessenden Klammer anhängen. */
    public static function appendConstraint(string $sql, string $constraint): string
    {
        $end = strrpos($sql, ')');
        if ($end === false) {
            throw new RuntimeException('Unerwartete Tabellendefinition: keine schliessende Klammer.');
        }

        return substr($sql, 0, $end).', '.$constraint.substr($sql, $end);
    }
}
