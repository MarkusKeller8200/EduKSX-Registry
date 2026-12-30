<?php

namespace App\Transition\Process;

use App\Models\TransitionRound;
use App\Support\SchoolHolidays;
use App\Transition\RoundStatus;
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
        // Vorab an Schulverwaltungen und Klassenlehrpersonen Primar (#577), im Jahr vor dem Schulbeginn
        'pre_information_on' => 'Vorinformation an Primarschulen und Lehrpersonen',
        // Vorbereitung (#329, U73)
        'template_sent_on' => 'Excel-Vorlage an die Primarschulverwaltungen',
        'data_delivery_due_on' => 'Datenlieferung der Primarschulen bis',
        'info_event_on' => 'Infoveranstaltung Eltern',
        'links_sent_on' => 'Linkversand an die Klassenlehrpersonen',
        'preliminary_talk_due_on' => 'Gespräch voraussichtliche Zuteilung bis',
        // Begriff vereinheitlicht (#328, U72): Übertrittsempfehlung ist kein Entscheid
        'assessment_due_on' => 'Übertrittsempfehlung (Gesamtbeurteilung) bis',
        // Übertrittsgespräche (#580): ein Zeitraum vor der Frist ZE1
        'transfer_talks_from_on' => 'Übertrittsgespräche von',
        'transfer_talks_to_on' => 'Übertrittsgespräche bis',
        'gymnasium_exam_on' => 'Aufnahmeprüfung Gymnasium',
        'gymnasium_results_on' => 'Prüfungsentscheide Gymnasium bis',
        'second_talk_report_due_on' => 'Meldung Gespräche ohne Einigung bis',
        'second_talks_from_on' => 'Zweitgespräche ab',
        // Frist der Unterschriften (#326, U69): Erinnerung an die Klassenlehrpersonen davor
        'signatures_due_on' => 'Unterschriften der Eltern bis',
        // Einteilung durch die Sekundarschule (#563), meist in den Frühlingsferien: einmal bestätigen (#666)
        'placement_from_on' => 'Einteilung durch die Sekundarschule von',
        'placement_to_on' => 'Einteilung durch die Sekundarschule bis',
        'board_meeting_on' => 'Promotionssitzung der Schulpflege',
        // späteste Frist für den Entscheid (#580), nicht der Tag der Sitzung
        'board_decision_due_on' => 'Entscheid der Behörde bei Uneinigkeit bis',
        'attachments_due_on' => 'Abgabe Beilagen bis',
        'decision_letters_on' => 'Versand Zuteilungsbriefe',
        'effective_on' => 'Wirksam ab',
        // erste Umstufung in der Sekundarschule (#580)
        'first_regrading_on' => 'Erster Umstufungstermin',
    ];

    /**
     * Freiwillige Termine: Zeitplan der Zweitgespräche (#213, U49) und weitere Termine (#329, #326); zählen nicht für
     * «Terminplan vollständig».
     */
    public const OPTIONAL = ['second_talk_report_due_on', 'second_talks_from_on', 'template_sent_on', 'data_delivery_due_on',
        'links_sent_on', 'signatures_due_on', 'attachments_due_on', 'decision_letters_on',
        'gymnasium_exam_on', 'gymnasium_results_on', 'placement_from_on', 'placement_to_on', 'pre_information_on',
        'transfer_talks_from_on', 'transfer_talks_to_on', 'board_decision_due_on', 'first_regrading_on'];

    /** Zeiträume aus zwei Terminen (#563, #580): «von» → [«bis», Bezeichnung des Zeitraums]. */
    public const RANGES = [
        'transfer_talks_from_on' => ['transfer_talks_to_on', 'Übertrittsgespräche'],
        'placement_from_on' => ['placement_to_on', 'Einteilung durch die Sekundarschule'],
    ];

    /** Fristen der Einschulung (Formular «Einschulung bearbeiten»), in der chronologischen Liste mit aufgeführt (#329). */
    public const DEADLINES = [
        'placement_requests_due_on' => 'Einteilungsgesuche bis',
        'submission_due_on' => 'Frist Zuteilungsentscheid 1',
        'second_submission_due_on' => 'Frist Zuteilungsentscheid 2',
        'links_valid_until_on' => 'Zugänge gültig bis',
    ];

    /** Termine, die vor der gesetzlichen Frist für Einigung oder Überweisung liegen müssen (#828). */
    private const BEFORE_REFERRAL = ['assessment_due_on', 'transfer_talks_from_on', 'transfer_talks_to_on', 'second_talk_report_due_on',
        'second_talks_from_on', 'signatures_due_on', 'submission_due_on', 'second_submission_due_on'];

    /** Höchstlänge eines Hinweises je Termin (#573). */
    public const NOTE_MAX = 200;

    /**
     * Vorschläge für die Hinweise eines neuen Schuljahrs (#573); intern, nur mit `transition_rounds.write` sichtbar.
     *
     * @var array<string, string>
     */
    public const DEFAULT_NOTES = [
        'pre_information_on' => 'Vorinformation und Terminplan mitsenden.',
        'template_sent_on' => 'Excel-Vorlage und Anleitung bereitstellen.',
        'data_delivery_due_on' => 'Listen einlesen und prüfen.',
        'info_event_on' => 'Einladung, Raum und Unterlagen vorbereiten.',
        'links_sent_on' => 'Zugänge an die Klassenlehrpersonen senden.',
        'assessment_due_on' => 'Stand der Empfehlungen prüfen.',
        'transfer_talks_from_on' => 'Stand der Gespräche verfolgen.',
        'second_talk_report_due_on' => 'Gemeldete Gespräche einplanen.',
        'signatures_due_on' => 'Fehlende Unterschriften nachfassen.',
        'placement_requests_due_on' => 'Gesuche erfassen.',
        'submission_due_on' => 'Offene Formulare prüfen und erinnern.',
        'placement_from_on' => 'Klasseneinteilung vorbereiten.',
        'board_meeting_on' => 'Unterlagen für die Schulpflege zusammenstellen.',
        'board_decision_due_on' => 'Offene Entscheide der Schulpflege nachfassen.',
        'attachments_due_on' => 'Beilagen auf Vollständigkeit prüfen.',
        'decision_letters_on' => 'Zuteilungsbriefe mit Beilagen versenden.',
        'first_regrading_on' => 'Umstufungen vorbereiten.',
    ];

    /** @return list<string> Termine und Fristen, zu denen ein Hinweis erfasst werden kann */
    public static function noteKeys(): array
    {
        return array_keys([...self::FIELDS, ...self::DEADLINES]);
    }

    /**
     * Gespeicherte Hinweise (#573). Nur an Konten mit `transition_rounds.write` ausgeben (Auflage 1572).
     *
     * @return array<string, string>
     */
    public static function notes(TransitionRound $round): array
    {
        return array_intersect_key($round->schedule_notes ?? [], array_flip(self::noteKeys()));
    }

    /** Freitext im Terminplan: Hinweise je Termin sowie Zeit und Ort der Infoveranstaltung (Auflagen 1570, 2157). */
    public static function hasNotes(TransitionRound $round): bool
    {
        return $round->schedule_notes !== null || $round->info_event_place !== null;
    }

    /** Freitext im Terminplan löschen (Auflagen 1570, 2157): Lösch-Job und «Übertrittsdaten löschen». */
    public static function clearNotes(TransitionRound $round): void
    {
        $round->schedule_notes = null;
        $round->info_event_place = null;
        $round->save();
    }

    /**
     * Erwartete Reihenfolge des Ablaufs (§ 9). Die Frist Einteilungsgesuche fehlt bewusst: sie liegt je nach Jahr vor
     * oder nach der Frist ZE1.
     */
    private const ORDER = [
        'info_event_on' => 'Infoveranstaltung Eltern',
        'preliminary_talk_due_on' => 'Gespräch voraussichtliche Zuteilung',
        'assessment_due_on' => 'Übertrittsempfehlung',
        'submission_due_on' => 'Frist ZE1',
        'second_submission_due_on' => 'Frist ZE2',
        'board_meeting_on' => 'Promotionssitzung der Schulpflege',
        'effective_on' => 'Wirksam ab',
    ];

    /** Kette der Gespräche mit Einigung (#213), wenn der Zeitplan für Gespräche ohne Einigung gesetzt ist. */
    private const ORDER_AGREED = [
        'info_event_on' => 'Infoveranstaltung Eltern',
        'preliminary_talk_due_on' => 'Gespräch voraussichtliche Zuteilung',
        'assessment_due_on' => 'Übertrittsempfehlung',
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

    /**
     * Alle gesetzten Termine und Fristen chronologisch (#329, U73). Gleicher Tag: Reihenfolge wie in FIELDS.
     *
     * @return list<array{key: string, label: string, date: string}>
     */
    public static function chronological(TransitionRound $round): array
    {
        $entries = [];
        $position = 0;
        foreach ([...self::FIELDS, ...self::DEADLINES] as $field => $label) {
            $value = $round->getAttribute($field);
            $position++;
            if ($value instanceof Carbon) {
                $entries[] = ['key' => $field, 'label' => $label, 'date' => $value->toDateString(), 'position' => $position];
            }
        }
        usort($entries, fn (array $a, array $b): int => [$a['date'], $a['position']] <=> [$b['date'], $b['position']]);

        return array_map(fn (array $e): array => ['key' => $e['key'], 'label' => $e['label'], 'date' => $e['date']], $entries);
    }

    /**
     * Terminprüfung (#666): Termine und Zeiträume, die in die Ferien oder auf ein Wochenende fallen, nie sperrend. Eine
     * Bestätigung gilt, solange der Prüfwert über Termin und Ferien gleich bleibt.
     *
     * @return list<array{key: string, label: string, date: string, until: string|null, message: string, fingerprint: string, statutory: bool, confirmed: bool}>
     */
    public static function checks(TransitionRound $round): array
    {
        if ($round->status === RoundStatus::Closed) {
            return [];   // nach dem Abschluss gibt es nichts mehr zu prüfen
        }
        $periods = SchoolHolidays::periods();
        $confirmed = $round->schedule_confirmations ?? [];
        $entries = [];
        foreach (self::chronological($round) as $entry) {
            $entries[$entry['key']] = $entry;
        }
        $checks = [];
        foreach ($entries as $key => $entry) {
            $from = array_search($key, array_map(fn (array $range): string => $range[0], self::RANGES), true);
            if ($from !== false && isset($entries[$from])) {
                continue;   // steckt im Zeitraum
            }
            [$to, $label] = self::RANGES[$key] ?? [null, ''];
            $until = $to !== null && isset($entries[$to]) ? $entries[$to]['date'] : null;
            $message = $until === null
                ? SchoolHolidays::warning(Carbon::parse($entry['date']), $periods)
                : SchoolHolidays::rangeWarning(Carbon::parse($entry['date']), Carbon::parse($until), $periods);
            $statutory = self::statutoryWarning($round, $key, $until ?? $entry['date']);
            $message = implode(' und ', array_filter([$message, $statutory])) ?: null;
            if ($message === null) {
                continue;
            }
            $fingerprint = hash('sha256', implode('|', [$key, $entry['date'], (string) $until, $message]));
            $checks[] = ['key' => $key, 'label' => $until === null ? $entry['label'] : $label, 'date' => $entry['date'], 'until' => $until,
                'message' => $message, 'fingerprint' => $fingerprint, 'statutory' => $statutory !== null,
                // eine gesetzliche Frist lässt sich nicht als gewollt bestätigen (#828)
                'confirmed' => $statutory === null && ($confirmed[$key] ?? null) === $fingerprint];
        }

        return $checks;
    }

    /**
     * Gesetzliche Frist (#828): Termine, die Einigung oder Überweisung erst nach Ende April zulassen. Der Entscheid der Schulpflege darf
     * später fallen, seine Termine gehören nicht dazu.
     */
    private static function statutoryWarning(TransitionRound $round, string $key, string $date): ?string
    {
        $deadline = Referrals::deadline($round);
        if (! in_array($key, self::BEFORE_REFERRAL, true) || $date <= $deadline->toDateString()) {
            return null;
        }

        return 'liegt nach dem '.$deadline->format('d.m.Y').'. Bis dann braucht es eine Einigung oder die Überweisung an die Schulpflege ('.Referrals::BASIS.')';
    }

    /** Bestätigung setzen oder zurücknehmen; überholte Bestätigungen fallen dabei weg. */
    public static function confirmCheck(TransitionRound $round, string $key, bool $confirmed): void
    {
        $valid = [];
        foreach (self::checks($round) as $check) {
            if ($check['key'] === $key ? $confirmed : $check['confirmed']) {
                $valid[$check['key']] = $check['fingerprint'];
            }
        }
        $round->schedule_confirmations = $valid === [] ? null : $valid;
        $round->save();
    }

    /**
     * Offene Überschneidungen als Sätze (Meldung nach dem Speichern).
     *
     * @return list<string>
     */
    public static function warnings(TransitionRound $round): array
    {
        $warnings = [];
        foreach (self::checks($round) as $check) {
            if (! $check['confirmed']) {
                $date = Carbon::parse($check['date'])->format('d.m.Y').($check['until'] === null ? '' : ' bis '.Carbon::parse($check['until'])->format('d.m.Y'));
                $warnings[] = '«'.$check['label'].'» ('.$date.') '.$check['message'].'.';
            }
        }

        return $warnings;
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
