<?php

namespace App\Transition\Process;

use App\Models\TransitionRound;
use Illuminate\Support\Carbon;

/**
 * Terminplan einer Einschulung nach Handreichung VSA (#66, U28, KONZEPT-UEBERTRITT § 9). Die Reihenfolge wird nur als
 * Hinweis geprüft («Bitte Reihenfolge prüfen»), nie blockierend: Abweichungen sind erlaubt.
 *
 * Zeitplan für Gespräche ohne Einigung (#213, U49): Mit «Meldung Gespräche ohne Einigung bis» bzw. «Zweitgespräche ab»
 * gelten zwei Ketten (Gespräche mit Einigung bis Frist ZE1; Gespräche ohne Einigung über Meldung und Zweitgespräche bis
 * Frist ZE2). Die Frist ZE2 darf dann vor der Frist ZE1 liegen (lokale Vereinbarung: Zweitgespräche direkt nach den
 * Sportferien). Ohne diese Termine gilt die Reihenfolge der Handreichung (ZE1 vor ZE2).
 */
final class RoundSchedule
{
    /** neue Termine (U28), Spalte → Bezeichnung in der Oberfläche */
    public const FIELDS = [
        'info_event_on' => 'Infoveranstaltung Eltern',
        'preliminary_talk_due_on' => 'Gespräch voraussichtliche Zuteilung bis',
        'assessment_due_on' => 'Gesamtbeurteilung und Empfehlung bis',
        'second_talk_report_due_on' => 'Meldung Gespräche ohne Einigung bis',
        'second_talks_from_on' => 'Zweitgespräche ab',
        'board_meeting_on' => 'Promotionssitzung der Schulpflege',
        'effective_on' => 'Wirksam ab',
    ];

    /** Freiwillige Termine des Zeitplans der Zweitgespräche (#213, U49): zählen nicht für «Terminplan vollständig». */
    public const OPTIONAL = ['second_talk_report_due_on', 'second_talks_from_on'];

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

    /** Kette der Gespräche mit Einigung (#213), wenn der Zeitplan für Gespräche ohne Einigung gesetzt ist. */
    private const ORDER_AGREED = [
        'info_event_on' => 'Infoveranstaltung Eltern',
        'preliminary_talk_due_on' => 'Gespräch voraussichtliche Zuteilung',
        'assessment_due_on' => 'Gesamtbeurteilung und Empfehlung',
        'submission_due_on' => 'Frist ZE1',
        'board_meeting_on' => 'Promotionssitzung der Schulpflege',
        'effective_on' => 'Wirksam ab',
    ];

    /** Kette der Gespräche ohne Einigung (#213). */
    private const ORDER_DISAGREED = [
        'info_event_on' => 'Infoveranstaltung Eltern',
        'second_talk_report_due_on' => 'Meldung Gespräche ohne Einigung',
        'second_talks_from_on' => 'Zweitgespräche ab',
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
        if (! self::hasSecondTalkSchedule($round)) {
            return self::chainHints($round, self::ORDER);
        }

        return array_values(array_unique([
            ...self::chainHints($round, self::ORDER_AGREED),
            ...self::chainHints($round, self::ORDER_DISAGREED),
        ]));
    }

    /** Ist ein Termin des Zeitplans für Gespräche ohne Einigung gesetzt (#213)? */
    public static function hasSecondTalkSchedule(TransitionRound $round): bool
    {
        return $round->second_talk_report_due_on !== null || $round->second_talks_from_on !== null;
    }

    /**
     * Jeder gesetzte Termin einer Kette, der vor dem spätesten vorangehenden Schritt liegt.
     *
     * @param  array<string, string>  $order
     * @return list<string>
     */
    private static function chainHints(TransitionRound $round, array $order): array
    {
        $hints = [];
        $previous = null;
        foreach ($order as $field => $label) {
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
