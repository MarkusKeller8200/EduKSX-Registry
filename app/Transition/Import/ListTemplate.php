<?php

namespace App\Transition\Import;

use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Properties;
use OpenSpout\Writer\XLSX\Writer;
use RuntimeException;

/**
 * Excel-Vorlage für die Liste der 6. Klassen (#327, U71, Auflage 1241): die Primarschulverwaltungen laden sie in der
 * Registry herunter, füllen sie aus und laden sie im Portal hoch. Erstes Blatt «Liste» (der Import liest nur das erste
 * Blatt), zweites Blatt «Anleitung». Spaltennamen so, dass der Import sie sicher zuordnet (Präfix S_/A_/B_, ImportFields),
 * mit beiden E-Mail-Adressen der Erziehungsberechtigten. Ohne Daten, Metadaten fest (keine Personen). Die Datei entsteht
 * in einem temporären Verzeichnis und wird sofort gelöscht.
 */
final class ListTemplate
{
    public const FILE_NAME = 'Vorlage-Liste-6-Klassen.xlsx';

    /** Spalte → Hinweis (Pflicht bzw. wünschenswert) für die Anleitung. */
    public const COLUMNS = [
        'S_Name' => 'Pflicht',
        'S_Vorname' => 'Pflicht',
        'S_Geburtsdatum' => 'Pflicht (TT.MM.JJJJ)',
        'S_Geschlecht' => 'BISTA (männlich/weiblich)',
        'S_AHV-Nummer' => 'BISTA (756.XXXX.XXXX.XX)',
        'S_Nationalität' => 'BISTA (z. B. CH)',
        'S_Erstsprache' => 'BISTA (z. B. Deutsch)',
        'ISR' => 'BISTA (Ja/Nein)',
        'S_Strasse' => 'Adresse des Kindes',
        'S_PLZ' => 'Adresse des Kindes',
        'S_Ort' => 'Adresse des Kindes',
        'S_Telefon privat' => 'freiwillig',
        'Schulhaus' => 'Schulhaus der 6. Klasse',
        'Klasse' => 'z. B. 6a',
        'KLP Name' => 'Klassenlehrperson',
        'KLP Vorname' => 'Klassenlehrperson',
        'KLP E-Mail' => 'dienstliche Adresse der Klassenlehrperson',
        'A_Beziehung' => 'Mutter, Vater oder andere',
        'A_Name' => 'erziehungsberechtigte Person 1',
        'A_Vorname' => 'erziehungsberechtigte Person 1',
        'A_E-Mail' => 'E-Mail der Person 1, soweit bekannt (für Mitteilungen der Schule)',
        'A_Mobile' => 'freiwillig',
        'B_Beziehung' => 'Mutter, Vater oder andere',
        'B_Name' => 'erziehungsberechtigte Person 2',
        'B_Vorname' => 'erziehungsberechtigte Person 2',
        'B_E-Mail' => 'E-Mail der Person 2, soweit bekannt (Mitteilungen gehen an beide Elternteile)',
        'B_Mobile' => 'freiwillig',
    ];

    public const INSTRUCTIONS = [
        'Anleitung zur Liste der 6. Klassen',
        '',
        '1. Bitte im Blatt «Liste» je Kind eine Zeile ausfüllen. Die Spaltennamen nicht ändern.',
        '2. Für jede erziehungsberechtigte Person die eigene E-Mail-Adresse eintragen, soweit bekannt (A_ = Person 1, B_ = Person 2). Fehlt sie, das Feld leer lassen; die Schule stellt dann auf Papier zu. Mitteilungen und die Einladung zur digitalen Unterschrift gehen an beide Elternteile.',
        '3. Gibt es nur eine erziehungsberechtigte Person oder darf eine Person keine Mitteilungen erhalten, die Spalten B_ leer lassen und die Schulverwaltung der Sekundarschule informieren, ohne Angabe von Gründen.',
        '4. Die ausgefüllte Liste nur im geschützten Bereich der Registry hochladen, nicht per E-Mail senden. Bei Problemen mit dem Hochladen über einen sicheren Kanal an die Schulverwaltung der Sekundarschule.',
        '5. Lokale Kopien nach dem Hochladen löschen.',
        '',
        'Spalten:',
    ];

    /** Bytes der Vorlage. */
    public static function bytes(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'vorlage-');
        if ($path === false) {
            throw new RuntimeException('Vorlage konnte nicht erstellt werden.');
        }
        try {
            $options = new Options(properties: new Properties(
                title: 'Liste der 6. Klassen', application: 'Registry', creator: 'Registry', lastModifiedBy: 'Registry',
            ));
            $writer = new Writer($options);
            $writer->openToFile($path);
            $writer->getCurrentSheet()->setName('Liste');
            $writer->addRow(Row::fromValuesWithStyle(array_keys(self::COLUMNS), new Style(fontBold: true)));
            $writer->addNewSheetAndMakeItCurrent()->setName('Anleitung');
            foreach (self::INSTRUCTIONS as $line) {
                $writer->addRow(Row::fromValues([$line]));
            }
            foreach (self::COLUMNS as $column => $hint) {
                $writer->addRow(Row::fromValues([$column, $hint]));
            }
            $writer->close();
            $bytes = file_get_contents($path);
            if ($bytes === false) {
                throw new RuntimeException('Vorlage konnte nicht gelesen werden.');
            }

            return $bytes;
        } finally {
            @unlink($path);
        }
    }
}
