<?php

namespace App\Transition\Overview;

use App\Models\MunicipalityDelivery;

/**
 * Ablauf für die Schulverwaltung Primar (#564, #901, Auflage 1568): feste Schritte mit den für die Gruppe
 * sichtbaren Terminen ({@see ScheduleView}) und dem eigenen Stand. Bewusst nicht der Assistent der Verwaltung Sek: keine
 * Zahlen der ganzen Einschulung, kein Stand zu Schulpflege, Zweitgesprächen, Einteilungsgesuchen, Klasseneinteilung und
 * Escola, Links nur auf eigene Seiten. Ablauf der Klassenlehrpersonen: {@see TeacherWorkflow}.
 *
 * @phpstan-import-type ScheduleEntry from ScheduleView
 *
 * @phpstan-type OwnState array{tone: 'done'|'action'|'overdue', label: string, link: array{href: string, label: string}|null}
 * @phpstan-type OwnStep array{key: string, number: int, label: string, office: string, own: bool, dates: list<ScheduleEntry>, state: OwnState|null}
 * @phpstan-type Summary array{tone: 'done'|'action'|'overdue', text: string, date: string|null}
 */
final class OwnWorkflow
{
    private const PRIMARY = 'Schulverwaltung Primar';

    private const SCHOOL = 'Sekundarschule';

    private const TEACHER = 'Klassenlehrperson';

    private const PARENTS = 'Eltern';

    /** Schritt → [Bezeichnung, Zuständigkeit, Termine] */
    private const STEPS = [
        'pre_information' => ['Vorinformation an Primarschulen und Lehrpersonen', self::SCHOOL, ['pre_information_on']],
        'delivery' => ['Liste der Lernenden liefern', self::PRIMARY, ['template_sent_on', 'data_delivery_due_on']],
        'completion' => ['Angaben ergänzen und Lieferung abschliessen', self::PRIMARY, []],
        'inform_parents' => ['Eltern informieren', self::SCHOOL, ['info_event_on']],
        'talks' => ['Gespräche führen und Empfehlung abgeben', self::TEACHER, ['links_sent_on', 'preliminary_talk_due_on', 'assessment_due_on', 'transfer_talks_from_on', 'transfer_talks_to_on']],
        'requests' => ['Einteilungsgesuche', self::PARENTS, ['placement_requests_due_on']],
        'decision' => ['Zuteilungsentscheid 1 abschliessen', self::TEACHER, ['submission_due_on']],
        'signatures' => ['Unterschriften einholen', self::TEACHER, ['signatures_due_on']],
        'gymnasium' => ['Aufnahmeprüfung Gymnasium', self::PARENTS, ['gymnasium_exam_on', 'gymnasium_results_on']],
        'placement' => ['Einteilung durch die Sekundarschule', self::SCHOOL, ['placement_from_on', 'placement_to_on']],
        'closing' => ['Zuteilungsbriefe und Abschluss', self::SCHOOL, ['attachments_due_on', 'decision_letters_on', 'links_valid_until_on', 'effective_on', 'first_regrading_on']],
    ];

    /**
     * Alle Schritte; einen Stand gibt es nur zu den eigenen (Auflage 1568).
     *
     * @param  list<ScheduleEntry>  $entries  schon nach der Positivliste gefiltert
     * @return list<OwnStep>
     */
    public static function primary(array $entries, MunicipalityDelivery $delivery): array
    {
        $steps = [];
        foreach (self::STEPS as $key => [$label, $office, $dates]) {
            $steps[] = [
                'key' => $key,
                'number' => count($steps) + 1,
                'label' => $label,
                'office' => $office,
                'own' => $office === self::PRIMARY,
                'dates' => array_values(array_filter($entries, fn (array $e): bool => in_array($e['key'], $dates, true))),
                'state' => match ($key) {
                    'delivery' => self::deliveryState($delivery),
                    'completion' => self::completionState($delivery),
                    default => null,
                },
            ];
        }

        return $steps;
    }

    /**
     * Stand der eigenen Datenlieferung in einem Satz, zuoberst auf der Seite.
     *
     * @return Summary
     */
    public static function summary(MunicipalityDelivery $delivery): array
    {
        return match (true) {
            // von selbst geschlossen, allenfalls mit Lücken: nicht als erledigt zeigen
            $delivery->completed_at !== null && $delivery->completed_automatically => ['tone' => 'overdue', 'text' => 'Ihre Datenlieferung wurde nach Ablauf der Frist geschlossen.', 'date' => $delivery->completed_at->toDateString()],
            $delivery->completed_at !== null => ['tone' => 'done', 'text' => 'Ihre Datenlieferung ist abgeschlossen.', 'date' => $delivery->completed_at->toDateString()],
            $delivery->isExpired() => ['tone' => 'overdue', 'text' => 'Die Frist für Ihre Datenlieferung ist abgelaufen.', 'date' => null],
            $delivery->delivered_at !== null => ['tone' => 'action', 'text' => 'Ihre Liste ist geliefert. Bitte die Angaben prüfen und die Lieferung abschliessen.', 'date' => null],
            $delivery->isOverdue() => ['tone' => 'overdue', 'text' => 'Ihre Liste der Lernenden fehlt noch. Die Frist war am:', 'date' => $delivery->due_on->toDateString()],
            default => ['tone' => 'action', 'text' => 'Bitte liefern Sie die Liste der Lernenden bis:', 'date' => $delivery->due_on->toDateString()],
        };
    }

    /** @return OwnState */
    private static function deliveryState(MunicipalityDelivery $delivery): array
    {
        if ($delivery->delivered_at !== null) {
            return ['tone' => 'done', 'label' => 'Geliefert am '.$delivery->delivered_at->format('d.m.Y'), 'link' => null];
        }

        if ($delivery->isExpired()) {
            return ['tone' => 'overdue', 'label' => 'Frist abgelaufen', 'link' => null];
        }

        return [
            'tone' => $delivery->isOverdue() ? 'overdue' : 'action',
            'label' => ($delivery->isOverdue() ? 'Überfällig seit ' : 'Ihre Frist: ').$delivery->due_on->format('d.m.Y'),
            'link' => ['href' => route('primar.import.create', $delivery->transition_round_id, false), 'label' => 'Klassenliste importieren'],
        ];
    }

    /** @return OwnState|null */
    private static function completionState(MunicipalityDelivery $delivery): ?array
    {
        return match (true) {
            $delivery->completed_at !== null && $delivery->completed_automatically => ['tone' => 'overdue', 'label' => 'Geschlossen nach Ablauf der Frist', 'link' => null],
            $delivery->completed_at !== null => ['tone' => 'done', 'label' => 'Abgeschlossen am '.$delivery->completed_at->format('d.m.Y'), 'link' => null],
            $delivery->isExpired() => ['tone' => 'overdue', 'label' => 'Frist abgelaufen', 'link' => null],
            // erst nach der Lieferung an der Reihe
            $delivery->delivered_at === null => null,
            default => ['tone' => 'action', 'label' => 'Noch offen', 'link' => ['href' => route('primar.kinder', $delivery->transition_round_id, false), 'label' => 'Lernende prüfen']],
        };
    }
}
