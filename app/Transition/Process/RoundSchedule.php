<?php

namespace App\Transition\Process;

use App\Models\TransitionRound;
use Illuminate\Support\Carbon;

/**
 * Terminplan einer Einschulung nach Handreichung VSA (#66, U28, KONZEPT-UEBERTRITT § 9). Die Reihenfolge wird nur als
 * Hinweis geprüft («Bitte Reihenfolge prüfen»), nie blockierend: Abweichungen sind erlaubt.
 */
final class RoundSchedule
{
    /** neue Termine (U28), Spalte → Bezeichnung in der Oberfläche */
    public const FIELDS = [
        'info_event_on' => 'Infoveranstaltung Eltern',
        'preliminary_talk_due_on' => 'Gespräch voraussichtliche Zuteilung bis',
        'assessment_due_on' => 'Gesamtbeurteilung und Empfehlung bis',
        'board_meeting_on' => 'Promotionssitzung der Schulpflege',
        'effective_on' => 'Wirksam ab',
    ];

    /**
     * Erwartete Reihenfolge des Ablaufs (§ 9). Die Frist Einteilungsgesuche fehlt bewusst: sie liegt je nach Jahr vor
     * oder nach der Frist ZE1.
     */
    private const ORDER = [
        'info_event_on' => 'Infoveranstaltung Eltern',
        'preliminary_talk_due_on' => 'Gespräch voraussichtliche Zuteilung',
        'assessment_due_on' => 'Gesamtbeurteilung und Empfehlung',
        'submission_due_on' => 'Frist ZE1',
        'second_submission_due_on' => 'Frist ZE2',
        'board_meeting_on' => 'Promotionssitzung der Schulpflege',
        'effective_on' => 'Wirksam ab',
    ];

    /**
     * Termine im Format JJJJ-MM-TT (leer = null).
     *
     * @return array<string, string|null>
     */
    public static function dates(TransitionRound $round): array
    {
        $dates = [];
        foreach (array_keys(self::FIELDS) as $field) {
            $value = $round->getAttribute($field);
            $dates[$field] = $value instanceof Carbon ? $value->toDateString() : null;
        }

        return $dates;
    }

    /**
     * Hinweise zur Reihenfolge: jeder gesetzte Termin, der vor dem spätesten vorangehenden Schritt liegt.
     *
     * @return list<string>
     */
    public static function hints(TransitionRound $round): array
    {
        $hints = [];
        $previous = null;
        foreach (self::ORDER as $field => $label) {
            $value = $round->getAttribute($field);
            if (! $value instanceof Carbon) {
                continue;
            }
            if ($previous !== null && $value->lt($previous['date'])) {
                $hints[] = '«'.$label.'» ('.$value->format('d.m.Y').') liegt vor «'.$previous['label'].'» ('.$previous['date']->format('d.m.Y').').';

                continue;
            }
            $previous = ['date' => $value, 'label' => $label];
        }

        return $hints;
    }
}
