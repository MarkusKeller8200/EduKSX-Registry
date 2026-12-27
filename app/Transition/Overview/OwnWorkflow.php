<?php

namespace App\Transition\Overview;

use App\Models\MunicipalityDelivery;

/**
 * Ablauf für die Schulverwaltung Primar (#564, Auflage 1568): feste Schritte mit den für die Gruppe
 * sichtbaren Terminen ({@see ScheduleView}) und dem eigenen Stand. Bewusst nicht der Assistent der Verwaltung Sek: keine
 * Zahlen der ganzen Einschulung, kein Stand zu Schulpflege, Zweitgesprächen, Einteilungsgesuchen, Klasseneinteilung und
 * Escola, keine Links in die Verwaltung. Ablauf der Klassenlehrpersonen: {@see TeacherWorkflow}.
 *
 * @phpstan-import-type ScheduleEntry from ScheduleView
 *
 * @phpstan-type OwnStep array{label: string, office: string, dates: list<ScheduleEntry>, status: string|null}
 */
final class OwnWorkflow
{
    /** Erster Schritt (#577). */
    private const PRE_INFORMATION = ['Vorinformation an Primarschulen und Lehrpersonen', 'Sekundarschule', ['pre_information_on'], null];

    /**
     * @param  list<ScheduleEntry>  $entries  schon nach der Positivliste gefiltert
     * @return list<OwnStep>
     */
    public static function primary(array $entries, MunicipalityDelivery $delivery): array
    {
        $day = fn (mixed $date): string => $date->format('d.m.Y');

        return self::steps($entries, [
            self::PRE_INFORMATION,
            ['Liste der Kinder liefern', 'Schulverwaltung Primar', ['template_sent_on', 'data_delivery_due_on'],
                $delivery->delivered_at !== null
                    ? 'Liste geliefert am '.$day($delivery->delivered_at)
                    : 'Noch nicht geliefert, Ihre Frist: '.$day($delivery->due_on)],
            ['Angaben ergänzen und Lieferung abschliessen', 'Schulverwaltung Primar', [],
                $delivery->completed_at !== null ? 'Abgeschlossen am '.$day($delivery->completed_at) : ($delivery->isExpired() ? 'Frist abgelaufen' : 'Offen')],
            ...self::common(),
        ]);
    }

    /** @return list<array{string, string, list<string>, string|null}> */
    private static function common(): array
    {
        return [
            ['Eltern informieren', 'Sekundarschule', ['info_event_on'], null],
            ['Gespräche führen und Empfehlung abgeben', 'Klassenlehrperson', ['links_sent_on', 'preliminary_talk_due_on', 'assessment_due_on', 'transfer_talks_from_on', 'transfer_talks_to_on'], null],
            ['Einteilungsgesuche', 'Eltern', ['placement_requests_due_on'], null],
            ['Zuteilungsentscheid erfassen und abschliessen', 'Klassenlehrperson', ['submission_due_on', 'second_submission_due_on'], null],
            ['Unterschriften einholen', 'Klassenlehrperson', ['signatures_due_on'], null],
            ['Aufnahmeprüfung Gymnasium', 'Eltern', ['gymnasium_exam_on', 'gymnasium_results_on'], null],
            ['Einteilung durch die Sekundarschule', 'Sekundarschule', ['placement_from_on', 'placement_to_on'], null],
            ['Zuteilungsbriefe und Abschluss', 'Sekundarschule', ['attachments_due_on', 'decision_letters_on', 'links_valid_until_on', 'effective_on', 'first_regrading_on'], null],
        ];
    }

    /**
     * @param  list<ScheduleEntry>  $entries
     * @param  list<array{string, string, list<string>, string|null}>  $steps
     * @return list<OwnStep>
     */
    private static function steps(array $entries, array $steps): array
    {
        return array_map(fn (array $step): array => [
            'label' => $step[0],
            'office' => $step[1],
            'dates' => array_values(array_filter($entries, fn (array $e): bool => in_array($e['key'], $step[2], true))),
            'status' => $step[3],
        ], $steps);
    }
}
