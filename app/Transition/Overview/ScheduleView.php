<?php

namespace App\Transition\Overview;

use App\Models\SchoolLogo;
use App\Models\TransitionClass;
use App\Models\TransitionRound;
use App\Support\RegistrySettings;
use App\Support\SchoolHolidays;
use App\Transition\Deadline;
use App\Transition\Process\RoundSchedule;
use Illuminate\Support\Carbon;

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
        'pre_information_on', 'template_sent_on', 'info_event_on', 'data_delivery_due_on', 'links_sent_on', 'preliminary_talk_due_on',
        'assessment_due_on', 'gymnasium_exam_on', 'gymnasium_results_on', 'placement_requests_due_on', 'submission_due_on', 'signatures_due_on',
        'placement_from_on', 'placement_to_on', 'attachments_due_on', 'decision_letters_on', 'links_valid_until_on',
        'effective_on', 'transfer_talks_from_on', 'transfer_talks_to_on', 'first_regrading_on',
    ];

    /**
     * Verwaltung Sek: alle gesetzten Termine. Mit `$withNotes` (nur mit `transition_rounds.write`, Auflage 1572) je mit
     * internem Hinweis (#573); sonst, wie bei den anderen Gruppen, ohne den Schlüssel `note`.
     *
     * @return list<array{key: string, label: string, date: string, until: string|null, note?: string|null}>
     */
    public static function all(TransitionRound $round, bool $withNotes): array
    {
        if (! $withNotes) {
            return self::entries($round, null);
        }
        $notes = RoundSchedule::notes($round);

        return array_map(function (array $entry) use ($notes): array {
            // ein Zeitraum trägt die Hinweise zu «von» und «bis»
            $keys = $entry['until'] !== null ? [$entry['key'], RoundSchedule::RANGES[$entry['key']][0]] : [$entry['key']];
            $note = implode(' ', array_filter(array_map(fn (string $key): ?string => $notes[$key] ?? null, $keys)));

            return $entry + ['note' => $note === '' ? null : $note];
        }, self::entries($round, null));
    }

    /** @return list<ScheduleEntry> Schulverwaltung einer Primarschulgemeinde */
    public static function primary(TransitionRound $round): array
    {
        return self::entries($round, self::PUBLIC_KEYS);
    }

    /**
     * Klassenlehrperson: dazu die Frist Zuteilungsentscheid 2, soweit ihre Klassenseite sie zeigt. Bei verlängerter Frist der
     * Klasse steht stattdessen beim Zuteilungsentscheid 1 das verlängerte Datum.
     *
     * @return list<ScheduleEntry>
     */
    public static function teacher(TransitionClass $class): array
    {
        $deadline = Deadline::forClass($class);
        if ($class->deadline_extended_until === null || ! $class->deadline_extended_until->equalTo($deadline)) {
            return self::entries($class->round, [...self::PUBLIC_KEYS, 'second_submission_due_on']);
        }
        $entries = array_map(
            fn (array $entry): array => $entry['key'] === 'submission_due_on'
                ? [...$entry, 'label' => $entry['label'].' (verlängert)', 'date' => $deadline->toDateString()]
                : $entry,
            self::entries($class->round, self::PUBLIC_KEYS),
        );
        usort($entries, fn (array $a, array $b): int => $a['date'] <=> $b['date']);

        return $entries;
    }

    /**
     * Kopf des Druckblatts der Terminliste (#574), mit dem Logo der Schule, falls hinterlegt (#578).
     *
     * @return array{school: string, logo: string|null, school_year: string}
     */
    public static function sheet(TransitionRound $round): array
    {
        return ['school' => RegistrySettings::school()['name'], 'logo' => SchoolLogo::url(), 'logo_placement' => SchoolLogo::placement()->value, 'school_year' => $round->schoolYearLabel('lang')];
    }

    /**
     * Ferien im Zeitraum der Einschulungen: vom Schuljahr davor bis Ende des Jahres mit dem Schulbeginn. Ohne Einschulung rund um heute.
     *
     * @return list<array{name: string, from: string, until: string}>
     */
    public static function holidays(?TransitionRound ...$rounds): array
    {
        $years = array_map(fn (TransitionRound $round): int => $round->school_year_start, array_values(array_filter($rounds)));
        [$first, $last] = $years === []
            ? [now()->subMonths(6), now()->addMonths(18)]
            : [Carbon::create(min($years) - 1, 8, 1), Carbon::create(max($years), 12, 31)];

        return array_map(fn (array $p): array => [
            'name' => $p['name'], 'from' => $p['from']->toDateString(), 'until' => $p['to']->toDateString(),
        ], array_values(array_filter(SchoolHolidays::periods(), fn (array $p): bool => $p['to']->gte($first) && $p['from']->lte($last))));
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
        // «bis» steckt im Zeitraum, wenn auch «von» gesetzt und sichtbar ist
        foreach (RoundSchedule::RANGES as $from => [$to, $label]) {
            if (isset($dates[$from], $dates[$to])) {
                $dates[$from] = ['label' => $label, 'until' => $dates[$to]['date']] + $dates[$from];
                unset($dates[$to]);
            }
        }
        $result = [];
        foreach ($dates as $key => $entry) {
            $result[] = ['key' => $key, 'label' => $entry['label'], 'date' => $entry['date'], 'until' => $entry['until'] ?? null];
        }

        return $result;
    }
}
