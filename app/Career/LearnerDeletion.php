<?php

namespace App\Career;

use App\Access\HouseSight;
use App\Models\CareerClassAssignment;
use App\Models\CareerEvent;
use App\Models\CareerMeasure;
use App\Models\Learner;
use App\Models\TransitionStudent;
use App\Retention\Holds;
use App\Retention\RestrictionHold;
use App\Retention\RetentionDates;
use App\Support\Organization;
use App\Support\SchoolYear;
use Carbon\CarbonImmutable;
use EduKSX\Core\Data\DataChanges;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Löschvorschlag und Löschen einer Person der Schullaufbahn (#256, Story 22-8, R9, Auflagen 128, 225, 534).
 *
 * - Vorgeschlagen ist eine Person, deren letztes Ereignis ein Austritt ist, sobald das folgende Schuljahr (Stichtag des
 *   Schuljahrs nach dem Schuljahr des Austritts, SchoolYear::cutoff) seit 30 Tagen läuft
 *   (registry.retention.career_days_after_school_year) und keine Rekurs-Sperre besteht.
 * - Rekurs-Sperre wie im Lösch-Job (App\Retention\Holds, Auflagen 91, 915, 957): ein verknüpftes Kind des Übertritts
 *   (transition_students.learner_id) mit hängigem Verfahren der Stufe 3, hängigem Rekurs oder laufender Rekursfrist.
 * - Gelöscht wird nur auf Knopfdruck (R9), nie automatisch: Person mit Ereignissen, Klassenzuteilungen und
 *   sonderpädagogischen Massnahmen (Fremdschlüssel CASCADE). Die Historie dieser Datensätze wird sofort entfernt; es bleibt
 *   nur der Eintrag «deleted» der Person ohne Werte (Nachweis), den der Lösch-Job nach 30 Tagen entfernt (U58).
 * - Verknüpfte Übertrittsdaten bleiben (eigene Fristen): der Verweis transition_students.learner_id wird über den
 *   Fremdschlüssel geleert (SET NULL), career_transferred_at bleibt, damit die Übernahme die Person nicht neu anlegt.
 * - Nachweis im Sicherheitsprotokoll `career.learner_deleted` nur mit ID und Anzahlen, nie mit Inhalten.
 */
final class LearnerDeletion
{
    /**
     * Austritt und Fälligkeit des Löschvorschlags; null, wenn das letzte Ereignis kein Austritt ist. Braucht die
     * Beziehung timeline (zeitliche Reihenfolge).
     *
     * @return array{exit_on: CarbonImmutable, due_on: CarbonImmutable}|null
     */
    public static function proposal(Learner $learner): ?array
    {
        /** @var Collection<int, CareerEvent> $events */
        $events = $learner->timeline;
        $last = $events->last();
        if ($last === null || $last->event_type !== CareerEventType::Exit) {
            return null;
        }

        return [
            'exit_on' => CarbonImmutable::parse($last->occurred_on->toDateString(), RetentionDates::TIMEZONE),
            'due_on' => self::dueOn($last),
        ];
    }

    /** Beginn des Schuljahrs nach dem Austritt (eingestellter Stichtag, 00:00 Europe/Zurich) + 30 Tage. */
    public static function dueOn(CareerEvent $exit): CarbonImmutable
    {
        ['month' => $month, 'day' => $day] = SchoolYear::cutoff();
        $begin = CarbonImmutable::create($exit->school_year_start + 1, $month, $day, 0, 0, 0, RetentionDates::TIMEZONE)
            ?? throw new \LogicException('Stichtag ungültig.');

        return $begin->addDays(RetentionDates::int('career_days_after_school_year', 30));
    }

    /** Rekurs-Sperre über die verknüpften Kinder des Übertritts (in der Transaktion erneut geprüft). */
    public static function appealHeld(Learner $learner, CarbonImmutable $asOf): bool
    {
        foreach (TransitionStudent::query()->where('learner_id', $learner->id)->pluck('id') as $studentId) {
            if (Holds::appealPending((string) $studentId, $asOf)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Stand für die Detailseite: null (nicht ausgetreten), sonst Fälligkeit, fällig, Rekurs-Sperre und eingeschränkte Bearbeitung (#506).
     *
     * @return array{exit_on: string, due_on: string, due: bool, held: bool, restricted: bool}|null
     */
    public static function state(Learner $learner, CarbonImmutable $asOf): ?array
    {
        $proposal = self::proposal($learner);
        if ($proposal === null) {
            return null;
        }
        $due = ! $asOf->lt($proposal['due_on']);

        return [
            'exit_on' => $proposal['exit_on']->toDateString(),
            'due_on' => $proposal['due_on']->toDateString(),
            'due' => $due,
            'held' => $due && self::appealHeld($learner, $asOf),
            'restricted' => $due && RestrictionHold::pending(RestrictionHold::LEARNERS, $learner->id, $asOf, $proposal['due_on']),
        ];
    }

    /**
     * Ausgetretene Personen, deren Löschvorschlag gilt, ohne Rekurs-Sperre; dazu die Zahl der gesperrten (ohne Namen).
     *
     * @param  HouseSight|null  $sight  nur sichtbare Personen (#439 R2); null: Lösch-Job, ganze Schule
     * @return array{items: list<array{learner: Learner, exit_on: CarbonImmutable, due_on: CarbonImmutable}>, held: int, restricted: int}
     */
    public static function proposals(CarbonImmutable $asOf, ?HouseSight $sight = null): array
    {
        // letztes Ereignis (Datum, dann Erfassung) ist ein Austritt; wie die Übersicht der Schullaufbahn
        $last = CareerEvent::query()->select('event_type')
            ->whereColumn('career_events.learner_id', 'learners.id')
            ->orderByDesc('occurred_on')->orderByDesc('created_at')->orderByDesc('id')->limit(1);
        $items = [];
        $held = 0;
        $restricted = 0;
        $tracked = RestrictionHold::tracked(RestrictionHold::LEARNERS);
        ($sight ?? new HouseSight(null))->learners(Learner::query())->with('timeline')
            // Unterabfrage aus dem Query-Builder (mit Bindungen und Organisations-Scope), kein Benutzertext im SQL
            // @phpstan-ignore argument.type
            ->whereRaw('('.$last->toSql().') = ?', [...$last->getBindings(), CareerEventType::Exit->value])
            ->orderBy('family_name')->orderBy('given_name')->orderBy('id')
            ->chunk(200, function (Collection $learners) use ($asOf, $tracked, &$items, &$held, &$restricted): void {
                foreach ($learners as $learner) {
                    /** @var Learner $learner */
                    $proposal = self::proposal($learner);
                    if ($proposal === null || $asOf->lt($proposal['due_on'])) {
                        continue;
                    }
                    if (isset($tracked[$learner->id]) && RestrictionHold::pending(RestrictionHold::LEARNERS, $learner->id, $asOf, $proposal['due_on'])) {
                        $restricted++;

                        continue;
                    }
                    if (self::appealHeld($learner, $asOf)) {
                        $held++;

                        continue;
                    }
                    $items[] = ['learner' => $learner] + $proposal;
                }
            });

        return ['items' => $items, 'held' => $held, 'restricted' => $restricted];
    }

    /**
     * Person mit Schullaufbahn löschen, wenn der Löschvorschlag gilt und keine Rekurs-Sperre besteht (erneut geprüft
     * unter Zeilensperre) und die Archivierung in der Schulverwaltungsanwendung bestätigt ist (Auflage 2565).
     *
     * @return array{result: 'deleted'|'not_archived'|'not_due'|'held'|'restricted'|'gone', counts?: array<string, int>}
     */
    public function delete(Learner $learner, CarbonImmutable $asOf, bool $archiveConfirmed): array
    {
        if (! $archiveConfirmed) {
            return ['result' => 'not_archived'];
        }

        return DB::transaction(function () use ($learner, $asOf, $archiveConfirmed): array {
            $locked = Learner::query()->whereKey($learner->id)->lockForUpdate()->first();
            if ($locked === null) {
                return ['result' => 'gone'];
            }
            $locked->load('timeline');
            $proposal = self::proposal($locked);
            if ($proposal === null || $asOf->lt($proposal['due_on'])) {
                return ['result' => 'not_due'];
            }
            if (RestrictionHold::pending(RestrictionHold::LEARNERS, $locked->id, $asOf, $proposal['due_on'])) {
                return ['result' => 'restricted'];
            }
            if (self::appealHeld($locked, $asOf)) {
                return ['result' => 'held'];
            }

            $ids = [
                'learners' => [$locked->id],
                'career_events' => CareerEvent::query()->where('learner_id', $locked->id)->pluck('id')->map(fn ($id): string => (string) $id)->all(),
                'career_class_assignments' => CareerClassAssignment::query()->where('learner_id', $locked->id)->pluck('id')->map(fn ($id): string => (string) $id)->all(),
                'career_measures' => CareerMeasure::query()->where('learner_id', $locked->id)->pluck('id')->map(fn ($id): string => (string) $id)->all(),
            ];
            $links = TransitionStudent::query()->where('learner_id', $locked->id)->count();

            // Historie der Person und ihrer Datensätze sofort entfernen (Auflage 128); der Eintrag «deleted» der Person
            // entsteht danach ohne Werte und bleibt als Nachweis bis zum Lösch-Job (U58)
            $history = 0;
            foreach ($ids as $table => $subjectIds) {
                foreach (array_chunk($subjectIds, 500) as $chunk) {
                    $history += DB::table(DataChanges::table())->where('organization_id', $locked->organization_id)
                        ->where('subject_type', $table)->whereIn('subject_id', $chunk)->delete();
                }
            }

            // Kinder ausdrücklich löschen (Anzahlen stimmen auch ohne aktive Fremdschlüssel, z. B. SQLite ohne PRAGMA);
            // über den Query-Builder, damit keine neue Historie entsteht. Die Fremdschlüssel (CASCADE) bleiben als Netz.
            foreach ([CareerEvent::class, CareerClassAssignment::class, CareerMeasure::class] as $model) {
                $model::query()->where('learner_id', $locked->id)->toBase()->delete();
            }
            $locked->delete();
            // Verweis des Übertritts ausdrücklich lösen, gleichwertig zum Fremdschlüssel SET NULL: über den Query-Builder
            // ohne Historie und ohne lock_version, weil nur ein Bezug ohne Inhalt geleert wird (Auflage 974)
            TransitionStudent::query()->where('learner_id', $locked->id)->toBase()->update(['learner_id' => null]);

            $counts = [
                'events' => count($ids['career_events']),
                'class_assignments' => count($ids['career_class_assignments']),
                'measures' => count($ids['career_measures']),
                'history' => $history,
                'transition_links' => $links,
            ];
            // Archivierung in der Schulverwaltungsanwendung bestätigt: Voraussetzung jeder Löschung (Auflage 2565)
            SecurityLog::record('career.learner_deleted', Organization::id(), ['learner_id' => $locked->id, 'archive_confirmed' => $archiveConfirmed] + $counts);

            return ['result' => 'deleted', 'counts' => $counts];
        });
    }
}
