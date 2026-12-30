<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\AccountRights;
use App\Access\HouseScope;
use App\Access\HouseSight;
use App\Http\Controllers\Controller;
use App\Http\Middleware\OwnSchoolHouse;
use App\Models\ClassAssignmentVariant;
use App\Models\PlacementWish;
use App\Models\SecondaryClass;
use App\Models\SecondaryClassAssignment;
use App\Models\SecondarySchoolHouse;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Support\Organization;
use App\Transition\ClassAssignment\ClassAnnouncement;
use App\Transition\ClassAssignment\ClassAssignmentOverview;
use App\Transition\ClassAssignment\ClassAssignmentService;
use App\Transition\ClassAssignment\ClassAssignmentVariants;
use App\Transition\ClassAssignment\ClassLetters;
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
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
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
 * - Visuelle Einteilung und Varianten (#756, #757, U98) mit denselben Rechten; Varianten sind Entwürfe ohne Wirkung.
 * - Eine Schulleitung sieht nur Kinder, Klassen und Klassenlisten ihres Schulhauses, von den anderen nur die Gesamtzahl (#439).
 *   Varianten hat sie nur für ihr Schulhaus (#801); jene der ganzen Schule antworten wie unbekannte (OwnSchoolHouse).
 * - Verfahren der Schulpflege als eigenes Kennzeichen, getrennt von den Wünschen (ProceedingMark, #705).
 */
class ClassAssignmentController extends Controller
{
    public function __construct(private readonly ClassAssignmentService $service, private readonly ClassAssignmentVariants $variants) {}

    public function index(Request $request, TransitionRound $round): Response
    {
        return Inertia::render('verwaltung/runden/klasseneinteilung', $this->board($request, $round) + [
            'filters' => $this->filters($request),
        ]);
    }

    /** Visuelle Einteilung (#756): gültige Einteilung oder mit ?variante= ein Entwurf (#757). */
    public function planner(Request $request, TransitionRound $round): Response
    {
        $id = $request->query('variante');
        $variant = null;
        if (is_string($id) && $id !== '') {
            abort_unless(Str::isUuid($id), 404);
            /** @var ClassAssignmentVariant $variant */
            $variant = ClassAssignmentVariant::query()->where('transition_round_id', $round->id)->findOrFail($id);
            $route = $request->route();
            if ($route instanceof Route && ! ClassAssignmentService::reaches($this->user($request), $variant)) {
                OwnSchoolHouse::deny($route, $variant, 'variant_id');
            }
        }

        return Inertia::render('verwaltung/runden/klasseneinteilung-planer', self::withoutPrimary($this->board($request, $round, $variant)) + [
            'variant' => $variant === null ? null : self::variantProps($variant),
            'variants' => array_values(ClassAssignmentVariant::query()->where('transition_round_id', $round->id)->with('house')->orderBy('label')->get()
                ->filter(fn (ClassAssignmentVariant $v): bool => ClassAssignmentService::reaches($this->user($request), $v))
                // zuerst die ganze Schule, dann je Schulhaus
                ->sortBy(fn (ClassAssignmentVariant $v): string => ($v->house !== null ? '1'.str_pad((string) $v->house->sort_order, 6, '0', STR_PAD_LEFT).$v->house->name : '0').'|'.$v->label)
                ->map(self::variantProps(...))->all()),
        ]);
    }

    /** Varianten vergleichen (#757): gültige Einteilung und alle Entwürfe nebeneinander; gezählt wird auf der Seite. */
    public function variants(Request $request, TransitionRound $round): Response
    {
        ['house' => $houseId, 'scopes' => $scopes] = $this->variantScope($request, $round);
        $board = self::withoutPrimary($this->board($request, $round, null, $houseId));
        unset($board['not_placed']);
        /** @var list<string> $shown */
        $shown = array_column($board['students'], 'id');
        $within = $houseId === null ? [] : ClassAssignmentVariants::learners($round, $houseId)->modelKeys();
        $variants = [];
        foreach (ClassAssignmentVariant::query()->where('transition_round_id', $round->id)->where('secondary_school_house_id', $houseId)->with('house')->orderBy('label')->get() as $variant) {
            $places = ClassAssignmentVariants::places($variant);
            $dropped = array_values(array_diff(array_keys($places), $shown));
            if ($houseId !== null) {
                // Wer das Schulhaus wechselte, erscheint nur in der Zahl «left» (Auflage 2469)
                $dropped = array_values(array_intersect($dropped, $within));
                foreach ($board['students'] as $row) {
                    if (! isset($places[$row['id']]) && $row['in_house']) {
                        $places[$row['id']] = ['house_id' => $houseId, 'class_id' => null];
                    }
                }
            }
            $variants[] = self::variantProps($variant) + [
                'places' => (object) array_intersect_key($places, array_flip($shown)),
                'dropped' => self::dropped($round, $dropped),
            ];
        }

        return Inertia::render('verwaltung/runden/klasseneinteilung-varianten', $board + ['variants' => $variants, 'scope' => $houseId, 'scopes' => $scopes]);
    }

    /**
     * Welche Varianten zeigt der Vergleich (#801)? Ohne Beschränkung die der ganzen Schule, mit ?schulhaus= die eines Schulhauses; eine
     * Schulleitung nur die ihrer Schulhäuser. `scopes` sind die Möglichkeiten zur Wahl.
     *
     * @return array{house: string|null, scopes: list<array{id: string|null, name: string}>}
     */
    private function variantScope(Request $request, TransitionRound $round): array
    {
        $sight = ClassAssignmentService::sight($this->user($request));
        $houses = SecondarySchoolHouse::query()->ordered()
            ->when($sight->limited(), fn ($q) => $q->whereKey($sight->houses), fn ($q) => $q->whereIn('id', ClassAssignmentVariant::query()->where('transition_round_id', $round->id)->whereNotNull('secondary_school_house_id')->select('secondary_school_house_id')))
            ->get();
        abort_if($sight->limited() && $houses->isEmpty(), 403, 'Ihrem Konto ist kein Schulhaus zugeordnet.');
        $scopes = [
            ...($sight->limited() ? [] : [['id' => null, 'name' => 'Ganze Schule']]),
            ...array_values($houses->map(fn (SecondarySchoolHouse $h): array => ['id' => $h->id, 'name' => $h->name])->all()),
        ];
        $wanted = $request->query('schulhaus');
        if (! is_string($wanted) || $wanted === '') {
            return ['house' => $scopes[0]['id'], 'scopes' => $scopes];
        }
        if (! $houses->contains('id', $wanted)) {
            abort_if($sight->limited(), 404);
            // letzte Variante dieses Schulhauses gelöscht oder übernommen und abgeschlossen: zurück zur ganzen Schule
            $wanted = null;
        }

        return ['house' => $wanted, 'scopes' => $scopes];
    }

    /**
     * Im Entwurf eingeteilt, inzwischen ohne massgebende Zuteilung: Die Übernahme lässt sie weg und nennt sie vorher (Auflage 2058).
     *
     * @param  list<string>  $ids
     * @return list<array{id: string, family_name: string, given_name: string}>
     */
    private static function dropped(TransitionRound $round, array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        ReadLog::classAssignments('list', $ids, $round->id);

        return array_values(TransitionStudent::query()->where('transition_round_id', $round->id)->whereIn('id', $ids)->orderBy('id')->get()
            ->map(fn (TransitionStudent $s): array => ['id' => $s->id, 'family_name' => $s->family_name, 'given_name' => $s->given_name])->all());
    }

    /**
     * Planer und Vergleich zeigen Primarschule und Klasse nicht (Auflage 2060).
     *
     * @param  array<string, mixed>  $board
     * @return array<string, mixed>
     */
    private static function withoutPrimary(array $board): array
    {
        /** @var list<array<string, mixed>> $students */
        $students = $board['students'];
        $board['students'] = array_map(fn (array $s): array => array_diff_key($s, ['primary_school' => true, 'primary_class' => true]), $students);

        return $board;
    }

    /** @return array{id: string, label: string, origin: string, created_at: string|null, lock_version: int, house: array{id: string, name: string}|null, left: int} */
    private static function variantProps(ClassAssignmentVariant $variant): array
    {
        return [
            'id' => $variant->id,
            'label' => $variant->label,
            'origin' => $variant->origin,
            'created_at' => $variant->created_at?->toIso8601String(),
            'lock_version' => $variant->lock_version,
            'house' => $variant->house !== null ? ['id' => $variant->house->id, 'name' => $variant->house->name] : null,
            'left' => ClassAssignmentVariants::left($variant),
        ];
    }

    /**
     * Lernende mit Einteilung, Wünschen und Verfahren, gemeinsam für Liste, visuelle Einteilung und Vergleich; jede Auslieferung im
     * Leseprotokoll (Auflagen 529, 2055). Mit $variant stehen Schulhaus und Klasse aus dem Entwurf in den Zeilen. Mit $houseId (Variante
     * eines Schulhauses, #801) für alle Rollen nur dessen Kinder und Klassen, ohne Angaben zu anderen Schulhäusern (Auflage 2465).
     *
     * @return array<string, mixed>
     */
    private function board(Request $request, TransitionRound $round, ?ClassAssignmentVariant $variant = null, ?string $houseId = null): array
    {
        $houseId ??= $variant?->secondary_school_house_id;
        $user = $this->user($request);
        $sensitive = AccountRights::granted($user, 'placement_decisions.read_sensitive');
        $own = ClassAssignmentService::sight($user);
        $sight = $houseId !== null ? ClassAssignmentVariants::sight($houseId, true) : $own;
        $with = [
            'transitionClass.school', 'municipality',
            'placementWishes' => fn ($q) => $q->visibleTo($sensitive)->with(['house', 'target.transitionClass', 'student']),
        ];
        $students = $houseId !== null ? ClassAssignmentVariants::learners($round, $houseId, $with) : ClassAssignmentOverview::students($round, $sight, $with);
        $counts = ClassAssignmentOverview::counts($students);
        $houses = ClassAssignmentOverview::houses($round);
        if ($houseId !== null) {
            $houses = $houses->where('id', $houseId)->values();
        }
        $classNames = [];
        foreach ($houses as $house) {
            foreach ($house->classes as $class) {
                $classNames[$class->id] = $class;
            }
        }

        // Vorschlag aus der Schulhausregel bzw. der einzige Standort (#223, #709): nur für Kinder ohne Einteilung, nie gespeichert
        $suggest = SecondaryHouseRules::suggester($round);
        $openHouses = $houses->whereNull('archived_at')->pluck('id')->all();

        $teachers = ClassTeachers::of($round, $sight);
        $proceedings = ProceedingMark::for($round);
        $wishes = $students->flatMap(fn (TransitionStudent $s) => $s->placementWishes);
        $relations = WishRelations::of($wishes);
        // gewünschtes Kind eines anderen Schulhauses: nur der Name (wie auf der Seite der Wünsche)
        $targets = $sight->only($wishes->map(fn (PlacementWish $w): ?TransitionStudent => $w->target)->filter());

        $drafts = $variant !== null ? ClassAssignmentVariants::places($variant) : [];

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
            // ohne massgebende Zuteilung bleibt die gültige Einteilung auch bei einer Übernahme
            $place = $variant !== null && $placement !== null
                ? $drafts[$student->id] ?? ClassAssignmentVariants::withoutPlace($assignment, $houseId)
                : ['house_id' => $assignment?->secondary_school_house_id, 'class_id' => $assignment?->secondary_class_id];
            $class = $place['class_id'] !== null ? ($classNames[$place['class_id']] ?? null) : null;
            // Regel für alle, damit die Seite Abweichungen zeigen kann (#756)
            $rule = $suggest($student->transitionClass?->sending_school_id);
            if ($houseId !== null && $rule !== $houseId) {
                $rule = null;
            }
            // ein als «Berücksichtigt» vermerkter Schulhauswunsch geht vor, wie im automatischen Vorschlag (#861)
            $granted = $student->placementWishes->first(fn (PlacementWish $w): bool => $w->kind === WishKind::SchoolHouse->value
                && $w->outcome === WishOutcome::Considered->value && in_array($w->secondary_school_house_id, $openHouses, true))?->secondary_school_house_id;
            $rows[] = [
                'id' => $student->id,
                'family_name' => $student->family_name,
                'given_name' => $student->given_name,
                'primary_school' => self::primarySchool($student),
                'primary_class' => $student->className(),
                'division' => $placement?->division->value,
                'house_id' => $place['house_id'],
                'class_id' => $place['class_id'],
                'rule_house_id' => $rule,
                'suggested_house_id' => $place['house_id'] === null && $placement !== null ? $granted ?? $rule : null,
                'lock_version' => $assignment?->lock_version,
                // Abteilung geändert seit Einteilung (K2.9)
                'division_changed' => $variant === null && $assignment !== null && $assignment->division_at_assignment !== null
                    && $assignment->division_at_assignment !== $placement?->division->value,
                'division_mismatch' => $class?->division !== null && $placement !== null && $class->division !== $placement->division->value,
                'changed_after_completion' => $variant === null && $assignment?->changed_after_completion_at !== null,
                'eligible' => $placement !== null,
                // Variante eines Schulhauses: bleibt im Schulhaus, höchstens ohne Klasse (Auflage 2466)
                'in_house' => $houseId !== null && $assignment !== null,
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
                        $w->target !== null && ! isset($targets[$w->target->id]) => $houseId !== null ? 'Kind eines anderen Schulhauses' : trim($w->target->given_name.' '.$w->target->family_name),
                        default => PlacementWishes::detail($w),
                    },
                    'secondary_school_house_id' => $w->secondary_school_house_id,
                    'target_student_id' => isset($targets[$w->target_student_id]) ? $w->target_student_id : null,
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

        return [
            'round' => $this->roundProps($round),
            'students' => $rows,
            'counts' => $counts,
            // offene Verfahren von Kindern ohne massgebende Zuteilung: nur als Zahl (F4)
            'waiting_proceedings' => $waiting,
            // Der Abschluss löscht alle Varianten: Die Rückfrage nennt die Anzahl (Auflage 2057)
            'variant_count' => $own->limited() ? 0 : ClassAssignmentVariant::query()->where('transition_round_id', $round->id)->count(),
            'can_variants' => $own->houses !== [],
            // Einteilung entfernen: nur die Verwaltung (Auflage 1559)
            'can_remove' => $houseId !== null || ! $own->limited(),
            'can_complete' => AccountRights::has($user, HouseScope::MANAGE),
            // Briefe an die Eltern (#739): nur anbieten, wenn es sie gibt
            'can_letters' => ClassLetters::refusal($round) === null && AccountRights::granted($user, 'transition_students.read_personal'),
            // Mitteilung im Elternzugang (#739)
            'can_announce' => ClassAnnouncement::enabled() && ClassAnnouncement::refusal($round) === null && AccountRights::granted($user, 'parent_access.write', 'transition_students.read_personal'),
            // Eintritt an eine andere Schule (#324): nur Namen, nie das Resultat (Auflage 1233)
            'not_placed' => ClassAssignmentOverview::notPlaced($round, $sight),
            'houses' => $this->houseOptions($houses, $round, $sight),
            'divisions' => SchoolModel::fromRound($round)->divisionValues(),
            'show_wishes' => true,
        ];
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
            'versions.required' => 'Bitte mindestens eine Person wählen.',
            'house_id.required' => 'Bitte ein Schulhaus oder eine Klasse wählen.',
        ]);
        $result = $this->service->assign($round, $this->versions($data['versions']), (string) $data['house_id'], $data['class_id'] ?? null, $this->user($request));
        $unchanged = $result['assigned'] - $result['changed'];
        if ($result['changed'] === 0) {
            $message = 'Keine Änderung: Die Einteilung war bereits so gespeichert.';
        } else {
            $message = self::learners($result['changed']).' eingeteilt.';
            if ($unchanged > 0) {
                $message .= ' Bei '.$unchanged.' Lernenden war die Einteilung schon so gespeichert.';
            }
        }

        return back()->with('status', $message.self::mismatchText($result['division_mismatch']));
    }

    private static function learners(int $count): string
    {
        return $count === 1 ? '1 Lernende:r' : $count.' Lernende';
    }

    private static function mismatchText(int $count): string
    {
        return $count === 0 ? '' : ' Achtung: Bei '.$count.' Lernenden passt die Abteilung nicht zur Abteilung der Klasse (gespeichert).';
    }

    /** Verschiebungen der visuellen Einteilung zusammen speichern (#756): alles oder nichts. */
    public function move(Request $request, TransitionRound $round): RedirectResponse
    {
        $moves = $this->moves($request);
        $result = $this->service->move($round, $moves, array_map(fn (array $m): ?int => $m['version'], $moves), $this->user($request));

        return back()->with('status', self::resultText($result));
    }

    public function storeVariant(Request $request, TransitionRound $round): RedirectResponse
    {
        $data = $request->validate(['origin' => ['required', Rule::in(ClassAssignmentVariant::ORIGINS)], 'house_id' => ['nullable', 'uuid']]);
        $user = $this->user($request);
        $sight = ClassAssignmentService::sight($user);
        $houseId = null;
        if ($sight->limited()) {
            // immer für ein eigenes Schulhaus (#801); bei mehreren wählt die Person
            $houseId = $data['house_id'] ?? (count($sight->houses ?? []) === 1 ? $sight->houses[0] : null);
            abort_unless($houseId !== null && $sight->includesHouse($houseId), 403, 'Varianten sind nur für das eigene Schulhaus möglich.');
        } else {
            abort_if(isset($data['house_id']), 403, 'Varianten eines Schulhauses legt dessen Schulleitung an.');
        }
        $variant = $this->variants->create($round, (string) $data['origin'], $user, $houseId);

        return redirect('/verwaltung/einschulungen/'.$round->id.'/klasseneinteilung/planer?variante='.$variant->id)
            ->with('status', 'Variante '.$variant->label.' angelegt. Sie ist ein Entwurf: Es gilt weiterhin die aktuelle Einteilung.');
    }

    public function moveVariant(Request $request, ClassAssignmentVariant $variant): RedirectResponse
    {
        $data = $request->validate(['lock_version' => ['required', 'integer', 'min:0']]);
        $count = $this->variants->move($variant, (int) $data['lock_version'], $this->moves($request), $this->user($request));

        return back()->with('status', self::learners($count).' in Variante '.$variant->label.' verschoben. Die aktuelle Einteilung bleibt unverändert.');
    }

    /** Variante verbindlich übernehmen (#757): Danach gilt genau ihr Stand. */
    public function adoptVariant(Request $request, ClassAssignmentVariant $variant): RedirectResponse
    {
        $data = $request->validate([
            'lock_version' => ['required', 'integer', 'min:0'],
            'versions' => ['present', 'array', 'max:2000'],
            'versions.*' => ['nullable', 'integer', 'min:0'],
            'eligible' => ['present', 'array', 'max:2000'],
            'eligible.*' => ['uuid'],
            'confirmed' => ['accepted'],
        ], ['confirmed.accepted' => 'Bitte bestätigen, dass Sie die Änderungen geprüft haben.']);
        $result = $this->variants->adopt($variant, (int) $data['lock_version'], $this->versions($data['versions']), array_values($data['eligible']), $this->user($request));

        return redirect('/verwaltung/einschulungen/'.$variant->transition_round_id.'/klasseneinteilung')
            ->with('status', 'Variante '.$variant->label.' übernommen. '.self::resultText($result));
    }

    public function destroyVariant(Request $request, ClassAssignmentVariant $variant): RedirectResponse
    {
        $this->variants->delete($variant);

        return redirect('/verwaltung/einschulungen/'.$variant->transition_round_id.'/klasseneinteilung/varianten'.($variant->secondary_school_house_id !== null ? '?schulhaus='.$variant->secondary_school_house_id : ''))
            ->with('status', 'Variante '.$variant->label.' gelöscht.');
    }

    /** @param  array{assigned: int, changed: int, removed: int, division_mismatch: int}  $result */
    private static function resultText(array $result): string
    {
        if ($result['changed'] + $result['removed'] === 0) {
            return 'Keine Änderung: Die Einteilung war bereits so gespeichert.';
        }

        return self::learners($result['changed']).' eingeteilt'.($result['removed'] > 0 ? ', bei '.$result['removed'].' Lernenden die Einteilung entfernt' : '').'.'
            .self::mismatchText($result['division_mismatch']);
    }

    /** @return array<string, array{version: int|null, house_id: string|null, class_id: string|null}> Kind-ID → Ziel */
    private function moves(Request $request): array
    {
        $data = $request->validate([
            'moves' => ['required', 'array', 'min:1', 'max:1000'],
            'moves.*.version' => ['nullable', 'integer', 'min:0'],
            'moves.*.house_id' => ['nullable', 'uuid', 'required_with:moves.*.class_id'],
            'moves.*.class_id' => ['nullable', 'uuid'],
        ], ['moves.required' => 'Es gibt keine Verschiebung zum Speichern.']);
        $moves = [];
        foreach ($data['moves'] as $id => $move) {
            if (! Str::isUuid((string) $id)) {
                throw ValidationException::withMessages(['versions' => 'Ungültige Auswahl. Bitte die Seite neu laden.']);
            }
            $moves[(string) $id] = [
                'version' => isset($move['version']) ? (int) $move['version'] : null,
                'house_id' => $move['house_id'] ?? null,
                'class_id' => $move['class_id'] ?? null,
            ];
        }

        return $moves;
    }

    public function remove(Request $request, TransitionRound $round): RedirectResponse
    {
        $data = $request->validate([
            'versions' => ['required', 'array', 'min:1', 'max:500'],
            'versions.*' => ['nullable', 'integer', 'min:0'],
        ], ['versions.required' => 'Bitte mindestens eine Person wählen.']);
        $removed = $this->service->remove($round, $this->versions($data['versions']), $this->user($request));

        return back()->with('status', 'Einteilung von '.$removed.' Lernenden entfernt.');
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
        $sight = HouseScope::sight($user, 'transition_rounds.read', ...($sensitive ? ['placement_decisions.read_sensitive'] : []));
        if ($sensitive) {
            // Kinder nur einmal laden und entschlüsseln (Übersicht und Zahlen)
            $students = ClassAssignmentOverview::students($round, $sight);
            $overview = ClassAssignmentOverview::byClass($round, $sight, $students);
            $counts = ClassAssignmentOverview::counts($students);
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
            $overview = ClassAssignmentOverview::byClass($round, $sight);
            $totals = ClassAssignmentOverview::basicCounts($round, $sight) + ['entering' => null, 'unassigned' => null, 'placement_open' => null];
        }

        // Klassenlisten mit Namen nur mit beiden Rechten (Auflage 525), eine Schulleitung nur im eigenen Schulhaus (#439)
        $canList = $sensitive && AccountRights::granted($user, 'class_assignments.write');
        $lists = ClassAssignmentService::sight($user);

        return Inertia::render('verwaltung/runden/klasseneinteilung-uebersicht', [
            'round' => $this->roundProps($round),
            'houses' => array_map(fn (array $house): array => $house + ['can_list' => $canList && $lists->includesHouse((string) $house['id'])], $overview['houses']),
            'divisions' => $overview['divisions'],
            'totals' => $totals,
            'can_list' => $canList,
        ]);
    }

    /**
     * Klassenliste mit Druckansicht (K4.4, K4.6): Name, Vorname, Primarschule, Abteilung. Dazu die übrigen Klassen der Einschulung
     * für den Klassenwechsler (#1000), nur mit Bezeichnung und Schulhaus und nur jene, deren Liste das Konto öffnen darf (Auflage 2550).
     */
    public function classList(Request $request, SecondaryClass $class): Response
    {
        $sight = ClassAssignmentService::sight($this->user($request));
        if (! $sight->includesHouse($class->secondary_school_house_id)) {
            SecurityLog::record('access.foreign_house', Organization::id(), ['route' => $request->route()?->getName(), 'class_id' => $class->id]);
            // dieselbe Antwort wie bei einer unbekannten Klasse (#439 R8)
            throw (new ModelNotFoundException)->setModel(SecondaryClass::class, [$class->id]);
        }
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
            'classes' => self::listedClasses($round, $sight),
            'students' => $students->map(fn (TransitionStudent $s): array => [
                'id' => $s->id,
                'family_name' => $s->family_name,
                'given_name' => $s->given_name,
                'primary_school' => self::primarySchool($s),
                'division' => EffectivePlacement::of($s)?->division->value,
            ])->values()->all(),
        ]);
    }

    /**
     * Klassen, deren Liste das Konto öffnen darf, in der Reihenfolge von «Stand der Einteilung» (#1000).
     *
     * @return list<array{id: string, name: string, house: string}>
     */
    private static function listedClasses(TransitionRound $round, HouseSight $sight): array
    {
        $houses = SecondarySchoolHouse::query()->ordered()
            ->when($sight->houses !== null, fn ($q) => $q->whereKey($sight->houses ?? []))
            ->with(['classes' => fn ($q) => $q->where('transition_round_id', $round->id)->ordered()])->get();
        $classes = [];
        foreach ($houses as $house) {
            foreach ($house->classes as $class) {
                $classes[] = ['id' => $class->id, 'name' => $class->name, 'house' => $house->name];
            }
        }

        return $classes;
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
     * Auswahl der Schulhäuser und Klassen mit Plätzen je Klasse (Schlusstest); die Belegung zählt die Seite selbst. Fremde Schulhäuser
     * nur als Ziel ohne Klassen und mit der Gesamtzahl (#439).
     *
     * @param  iterable<SecondarySchoolHouse>  $houses
     * @return list<array<string, mixed>>
     */
    private function houseOptions(iterable $houses, TransitionRound $round, HouseSight $sight): array
    {
        $totals = $sight->limited() ? ClassAssignmentOverview::totals($round) : [];
        $options = [];
        foreach ($houses as $house) {
            if (! $sight->includesHouse($house->id)) {
                if ($house->archived_at === null) {
                    $options[] = ['id' => $house->id, 'name' => $house->name, 'archived' => false, 'elsewhere' => $totals[$house->id] ?? 0, 'classes' => []];
                }

                continue;
            }
            $options[] = [
                'id' => $house->id,
                'name' => $house->name,
                'archived' => $house->archived_at !== null,
                'elsewhere' => null,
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
