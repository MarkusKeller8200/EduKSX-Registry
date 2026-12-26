<?php

namespace App\Transition\Overview;

use App\Models\TransitionClass;
use App\Models\TransitionRound;
use App\Support\SchoolHolidays;
use App\Transition\Deadline;
use App\Transition\Process\RoundSchedule;

/**
 * Terminplan unter «Überblick» (#564): welche Termine welche Gruppe sieht, als Positivliste im Backend (Entscheid Markus
 * 26.12.2026, Auflage 1567). Neue Termine sind für Primar und Klassenlehrpersonen erst sichtbar, wenn sie hier stehen.
 * Nur Daten aus dem Terminplan und die Ferien der Schule, keine Angaben zu Kindern.
 *
 * @phpstan-type ScheduleEntry array{key: string, label: string, date: string, until: string|null}
 */
final class ScheduleView
{
    /** Termine aus dem verschickten Terminplan: für Schulverwaltung Primar und Klassenlehrpersonen. */
    public const PUBLIC_KEYS = [
        'template_sent_on', 'info_event_on', 'data_delivery_due_on', 'links_sent_on', 'preliminary_talk_due_on',
        'assessment_due_on', 'gymnasium_exam_on', 'placement_requests_due_on', 'submission_due_on', 'signatures_due_on',
        'placement_from_on', 'placement_to_on', 'attachments_due_on', 'decision_letters_on', 'links_valid_until_on',
        'effective_on',
    ];

    /** «von» und «bis» der Einteilung stehen als ein Zeitraum. */
    private const PLACEMENT_LABEL = 'Einteilung durch die Sekundarschule';

    /**
     * Verwaltung Sek: alle gesetzten Termine.
     *
     * @return list<ScheduleEntry>
     */
    public static function all(TransitionRound $round): array
    {
        return self::entries($round, null);
    }

    /** @return list<ScheduleEntry> Schulverwaltung einer Primarschulgemeinde */
    public static function primary(TransitionRound $round): array
    {
        return self::entries($round, self::PUBLIC_KEYS);
    }

    /**
     * Klassenlehrperson: dazu die Frist Zuteilungsentscheid 2, soweit ihre Klassenseite sie zeigt (nicht bei verlängerter
     * Frist der Klasse).
     *
     * @return list<ScheduleEntry>
     */
    public static function teacher(TransitionClass $class): array
    {
        $extended = $class->deadline_extended_until !== null && $class->deadline_extended_until->equalTo(Deadline::forClass($class));

        return self::entries($class->round, $extended ? self::PUBLIC_KEYS : [...self::PUBLIC_KEYS, 'second_submission_due_on']);
    }

    /** @return list<array{name: string, from: string, until: string}> */
    public static function holidays(): array
    {
        return array_map(fn (array $p): array => [
            'name' => $p['name'], 'from' => $p['from']->toDateString(), 'until' => $p['to']->toDateString(),
        ], SchoolHolidays::periods());
    }

    /**
     * @param  list<string>|null  $visible  null = alle
     * @return list<ScheduleEntry>
     */
    private static function entries(TransitionRound $round, ?array $visible): array
    {
        $dates = [];
        foreach (RoundSchedule::chronological($round) as $entry) {
            if ($visible === null || in_array($entry['key'], $visible, true)) {
                $dates[$entry['key']] = $entry;
            }
        }
        $until = isset($dates['placement_from_on'], $dates['placement_to_on']) ? $dates['placement_to_on']['date'] : null;
        $result = [];
        foreach ($dates as $key => $entry) {
            if ($key === 'placement_to_on' && $until !== null) {
                continue;
            }
            $range = $key === 'placement_from_on' && $until !== null;
            $result[] = [
                'key' => $key,
                'label' => $range ? self::PLACEMENT_LABEL : $entry['label'],
                'date' => $entry['date'],
                'until' => $range ? $until : null,
            ];
        }

        return $result;
    }
}
