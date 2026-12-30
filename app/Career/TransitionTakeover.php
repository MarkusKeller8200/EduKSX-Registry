<?php

namespace App\Career;

use App\Models\Learner;
use App\Models\SecondaryClassAssignment;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Outbox\Outbox;
use App\Retention\Holds;
use App\Retention\RestrictionHold;
use App\Statistics\StatisticsArchive;
use App\Support\Organization;
use App\Support\SchoolYear;
use App\Transition\ClassAssignment\ClassAssignmentService;
use App\Transition\Process\EffectivePlacement;
use Carbon\CarbonImmutable;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Übernahme einer abgeschlossenen Einschulung in die Schullaufbahn (#81) und Löschvorschlag der Übertrittsdaten danach
 * (Purposes transition_students «K1: Übernahme in die Schullaufbahn, danach löschen», Konzept registry R9).
 *
 * Übernommen werden nur K1 (Name, Vorname, Geburtsdatum, Referenz platform_id), die Abteilung und die
 * Anforderungsstufen (#124) der massgebenden Zuteilung (EffectivePlacement) und der Name der abgebenden Schule
 * (Auflage 218). Nie K2–K4 (AHV-Nummer, Nationalität,
 * Adresse, Eltern, Rückseite). Kinder ohne Abteilung im massgebenden Entscheid (z. B. Gymnasium, offen) bleiben aussen
 * vor. Dubletten: zuerst die bestehende Verknüpfung, dann platform_id, dann Name, Vorname und Geburtsdatum; Treffer über
 * den Namen werden gezählt und je Paar im Sicherheitsprotokoll festgehalten (Auflage 219, nur IDs).
 *
 * Klasseneinteilung (#31, K8, Auflage 534): Ist ein übernommenes Kind einem Schulhaus (und einer Klasse) eingeteilt,
 * entsteht eine Klassenzuteilung mit Zeitraum ab Beginn des Schuljahres (Abschrift der Namen, ohne Abteilung). Kinder
 * ohne Klasse werden gezählt (without_class), die Übernahme läuft trotzdem.
 */
final class TransitionTakeover
{
    /** Tage nach Beginn des Schuljahres bis zum Löschvorschlag (R9: Rekursfrist abgelaufen, Schuljahr begonnen, +30 Tage). */
    public const DELETE_AFTER_DAYS = 30;

    /**
     * @return array{created: int, linked_platform: int, linked_name: int, reentered: int, already: int, without_division: int, conflicts: int, not_entering: int, without_class: int}
     */
    public function run(TransitionRound $round, ?string $userId): array
    {
        if (! $round->isClosed()) {
            throw new \LogicException('Nur abgeschlossene Einschulungen lassen sich übernehmen.');
        }
        $counts = ['created' => 0, 'linked_platform' => 0, 'linked_name' => 0, 'reentered' => 0, 'already' => 0, 'without_division' => 0, 'conflicts' => 0, 'not_entering' => 0, 'without_class' => 0];
        $entryDate = self::schoolYearBegin($round)->toDateString();

        $students = TransitionStudent::query()->where('transition_round_id', $round->id)
            ->with(['placementDecisions', 'form', 'transitionClass.school'])->orderBy('family_name')->orderBy('given_name')->orderBy('id')->get();

        foreach ($students as $student) {
            // «nicht eintretend» (#67, U31) bzw. Eintritt an eine andere Schule (#324, Auflage 1233): nicht übernehmen
            if ($student->isNotPlaced()) {
                $counts['not_entering']++;

                continue;
            }
            if ($student->career_transferred_at !== null) {
                $counts['already']++;

                continue;
            }
            $placement = EffectivePlacement::of($student);
            if ($placement === null) {
                $counts['without_division']++;

                continue;
            }
            DB::transaction(function () use ($student, $placement, $entryDate, $userId, &$counts): void {
                // gleichzeitige Übernahme derselben Einschulung: Kind sperren und erneut prüfen
                $fresh = TransitionStudent::query()->whereKey($student->id)->lockForUpdate()->first();
                if ($fresh === null || $fresh->career_transferred_at !== null || $fresh->isNotPlaced()) {
                    $counts['already']++;

                    return;
                }
                [$learner, $how] = $this->match($student);
                if ($learner !== null) {
                    Learner::query()->whereKey($learner->id)->lockForUpdate()->first();
                }
                ['conflict' => $conflict, 'enters' => $enters] = self::outcome($learner, $how, $entryDate);
                if ($conflict !== null) {
                    $counts['conflicts']++;
                    SecurityLog::record('career.takeover_conflict', Organization::id(), [
                        'transition_student_id' => $student->id, 'learner_id' => $learner?->id, 'reason' => $conflict,
                    ]);

                    return;
                }
                $entry = [
                    'event_type' => CareerEventType::Entry->value,
                    'occurred_on' => $entryDate,
                    'school_year_start' => SchoolYear::of(Carbon::parse($entryDate, 'Europe/Zurich')),
                    'school_level' => SchoolLevel::Secondary->value,
                    'grade' => 1,
                    'division' => $placement->division->value,
                    // Anforderungsstufen je Niveaufach (#124); ohne Niveaus leer
                    'levels' => $placement->levels !== [] ? $placement->levels : null,
                    'origin_school' => $student->schoolName(),
                    'recorded_by_id' => $userId,
                ];

                if ($learner === null) {
                    $learner = Learner::query()->create([
                        'family_name' => trim($student->family_name),
                        'given_name' => trim($student->given_name),
                        'born_on' => $student->born_on->toDateString(),
                        'platform_id' => $student->platform_id,
                    ]);
                    $event = $learner->events()->create($entry);
                    Outbox::careerEvent('registry.learner.enrolled', $learner, $event);
                    $counts['created']++;
                } else {
                    // schon eingetreten: nur verknüpfen, kein zweiter Eintritt
                    if ($enters) {
                        $event = $learner->events()->create($entry);
                        Outbox::careerEvent('registry.learner.enrolled', $learner, $event);
                        $counts['reentered']++;
                    }
                    $counts[$how === 'platform' ? 'linked_platform' : 'linked_name']++;
                    if ($how === 'name') {
                        SecurityLog::record('career.takeover_linked_by_name', Organization::id(), [
                            'transition_student_id' => $student->id, 'learner_id' => $learner->id,
                        ]);
                    }
                }

                $fresh->forceFill(['learner_id' => $learner->id, 'career_transferred_at' => now()])->save();

                // Klasseneinteilung übernehmen (K8); ohne Klasse nur zählen. Nach der Sperre des Kindes frisch laden:
                // Einteilen sperrt zuerst das Kind, eine gleichzeitige Umteilung ist damit abgeschlossen.
                $assignment = SecondaryClassAssignment::query()->where('transition_round_id', $fresh->transition_round_id)
                    ->where('transition_student_id', $fresh->id)->with(['house', 'secondaryClass'])->first();
                if ($assignment !== null) {
                    ClassAssignmentService::writeCareer($learner->id, $entryDate, $assignment->house, $assignment->secondaryClass, $userId);
                }
                if ($assignment?->secondary_class_id === null) {
                    $counts['without_class']++;
                }
            });
        }

        if ($round->career_transferred_at === null && ($counts['created'] + $counts['linked_platform'] + $counts['linked_name']) > 0) {
            $round->forceFill(['career_transferred_at' => now()])->save();
        }
        SecurityLog::record('career.takeover', Organization::id(), ['transition_round_id' => $round->id] + $counts);

        return $counts;
    }

    /**
     * Was die Übernahme mit einem Treffer macht; dieselbe Regel für {@see run()} und {@see preview()}.
     *
     * - `platform_id`: Name und Geburtsdatum passen, aber die Person ist in connect eine andere, nicht verknüpfen
     * - `timeline`: Austritt nach dem Eintrittsdatum, die Reihenfolge stimmt nicht
     *
     * @return array{conflict: 'platform_id'|'timeline'|null, enters: bool} enters = erhält einen Eintritt
     */
    private static function outcome(?Learner $learner, ?string $how, string $entryDate): array
    {
        if ($how === 'conflict') {
            return ['conflict' => 'platform_id', 'enters' => false];
        }
        if ($learner === null) {
            return ['conflict' => null, 'enters' => true];
        }
        $last = $learner->events()->orderByDesc('occurred_on')->orderByDesc('created_at')->orderByDesc('id')->first();
        if (Learner::isActive($last)) {
            return ['conflict' => null, 'enters' => false];
        }

        return $last !== null && $last->occurred_on->toDateString() > $entryDate
            ? ['conflict' => 'timeline', 'enters' => false]
            : ['conflict' => null, 'enters' => true];
    }

    /**
     * Vorschau der Übernahme (#1005): was {@see run()} jetzt mit jedem offenen Kind machen würde, ohne etwas zu schreiben. Ohne
     * Abteilung und Entscheide (Auflage 2563).
     *
     * @return list<array{student: TransitionStudent, action: 'create'|'link'|'reenter'|'conflict', by_name: bool, reason: 'platform_id'|'timeline'|null, match: Learner|null, twin: bool}>
     */
    public function preview(TransitionRound $round): array
    {
        $entryDate = self::schoolYearBegin($round)->toDateString();
        $rows = [];
        /** @var array<string, string|null> $planned Kinder, die in diesem Lauf neu entstehen: Name und Geburtsdatum → platform_id */
        $planned = [];
        /** @var array<string, true> $plannedIds */
        $plannedIds = [];
        /** @var array<string, true> $reentered bestehende Personen, die in diesem Lauf schon wieder eintreten */
        $reentered = [];
        $students = TransitionStudent::query()->where('transition_round_id', $round->id)->whereNull('career_transferred_at')
            ->with(['placementDecisions', 'form'])->orderBy('family_name')->orderBy('given_name')->orderBy('id')->get();
        foreach ($students as $student) {
            if ($student->isNotPlaced() || EffectivePlacement::of($student) === null) {
                continue;
            }
            [$learner, $how] = $this->match($student);
            $key = mb_strtolower(trim($student->family_name)).'|'.mb_strtolower(trim($student->given_name)).'|'.$student->born_on->toDateString();
            // Ein früheres Kind dieser Liste legt die Person erst an: Dieses hier wird mit ihr verknüpft, wie im Lauf
            $twin = $learner === null && (array_key_exists($key, $planned) || ($student->platform_id !== null && isset($plannedIds[$student->platform_id])));
            if ($twin) {
                $samePlatform = $student->platform_id !== null && isset($plannedIds[$student->platform_id]);
                $conflict = ! $samePlatform && $planned[$key] !== null ? 'platform_id' : null;
                $rows[] = [
                    'student' => $student, 'action' => $conflict !== null ? 'conflict' : 'link', 'by_name' => $conflict === null && ! $samePlatform,
                    'reason' => $conflict, 'match' => null, 'twin' => true,
                ];

                continue;
            }
            ['conflict' => $conflict, 'enters' => $enters] = self::outcome($learner, $how, $entryDate);
            if ($learner === null) {
                $planned[$key] = $student->platform_id;
                if ($student->platform_id !== null) {
                    $plannedIds[$student->platform_id] = true;
                }
            }
            // Dasselbe Kind steht zweimal da: Der Eintritt entsteht einmal, danach wird nur noch verknüpft, wie im Lauf
            $again = $learner !== null && isset($reentered[$learner->id]);
            if ($learner !== null && $enters) {
                $reentered[$learner->id] = true;
            }
            $rows[] = [
                'student' => $student,
                'action' => match (true) {
                    $conflict !== null => 'conflict',
                    $learner === null => 'create',
                    $enters && ! $again => 'reenter',
                    default => 'link',
                },
                'by_name' => $how === 'name', 'reason' => $conflict, 'match' => $learner, 'twin' => $again,
            ];
        }

        return $rows;
    }

    /**
     * Übertrittsdaten der übernommenen Kinder löschen (Kaskade: Formular, Eltern, Rückseite, Entscheide, Unterschriften
     * mit signierten Dokumenten). Zurückgestellt werden Kinder mit Rekurs-Sperre (Auflage 91) und mit einem Dokument, das
     * beim Signaturdienst noch nicht gelöscht ist (sonst bliebe es dort ohne Nachweis liegen, Auflage 222).
     *
     * Eine Einschränkung der Bearbeitung hält ebenfalls zurück (#506); die Meldung nennt den Grund nicht einzeln.
     *
     * @return array{deleted: int, deferred: int}
     */
    public function deleteTransferred(TransitionRound $round): array
    {
        if (! self::deletionDue($round)) {
            throw new \LogicException('Der Löschvorschlag gilt noch nicht.');
        }
        $asOf = CarbonImmutable::now();
        StatisticsArchive::freeze($round);   // zuerst die Zahlen der Statistik (1629)
        $counts = ['deleted' => 0, 'appeal' => 0, 'deferred' => 0];
        $restricted = 0;
        $due = self::deletionProposedOn($round);
        $ids = TransitionStudent::query()->where('transition_round_id', $round->id)->whereNotNull('career_transferred_at')->orderBy('id')->pluck('id');
        foreach ($ids as $id) {
            // Sperren mit gesperrter Zeile prüfen, wie RoundDataDeletion
            $result = DB::transaction(function () use ($id, $asOf, $due): ?string {
                $student = TransitionStudent::query()->whereKey($id)->lockForUpdate()->first();
                if (! $student instanceof TransitionStudent) {
                    return null;
                }
                if (RestrictionHold::pending(RestrictionHold::STUDENTS, $student->id, $asOf, $due)) {
                    return 'restricted';
                }
                if (Holds::appealPending($student->id, $asOf)) {
                    return 'appeal';
                }
                if (Holds::remotePending($student->id)) {
                    return 'deferred';
                }
                $student->delete();

                return 'deleted';
            });
            if ($result === 'restricted') {
                $restricted++;
            } elseif ($result !== null) {
                $counts[$result]++;
            }
        }
        SecurityLog::record('career.transition_data_deleted', Organization::id(), ['transition_round_id' => $round->id] + $counts);

        return ['deleted' => $counts['deleted'], 'deferred' => $counts['appeal'] + $counts['deferred'] + $restricted];
    }

    /** Beginn des Schuljahres der Einschulung (Stichtag, Vorgabe 1. August). */
    public static function schoolYearBegin(TransitionRound $round): Carbon
    {
        ['month' => $month, 'day' => $day] = SchoolYear::cutoff();

        return Carbon::create($round->school_year_start, $month, $day, 0, 0, 0, 'Europe/Zurich') ?? throw new \LogicException('Stichtag ungültig.');
    }

    /** Ab wann die Übertrittsdaten zum Löschen vorgeschlagen sind; null vor der ersten Übernahme. */
    public static function deletionProposedOn(TransitionRound $round): ?Carbon
    {
        return $round->career_transferred_at !== null ? self::schoolYearBegin($round)->addDays(self::DELETE_AFTER_DAYS) : null;
    }

    public static function deletionDue(TransitionRound $round): bool
    {
        $on = self::deletionProposedOn($round);

        return $on !== null && ! now('Europe/Zurich')->lt($on);
    }

    /**
     * Abteilung der massgebenden Zuteilung (EffectivePlacement, #66 U30/U38): Rekursentscheid «geändert», sonst
     * Entscheid der Schulpflege, sonst ZE2 (einverstanden), sonst ZE1 (einverstanden). Braucht die Beziehungen
     * placementDecisions und form.
     */
    public static function division(TransitionStudent $student): ?string
    {
        return EffectivePlacement::of($student)?->division->value;
    }

    /** @return array{0: Learner|null, 1: string|null} */
    private function match(TransitionStudent $student): array
    {
        if ($student->platform_id !== null) {
            $learner = Learner::query()->where('platform_id', $student->platform_id)->first();
            if ($learner !== null) {
                return [$learner, 'platform'];
            }
        }
        $learner = Learner::query()
            ->whereRaw('lower(family_name) = ?', [mb_strtolower(trim($student->family_name))])
            ->whereRaw('lower(given_name) = ?', [mb_strtolower(trim($student->given_name))])
            ->whereDate('born_on', $student->born_on->toDateString())
            ->orderBy('created_at')->orderBy('id')->first();

        if ($learner !== null && $learner->platform_id !== null && $learner->platform_id !== $student->platform_id) {
            return [$learner, 'conflict'];
        }

        return [$learner, $learner !== null ? 'name' : null];
    }

    /**
     * Für die Anzeige: Kinder der Einschulung nach Stand der Übernahme (nur Anzahlen).
     *
     * @return array{students: int, transferred: int, open: int, without_division: int, not_entering: int}
     */
    public static function summary(TransitionRound $round): array
    {
        $all = TransitionStudent::query()->where('transition_round_id', $round->id)->with(['placementDecisions', 'form'])->get();
        // «nicht eintretend» (#67) bzw. andere Schule (#324) als eigene Zahl
        $students = $all->reject(fn (TransitionStudent $s): bool => $s->isNotPlaced());
        $transferred = $students->whereNotNull('career_transferred_at')->count();
        $open = $students->filter(fn (TransitionStudent $s): bool => $s->career_transferred_at === null && self::division($s) !== null)->count();

        return [
            'students' => $students->count(),
            'transferred' => $transferred,
            'open' => $open,
            'without_division' => $students->count() - $transferred - $open,
            'not_entering' => $all->count() - $students->count(),
        ];
    }
}
