<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\AccountRights;
use App\Http\Controllers\Controller;
use App\Models\PlacementWish;
use App\Models\SecondaryClass;
use App\Models\SecondaryClassAssignment;
use App\Models\SecondarySchoolHouse;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Transition\ClassAssignment\ClassAssignmentOverview;
use App\Transition\ClassAssignment\ClassAssignmentService;
use App\Transition\ClassAssignment\ClassTeachers;
use App\Transition\ClassAssignment\SecondaryHouseRules;
use App\Transition\Process\EffectivePlacement;
use App\Transition\Process\PlacementWishes;
use App\Transition\Process\ProceedingMark;
use App\Transition\Process\WishKind;
use App\Transition\Process\WishOutcome;
use App\Transition\Process\WishRelations;
use App\Transition\ReadLog;
use App\Transition\SchoolModel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Klasseneinteilung (#31, K2–K5, K7): Einteilungsseite, Übersicht je Schulhaus und Klasse, Klassenliste, Abschluss.
 *
 * Rechte (Auflagen 521–527):
 * - Einteilungsseite, Klassenliste (mit Druck) und alle Änderungen nur mit class_assignments.write UND
 *   placement_decisions.read_sensitive (Route); Leseprotokoll für Abteilung und Namensliste (Auflage 529).
 * - Übersicht mit transition_rounds.read: ohne read_sensitive nur Kinderzahlen je Klasse, keine Abteilung (auch nicht
 *   die der Klasse), keine Zahl «Zuteilung offen» bzw. «nicht eingeteilt» und keine Gesamtzahl «eintretend», aus der
 *   sie sich errechnen liesse – serverseitig nicht geliefert.
 * - Zuteilungswünsche als Hinweis je Kind (#204, Z9, U46), ohne Automatik: Art, Auswahl (Schulhaus, Kind, Lehrperson)
 *   und Ergebnis für alle mit Zugang zur Einteilungsseite; «nicht mit Kind» nur zusätzlich mit
 *   placement_decisions.read_sensitive (Auflage 642). Bisheriger Freitext nie hier, nur auf der Seite des Kindes
 *   (Auflage 523). Ob ein Wunsch erfüllt ist, prüft die Seite schon beim Wählen (resources/js/lib/wish-check.ts, #705).
 * - Verfahren der Schulpflege als eigenes Kennzeichen, getrennt von den Wünschen (ProceedingMark, #705).
 */
class ClassAssignmentController extends Controller
{
    public function __construct(private readonly ClassAssignmentService $service) {}

    public function index(Request $request, TransitionRound $round): Response
    {
        $user = $this->user($request);
        $sensitive = AccountRights::granted($user, 'placement_decisions.read_sensitive');
        $students = ClassAssignmentOverview::students($round, [
            'transitionClass.school', 'municipality',
            'placementWishes' => fn ($q) => $q->visibleTo($sensitive)->with(['house', 'target.transitionClass', 'student']),
        ]);
        $counts = ClassAssignmentOverview::counts($round, $students);
        $houses = ClassAssignmentOverview::houses($round);
        $classNames = [];
        foreach ($houses as $house) {
            foreach ($house->classes as $class) {
                $classNames[$class->id] = $class;
            }
        }

        // Vorschlag aus der Schulhausregel bzw. der einzige Standort (#223, #709): nur für Kinder ohne Einteilung, nie gespeichert
        $suggest = SecondaryHouseRules::suggester($round);

        $teachers = ClassTeachers::of($round);
        $proceedings = ProceedingMark::for($round);
        $relations = WishRelations::of($students->flatMap(fn (TransitionStudent $s) => $s->placementWishes));

        $waiting = 0;
        $rows = [];
        foreach ($students as $student) {
            $proceeding = $proceedings->of($student);
            $placement = EffectivePlacement::of($student);
            if ($placement === null) {
                // ohne massgebende Zuteilung nur als Zahl «Zuteilung noch offen» (F4), es sei denn schon eingeteilt
                if ($student->classAssignment === null) {
                    $waiting += $proceeding['open'] !== null ? 1 : 0;

                    continue;
                }
            }
            $assignment = $student->classAssignment;
            $class = $assignment?->secondary_class_id !== null ? ($classNames[$assignment->secondary_class_id] ?? null) : null;
            $rows[] = [
                'id' => $student->id,
                'family_name' => $student->family_name,
                'given_name' => $student->given_name,
                'primary_school' => self::primarySchool($student),
                'primary_class' => $student->className(),
                'division' => $placement?->division->value,
                'house_id' => $assignment?->secondary_school_house_id,
                'class_id' => $assignment?->secondary_class_id,
                'suggested_house_id' => $assignment === null && $placement !== null
                    ? $suggest($student->transitionClass?->sending_school_id) : null,
                'lock_version' => $assignment?->lock_version,
                // Abteilung geändert seit Einteilung (K2.9)
                'division_changed' => $assignment !== null && $assignment->division_at_assignment !== null
                    && $assignment->division_at_assignment !== $placement?->division->value,
                'division_mismatch' => $class?->division !== null && $placement !== null && $class->division !== $placement->division->value,
                'changed_after_completion' => $assignment?->changed_after_completion_at !== null,
                'eligible' => $placement !== null,
                'proceeding' => $proceeding,
                'wishes' => array_values($student->placementWishes->map(fn (PlacementWish $w): array => [
                    'id' => $w->id,
                    'kind' => $w->kind,
                    'kind_label' => WishKind::tryFrom($w->kind)?->label() ?? $w->kind,
                    // Auswahl als Hinweis; bisheriger Freitext nicht (Auflage 523)
                    'detail' => match (true) {
                        $w->content !== null => null,
                        // der Name der Eltern sähe hier aus wie ein zugeordnetes Kind (#746)
                        $w->isUnassigned() => 'Kind noch nicht zugeordnet',
                        default => PlacementWishes::detail($w),
                    },
                    'secondary_school_house_id' => $w->secondary_school_house_id,
                    'target_student_id' => $w->target_student_id,
                    'teacher_classes' => $w->kind === WishKind::WithTeacher->value ? $teachers->classesFor($w->teacher_name) : [],
                    'relations' => $relations[$w->id] ?? [],
                    'outcome' => $w->outcome,
                    'outcome_label' => WishOutcome::tryFrom($w->outcome)?->label() ?? $w->outcome,
                ])->all()),
            ];
        }
        $ids = array_column($rows, 'id');
        if ($ids !== []) {
            ReadLog::placementDecisions('list', $ids, $round->id);
            ReadLog::classAssignments('list', $ids, $round->id);
        }

        return Inertia::render('verwaltung/runden/klasseneinteilung', [
            'round' => $this->roundProps($round),
            'students' => $rows,
            'counts' => $counts,
            // offene Verfahren von Kindern ohne massgebende Zuteilung: nur als Zahl (F4)
            'waiting_proceedings' => $waiting,
            // Eintritt an eine andere Schule (#324): nur Namen, nie das Resultat (Auflage 1233)
            'not_placed' => ClassAssignmentOverview::notPlaced($round),
            'houses' => $this->houseOptions($houses, $round),
            'divisions' => SchoolModel::fromRound($round)->divisionValues(),
            'show_wishes' => true,
            'filters' => $this->filters($request),
        ]);
    }

    /**
     * Filter der Einteilungsseite aus der Adresse (Neuladen, Zurück, Speichern mit back()). Nur Werte zur Auswahl,
     * keine Personendaten; die Seite filtert selbst.
     *
     * @return array{division: string, house: string, class: string, state: string, school: string, open_wishes: bool, missed_wishes: bool, proceedings: bool}
     */
    private function filters(Request $request): array
    {
        $text = function (string $key) use ($request): string {
            $value = $request->query($key);

            return is_string($value) ? mb_substr($value, 0, 120) : '';
        };

        return [
            'division' => $text('division'),
            'house' => $text('house'),
            'class' => $text('class'),
            'state' => $text('state'),
            'school' => $text('school'),
            'open_wishes' => $request->query('open_wishes') === '1',
            'missed_wishes' => $request->query('missed_wishes') === '1',
            'proceedings' => $request->query('proceedings') === '1',
        ];
    }

    public function assign(Request $request, TransitionRound $round): RedirectResponse
    {
        $data = $request->validate([
            'versions' => ['required', 'array', 'min:1', 'max:500'],
            'versions.*' => ['nullable', 'integer', 'min:0'],
            'house_id' => ['required', 'uuid'],
            'class_id' => ['nullable', 'uuid'],
        ], [
            'versions.required' => 'Bitte mindestens ein Kind wählen.',
            'house_id.required' => 'Bitte ein Schulhaus oder eine Klasse wählen.',
        ]);
        $result = $this->service->assign($round, $this->versions($data['versions']), (string) $data['house_id'], $data['class_id'] ?? null, $this->user($request));
        $unchanged = $result['assigned'] - $result['changed'];
        if ($result['changed'] === 0) {
            $message = 'Keine Änderung: Die Einteilung war bereits so gespeichert.';
        } else {
            $message = $result['changed'] === 1 ? '1 Kind zugeteilt.' : $result['changed'].' Kinder zugeteilt.';
            if ($unchanged > 0) {
                $message .= ' Bei '.($unchanged === 1 ? '1 Kind' : $unchanged.' Kindern').' war die Einteilung schon so gespeichert.';
            }
        }
        if ($result['division_mismatch'] > 0) {
            $message .= ' Achtung: Bei '.($result['division_mismatch'] === 1 ? '1 Kind' : $result['division_mismatch'].' Kindern')
                .' passt die Abteilung nicht zur Abteilung der Klasse (gespeichert).';
        }

        return back()->with('status', $message);
    }

    public function remove(Request $request, TransitionRound $round): RedirectResponse
    {
        $data = $request->validate([
            'versions' => ['required', 'array', 'min:1', 'max:500'],
            'versions.*' => ['nullable', 'integer', 'min:0'],
        ], ['versions.required' => 'Bitte mindestens ein Kind wählen.']);
        $removed = $this->service->remove($round, $this->versions($data['versions']), $this->user($request));

        return back()->with('status', $removed === 1 ? 'Einteilung von 1 Kind entfernt.' : 'Einteilung von '.$removed.' Kindern entfernt.');
    }

    public function complete(Request $request, TransitionRound $round): RedirectResponse
    {
        $data = $request->validate(['lock_version' => ['required', 'integer', 'min:0']]);
        $this->service->complete($round, (int) $data['lock_version'], $this->user($request));

        return back()->with('status', 'Einteilung abgeschlossen. Spätere Umteilungen bleiben möglich und werden markiert.');
    }

    /** Übersicht je Schulhaus und Klasse (K4); Abteilungen und Restgrössen nur mit read_sensitive. */
    public function overview(Request $request, TransitionRound $round): Response
    {
        $user = $this->user($request);
        $sensitive = AccountRights::granted($user, 'placement_decisions.read_sensitive');
        if ($sensitive) {
            // Kinder nur einmal laden und entschlüsseln (Übersicht und Zahlen)
            $students = ClassAssignmentOverview::students($round);
            $overview = ClassAssignmentOverview::byClass($round, $students);
            $counts = ClassAssignmentOverview::counts($round, $students);
            $assigned = $students->filter(fn (TransitionStudent $s): bool => $s->classAssignment !== null)->pluck('id')->values()->all();
            if ($assigned !== []) {
                ReadLog::placementDecisions('list', $assigned, $round->id);
            }
            $totals = [
                'entering' => $counts['entering'],
                'with_class' => $counts['with_class_total'],
                'house_only' => $counts['house_only'],
                'unassigned' => $counts['unassigned'],
                'placement_open' => $counts['placement_open'],
            ];
        } else {
            // ohne Gesamtzahl «eintretend»: sonst liesse sich «Zuteilung offen» errechnen (Auflage 527)
            $overview = ClassAssignmentOverview::byClass($round);
            $totals = ClassAssignmentOverview::basicCounts($round) + ['entering' => null, 'unassigned' => null, 'placement_open' => null];
        }

        return Inertia::render('verwaltung/runden/klasseneinteilung-uebersicht', [
            'round' => $this->roundProps($round),
            'houses' => $overview['houses'],
            'divisions' => $overview['divisions'],
            'totals' => $totals,
            // Klassenlisten mit Namen nur mit beiden Rechten (Auflage 525)
            'can_list' => $sensitive && AccountRights::granted($user, 'class_assignments.write'),
        ]);
    }

    /** Klassenliste mit Druckansicht (K4.4, K4.6): Name, Vorname, Primarschule, Abteilung. */
    public function classList(SecondaryClass $class): Response
    {
        $round = $class->round;
        $students = TransitionStudent::query()->entering()->where('transition_round_id', $class->transition_round_id)
            ->whereIn('id', SecondaryClassAssignment::query()->where('transition_round_id', $class->transition_round_id)
                ->where('secondary_class_id', $class->id)->select('transition_student_id'))
            ->with(['placementDecisions', 'form', 'transitionClass.school', 'municipality'])
            ->orderBy('family_name')->orderBy('given_name')->orderBy('id')->get();
        $ids = $students->pluck('id')->values()->all();
        if ($ids !== []) {
            ReadLog::placementDecisions('class_list', $ids, $round->id);
            ReadLog::classAssignments('class_list', $ids, $round->id);
        }

        return Inertia::render('verwaltung/sek-klassen/liste', [
            'round' => ['id' => $round->id, 'name' => $round->name],
            'class' => [
                'id' => $class->id,
                'name' => $class->name,
                'division' => $class->division,
                'house' => $class->house->name,
            ],
            'students' => $students->map(fn (TransitionStudent $s): array => [
                'id' => $s->id,
                'family_name' => $s->family_name,
                'given_name' => $s->given_name,
                'primary_school' => self::primarySchool($s),
                'division' => EffectivePlacement::of($s)?->division->value,
            ])->values()->all(),
        ]);
    }

    /** @return array<string, mixed> */
    private function roundProps(TransitionRound $round): array
    {
        $by = $round->placement_completed_by_id !== null ? User::query()->find($round->placement_completed_by_id) : null;

        return [
            'id' => $round->id,
            'name' => $round->name,
            'lock_version' => $round->lock_version,
            'completed_at' => $round->placement_completed_at?->toIso8601String(),
            'completed_by' => $round->placement_completed_at !== null ? ($by->name ?? 'gelöschte Person') : null,
        ];
    }

    /**
     * Auswahl der Schulhäuser und Klassen mit Plätzen je Klasse (Schlusstest); die Belegung zählt die Seite selbst.
     *
     * @param  iterable<SecondarySchoolHouse>  $houses
     * @return list<array<string, mixed>>
     */
    private function houseOptions(iterable $houses, TransitionRound $round): array
    {
        $options = [];
        foreach ($houses as $house) {
            $options[] = [
                'id' => $house->id,
                'name' => $house->name,
                'archived' => $house->archived_at !== null,
                'classes' => array_values($house->classes->map(fn (SecondaryClass $c): array => [
                    'id' => $c->id, 'name' => $c->name, 'division' => $c->division, 'seats' => $c->seats($round->planned_class_sizes),
                ])->all()),
            ];
        }

        return $options;
    }

    /** Primarschule (Schulhaus der Primarklasse), ohne Klasse die Gemeinde. */
    private static function primarySchool(TransitionStudent $student): string
    {
        $school = $student->schoolName();

        return $school !== '' ? $school : $student->municipality->name;
    }

    /**
     * @param  array<array-key, mixed>  $versions
     * @return array<string, int|null>
     */
    private function versions(array $versions): array
    {
        $clean = [];
        foreach ($versions as $id => $version) {
            if (! Str::isUuid((string) $id)) {
                throw ValidationException::withMessages(['versions' => 'Ungültige Auswahl. Bitte die Seite neu laden.']);
            }
            $clean[(string) $id] = $version === null ? null : (int) $version;
        }

        return $clean;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(401);
        }

        return $user;
    }
}
