<?php

namespace App\Documents;

use App\Models\TransitionRound;
use App\Support\RegistrySettings;
use App\Support\SchoolHolidays;

/**
 * Fehlende Angaben der Korrespondenzvorlagen (#638), geordnet nach dem Ort, wo man sie ergänzt. So steht eine Angabe,
 * die in mehreren Vorlagen fehlt, nur einmal da.
 *
 * @phpstan-type Gap array{source: string, title: string, items: list<string>, action: string, hint: string, url: string|null}
 */
final class LetterGaps
{
    public const ADMINISTRATION = 'administration';

    public const TECHNOLOGY = 'technology';

    public const SCHEDULE = 'schedule';

    public const HOLIDAYS = 'holidays';

    public const SCHOOL = 'school';

    /** Ort: [Titel, Linktext, Rubrik der Einstellungen]; Reihenfolge der Anzeige. */
    private const SOURCES = [
        self::ADMINISTRATION => ['Administration', 'In der Planung ergänzen', null],
        self::TECHNOLOGY => ['Technik', 'In der Planung ergänzen', null],
        self::SCHEDULE => ['Terminplan', 'Im Terminplan ergänzen', null],
        self::HOLIDAYS => ['Ferien und Feiertage', 'Unter «Ferien» ergänzen', SchoolHolidays::GROUP],
        self::SCHOOL => ['Angaben der Schule', 'In den Einstellungen ergänzen', RegistrySettings::GROUP_SCHOOL],
    ];

    /**
     * Fehlende Platzhalter nach Ort. Ohne das Recht auf die Einstellungen steht statt des Links, wer sie ergänzt.
     *
     * @param  list<string>  $missing  Platzhalter ohne Wert
     * @return list<Gap>
     */
    public static function group(TransitionRound $round, array $missing, bool $settings): array
    {
        $items = [];
        foreach ($missing as $name) {
            [$source, $label] = self::locate($name);
            // derselbe Termin kommt in drei Formen vor (kurz, mit Wochentag, ausgeschrieben)
            $items[$source][$label] = true;
        }
        $gaps = [];
        foreach (self::SOURCES as $source => [$title, $action, $rubric]) {
            if (! isset($items[$source])) {
                continue;
            }
            $gaps[] = [
                'source' => $source,
                'title' => $title,
                'items' => array_keys($items[$source]),
                'action' => $action,
                'hint' => match (true) {
                    $rubric === null && $round->isClosed() => 'Die Einschulung ist abgeschlossen; Angaben lassen sich erst nach dem Wiedereröffnen ergänzen.',
                    $rubric === null => '',
                    $settings && $source === self::HOLIDAYS => 'Administration › Ferien',
                    $settings => "Rubrik «{$rubric}»",
                    $source === self::HOLIDAYS => 'Ergänzt die Administration unter «Ferien».',
                    default => "Ergänzt die Administration in den Einstellungen, Rubrik «{$rubric}».",
                },
                'url' => match (true) {
                    $source === self::HOLIDAYS => $settings ? route('admin.ferien', [], false) : null,
                    $rubric !== null => $settings ? route('admin.einstellungen', [], false).'#'.RegistrySettings::groupAnchor($rubric) : null,
                    $round->isClosed() => null,
                    default => route('verwaltung.runden.show', ['round' => $round, 'reiter' => $source === self::SCHEDULE ? 'terminplan' : 'uebersicht'], false),
                },
            ];
        }

        return $gaps;
    }

    /** @return array{0: string, 1: string} Ort und Bezeichnung */
    private static function locate(string $name): array
    {
        if (preg_match('/^kontakt_(administration|technik)_([a-z]+)$/', $name, $match) === 1) {
            return [$match[1] === 'technik' ? self::TECHNOLOGY : self::ADMINISTRATION, LetterPlaceholders::contactField($match[2])];
        }
        [$label, , $group] = LetterPlaceholders::catalog()[$name] ?? [DocumentTemplateCatalog::describe($name, true)[0], '', ''];

        return [match ($group) {
            LetterPlaceholders::GROUP_DATES => self::SCHEDULE,
            LetterPlaceholders::GROUP_HOLIDAYS => self::HOLIDAYS,
            default => self::SCHOOL,
        }, LetterPlaceholders::plainLabel($label)];
    }
}
