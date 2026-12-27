<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\AccountRights;
use App\Http\Controllers\Controller;
use App\Models\PlacementDecision;
use App\Models\PlacementWish;
use App\Models\SecondaryClass;
use App\Models\SecondaryClassAssignment;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Support\Features;
use App\Transition\ClassAssignment\ClassTeachers;
use App\Transition\Process\BoardHearings;
use App\Transition\Process\EffectivePlacement;
use App\Transition\Process\PlacementWishes;
use App\Transition\Process\StudentStage;
use App\Transition\Process\WishKind;
use App\Transition\Process\WishOutcome;
use App\Transition\Process\WishRelations;
use App\Transition\ReadLog;
use EduKSX\Core\Eloquent\StaleModel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Rekurse und Ein-/Umteilungswünsche auswerten (#115, Schritt 10), Grundlage der Klasseneinteilung (#31).
 *
 * - Seite und Wünsche erfassen, ändern, löschen: placement_wishes.write (admin, school_head, secretariat).
 * - Abschnitt Schulpflege/Rekurs, Ergebnis setzen und Grund lesen/schreiben nur mit placement_decisions.read_sensitive,
 *   auch nicht über Partial Reload oder die Kinderseite (Auflagen 196, 266); Abschnitt mit Leseprotokoll.
 * - Wünsche mit Auswahl (#204, Z9, U46): Schulhaus, mit / nicht mit Kind derselben Einschulung, bei Lehrperson; «nicht
 *   mit Kind» nur mit placement_decisions.read_sensitive – ohne das Recht weder gezeigt noch erfassbar, Zugriff 404
 *   (Auflage 642). Bisherige Freitext-Wünsche: Freitext nur mit read_sensitive lesbar, ohne das Recht nur Art und
 *   Ergebnis (Auflage 642); Ändern (überführt in die Auswahl, Freitext geleert) nur mit read_sensitive, ohne nur löschen.
 * - Freitext, Lehrperson und Grund verschlüsselt (Auflage 265). Sicherheitsprotokoll placement_wish.* nur mit IDs.
 * - Auch nach Abschluss der Einschulung möglich (Wünsche und Rekurse kommen bis zur Klasseneinteilung), nicht für Kinder
 *   «nicht eintretend».
 */
class PlacementWishController extends Controller
{
    public const STALE = 'Der Wunsch wurde inzwischen geändert. Bitte die Seite neu laden und erneut erfassen.';

    /** Hinweis am Formular (Auflagen 265, 640) */
    public const CONTENT_HINT = PlacementWishes::HINT;

    public function index(Request $request, TransitionRound $round): Response
    {
        $sensitive = AccountRights::granted($this->user($request), 'placement_decisions.read_sensitive');
        $hearings = $sensitive && AccountRights::granted($this->user($request), 'placement_decisions.board_write');
        $students = TransitionStudent::query()->where('transition_round_id', $round->id)->entering()
            ->with(['transitionClass', 'placementWishes' => fn ($q) => $q->visibleTo($sensitive)->with(['house', 'target.transitionClass'])])
            ->orderBy('family_name')->orderBy('given_name')->get();

        $wishes = [];
        foreach ($students as $student) {
            foreach ($student->placementWishes as $wish) {
                $wishes[] = ['student_id' => $student->id, 'student' => $student->family_name.', '.$student->given_name, 'class' => $student->className()]
                    + self::wishProps($wish, $sensitive);
            }
        }

        return Inertia::render('verwaltung/runden/rekurse-wuensche', [
            'round' => ['id' => $round->id, 'name' => $round->name, 'status' => $round->status->value],
            // Abschnitt Schulpflege/Rekurs nur mit read_sensitive (Auflagen 196, 266), sonst null
            'board_cases' => $sensitive ? $this->boardCases($round, $hearings) : null,
            // Anhörungstermine (#203, U45) nur mit board_write und read_sensitive (Auflage 639)
            'hearings_enabled' => $hearings,
            'wishes' => $wishes,
            'open_count' => count(array_filter($wishes, fn (array $w): bool => $w['outcome'] === WishOutcome::Open->value)),
            'students' => $students->map(fn (TransitionStudent $s): array => [
                'id' => $s->id, 'name' => $s->family_name.', '.$s->given_name, 'class' => $s->className(),
            ])->values()->all(),
            // «nicht mit Kind» nur mit read_sensitive (Auflage 642)
            'kinds' => WishKind::options($sensitive),
            'houses' => PlacementWishes::houseOptions(),
            'outcomes' => WishOutcome::options(),
            'content_hint' => self::CONTENT_HINT,
        ]);
    }

    /**
     * Seite «Zuteilungswünsche» (#704): Wünsche der eintretenden Kinder mit Hinweisen auf gegenseitige und widersprüchliche
     * Wünsche; der Stand nach der Klasseneinteilung nur mit deren Rechten (assignment, sonst null).
     */
    public function wishes(Request $request, TransitionRound $round): Response
    {
        $user = $this->user($request);
        $sensitive = AccountRights::granted($user, 'placement_decisions.read_sensitive');
        $students = TransitionStudent::query()->where('transition_round_id', $round->id)->entering()
            ->with(['transitionClass', 'placementWishes' => fn ($q) => $q->visibleTo($sensitive)->with(['house', 'student', 'target.transitionClass'])])
            ->orderBy('family_name')->orderBy('given_name')->get();
        $relations = WishRelations::of($students->flatMap(fn (TransitionStudent $s) => $s->placementWishes));
        $placing = $sensitive && Features::classAssignment() && AccountRights::granted($user, 'class_assignments.write');
        // Namen der Klassenlehrpersonen nur mit den Rechten der Klasseneinteilung (Auflage 1926)
        $teachers = $placing ? ClassTeachers::of($round) : null;

        $wishes = [];
        foreach ($students as $student) {
            foreach ($student->placementWishes as $wish) {
                $wishes[] = [
                    'student_id' => $student->id,
                    'student' => $student->given_name.' '.$student->family_name,
                    'class' => $student->className(),
                    // das gewünschte Kind wie im Kopf der Karte, sonst die Anzeige aus wishProps
                    ...($wish->target !== null ? ['detail' => $wish->target->given_name.' '.$wish->target->family_name.' · '.$wish->target->className()] : []),
                    'relations' => $relations[$wish->id] ?? [],
                    'teacher_classes' => $wish->kind === WishKind::WithTeacher->value ? ($teachers?->classesFor($wish->teacher_name) ?? []) : [],
                    // Kinder mit Eintritt an eine andere Schule werden nicht eingeteilt und zählen nicht zum Erfüllungsgrad
                    'placeable' => ! $placing || ! $student->isNotPlaced(),
                ] + self::wishProps($wish, $sensitive);
            }
        }

        return Inertia::render('verwaltung/runden/zuteilungswuensche', [
            'round' => ['id' => $round->id, 'name' => $round->name],
            'rounds' => TransitionRound::query()->orderByDesc('school_year_start')->get()
                ->map(fn (TransitionRound $r): array => ['id' => $r->id, 'school_year' => $r->schoolYearLabel('lang')])->values()->all(),
            'wishes' => $wishes,
            'students' => PlacementWishes::studentOptions($students),
            'kinds' => WishKind::options($sensitive),
            'houses' => PlacementWishes::houseOptions(),
            'teachers' => $teachers?->names() ?? [],
            'outcomes' => WishOutcome::options(),
            'content_hint' => self::CONTENT_HINT,
            'assignment' => $placing && $wishes !== [] ? $this->assignment($round, $wishes) : null,
        ]);
    }

    /**
     * Schulhaus und Klasse der Kinder, die einen Wunsch haben oder darin genannt sind, mit Leseprotokoll (Auflage 529).
     *
     * @param  list<array<string, mixed>>  $wishes
     * @return array<string, array{house_id: string, class_id: string|null, label: string}> Kind-ID → Einteilung
     */
    private function assignment(TransitionRound $round, array $wishes): array
    {
        $ids = array_values(array_unique(array_filter([...array_column($wishes, 'student_id'), ...array_column($wishes, 'target_student_id')])));
        $classes = SecondaryClass::query()->where('transition_round_id', $round->id)->pluck('name', 'id');
        $houses = array_column(PlacementWishes::houseOptions(archived: true), 'label', 'value');
        $placed = [];
        foreach (SecondaryClassAssignment::query()->where('transition_round_id', $round->id)->whereIn('transition_student_id', $ids)->get() as $row) {
            $class = $row->secondary_class_id !== null ? ', Klasse '.$classes->get($row->secondary_class_id, '–') : '';
            $placed[$row->transition_student_id] = [
                'house_id' => $row->secondary_school_house_id,
                'class_id' => $row->secondary_class_id,
                'label' => ($houses[$row->secondary_school_house_id] ?? '–').$class,
            ];
        }
        if ($placed !== []) {
            ReadLog::classAssignments('list', array_keys($placed), $round->id);
        }

        return $placed;
    }

    /** Offene Wünsche der laufenden Einschulung für das Menü; ohne read_sensitive ohne «nicht mit Kind» (Auflage 643). */
    public static function openCount(TransitionRound $round, User $user): int
    {
        return PlacementWish::query()->visibleTo(AccountRights::has($user, 'placement_decisions.read_sensitive'))
            ->where('placement_wishes.transition_round_id', $round->id)->where('outcome', WishOutcome::Open->value)
            ->whereHas('student', fn ($q) => $q->entering())->count();
    }

    public function store(Request $request, TransitionStudent $student): RedirectResponse
    {
        $this->assertEntering($student);
        $sensitive = AccountRights::granted($this->user($request), 'placement_decisions.read_sensitive');
        $received = $request->validate($this->receivedRules());
        $values = PlacementWishes::validated($request->all(), $student, $sensitive);
        $wish = new PlacementWish;
        $wish->forceFill($values + [
            'transition_student_id' => $student->id,
            'received_on' => $received['received_on'] ?? null,
            'source' => PlacementWish::SOURCE_SCHOOL,
            'created_by_id' => $this->user($request)->id,
        ])->save();
        PlacementWishes::log('placement_wish.created', $wish, $student);

        return back()->with('status', 'Wunsch erfasst.');
    }

    public function update(Request $request, PlacementWish $wish): RedirectResponse
    {
        $sensitive = $this->assertVisible($request, $wish);
        // bisheriger Freitext: ohne read_sensitive weder lesbar noch unbemerkt zu verwerfen, nur löschen (Auflage 642)
        if ($wish->content !== null && ! $sensitive) {
            abort(403);
        }
        $student = $wish->student;
        $this->assertEntering($student);
        $data = $request->validate($this->receivedRules() + ['lock_version' => ['required', 'integer', 'min:0']]);
        // bisherige Freitext-Wünsche werden beim Ändern in die Auswahl überführt (Freitext geleert)
        $values = PlacementWishes::validated($request->all(), $student, $sensitive);
        $this->write($wish, (int) $data['lock_version'], $values + [
            'received_on' => $data['received_on'] ?? null,
        ], resetOutcomeOnNewContent: true);
        PlacementWishes::log('placement_wish.updated', $wish, $student);

        return back()->with('status', 'Wunsch geändert.');
    }

    /** Ergebnis und Grund: nur mit placement_decisions.read_sensitive (Route, Auflage 266). */
    public function outcome(Request $request, PlacementWish $wish): RedirectResponse
    {
        $this->assertVisible($request, $wish);
        $student = $wish->student;
        $this->assertEntering($student);
        $request->merge(['outcome_reason' => trim((string) $request->input('outcome_reason'))]);
        $data = $request->validate([
            'lock_version' => ['required', 'integer', 'min:0'],
            'outcome' => ['required', Rule::enum(WishOutcome::class)],
            'outcome_reason' => ['nullable', 'string', 'max:'.PlacementWish::MAX_LENGTH, 'prohibited_if:outcome,'.WishOutcome::Open->value],
        ], [
            'outcome.required' => 'Bitte ein Ergebnis wählen.',
            'outcome_reason.prohibited_if' => 'Ein Grund gehört nur zu einem Ergebnis «berücksichtigt» oder «nicht berücksichtigt».',
        ]);
        $reason = (string) ($data['outcome_reason'] ?? '');
        $this->write($wish, (int) $data['lock_version'], [
            'outcome' => $data['outcome'],
            'outcome_reason' => $reason !== '' ? $reason : null,
        ]);
        PlacementWishes::log('placement_wish.outcome_set', $wish, $student);

        return back()->with('status', 'Ergebnis gespeichert.');
    }

    public function destroy(Request $request, PlacementWish $wish): RedirectResponse
    {
        $this->assertVisible($request, $wish);
        $student = $wish->student;
        $this->assertEntering($student);
        $data = $request->validate(['lock_version' => ['required', 'integer', 'min:0']]);
        $version = (int) $data['lock_version'];
        try {
            DB::transaction(function () use ($wish, $version): void {
                /** @var PlacementWish|null $fresh */
                $fresh = PlacementWish::query()->whereKey($wish->id)->lockForUpdate()->first();
                if ($fresh === null) {
                    throw ValidationException::withMessages(['lock_version' => self::STALE]);
                }
                $fresh->assertLockVersion($version);
                $fresh->delete();
            });
        } catch (StaleModel) {
            throw ValidationException::withMessages(['lock_version' => self::STALE]);
        }
        PlacementWishes::log('placement_wish.deleted', $wish, $student);

        return back()->with('status', 'Wunsch gelöscht.');
    }

    /**
     * Wünsche eines Kindes für die Kinderseite: null ohne Recht; Grund nur mit read_sensitive (Auflage 266).
     *
     * @return list<array<string, mixed>>|null
     */
    public static function forStudent(User $user, TransitionStudent $student): ?array
    {
        if ($student->not_entering_at !== null || ! AccountRights::granted($user, 'placement_wishes.write')) {
            return null;
        }
        $sensitive = AccountRights::granted($user, 'placement_decisions.read_sensitive');

        return array_values($student->placementWishes()->visibleTo($sensitive)->with(['house', 'target.transitionClass'])->get()
            ->map(fn (PlacementWish $w): array => self::wishProps($w, $sensitive))->all());
    }

    /**
     * Bisheriger Freitext (content) nur mit read_sensitive: ohne das Recht detail null und nicht änderbar (Auflage 642).
     *
     * @return array<string, mixed>
     */
    public static function wishProps(PlacementWish $wish, bool $sensitive): array
    {
        $freeText = $wish->content !== null;

        return [
            'id' => $wish->id,
            'kind' => $wish->kind,
            'kind_label' => WishKind::tryFrom($wish->kind)?->label() ?? $wish->kind,
            // Anzeige: Schulhaus, Kind, Lehrperson oder bisheriger Freitext (Freitext nur mit read_sensitive)
            'detail' => $freeText && ! $sensitive ? null : PlacementWishes::detail($wish),
            'legacy' => $freeText || (WishKind::tryFrom($wish->kind)?->isLegacy() ?? false),
            'editable' => ! $freeText || $sensitive,
            'secondary_school_house_id' => $wish->secondary_school_house_id,
            'target_student_id' => $wish->target_student_id,
            'teacher_name' => $wish->teacher_name,
            'source_label' => $wish->source === PlacementWish::SOURCE_CLASS_TEACHER ? 'Klassenlehrperson' : 'Verwaltung',
            'received_on' => $wish->received_on?->toDateString(),
            'outcome' => $wish->outcome,
            'outcome_label' => WishOutcome::tryFrom($wish->outcome)?->label() ?? $wish->outcome,
            'outcome_reason' => $sensitive ? $wish->outcome_reason : null,
            'lock_version' => $wish->lock_version,
        ];
    }

    /**
     * Kinder im Stand «Schulpflegeentscheid verlangt» bis «Rekurs entschieden» mit Daten und massgebender Abteilung;
     * nur mit read_sensitive aufrufen (Leseprotokoll). Mit $hearings (board_write) dazu der Anhörungstermin (#203).
     *
     * @return list<array<string, mixed>>
     */
    private function boardCases(TransitionRound $round, bool $hearings): array
    {
        $students = TransitionStudent::query()->where('transition_round_id', $round->id)->entering()
            ->whereHas('form', fn ($q) => $q->whereNotNull('submitted_at'))
            ->with(['transitionClass', 'form', 'placementDecisions', ...($hearings ? ['boardHearing', 'secondTalkPlan'] : [])])
            ->orderBy('family_name')->orderBy('given_name')->get()
            ->filter(fn (TransitionStudent $s): bool => StudentStage::of($s, true)->needsBoard())->values();
        ReadLog::placementDecisions('list', $students->pluck('id')->values()->all(), $round->id);

        return array_values($students->map(function (TransitionStudent $student) use ($hearings): array {
            $stage = StudentStage::of($student, true);
            /** @var PlacementDecision|null $board */
            $board = $student->placementDecisions->firstWhere('stage', 3);

            return ($hearings ? self::hearingProps($student) : []) + [
                'id' => $student->id,
                'name' => $student->family_name.', '.$student->given_name,
                'class' => $student->className(),
                'status' => $stage->value,
                'status_label' => $stage->label(),
                'referred_on' => $board?->referred_on?->toDateString(),
                'decided_on' => $board?->decided_on?->toDateString(),
                'notified_on' => $board?->notified_on?->toDateString(),
                'appeal_filed_on' => $board?->appeal_filed_on?->toDateString(),
                'appeal_decided_on' => $board?->appeal_decided_on?->toDateString(),
                'placement' => EffectivePlacement::of($student)?->label(),
            ];
        })->all());
    }

    /**
     * Anhörungstermin (#203, U45) für den Abschnitt Schulpflege: Termin, Eingeladene, Stand der Einladung; ohne Termin
     * Vorschläge für Schulleitung und Lehrperson Sek aus dem ZE2 bzw. der ZE2-Planung. Nur mit board_write und
     * read_sensitive (Auflage 639).
     *
     * @return array{hearing: array<string, mixed>|null, hearing_open: bool, hearing_defaults: array<string, string>|null}
     */
    private static function hearingProps(TransitionStudent $student): array
    {
        $hearing = $student->boardHearing;
        $defaults = null;
        if ($hearing === null) {
            /** @var PlacementDecision|null $second */
            $second = $student->placementDecisions->firstWhere('stage', 2);
            $plan = $student->secondTalkPlan;
            $defaults = [
                'school_head_name' => (string) ($second->school_head_name ?? ''),
                'school_head_email' => (string) ($second->school_head_email ?? ''),
                'secondary_teacher_name' => (string) ($second->secondary_teacher_name ?? $plan->secondary_teacher_name ?? ''),
                'secondary_teacher_email' => (string) ($second->secondary_teacher_email ?? $plan->secondary_teacher_email ?? ''),
            ];
        }

        return [
            'hearing' => $hearing === null ? null : [
                'lock_version' => $hearing->lock_version,
                'date' => $hearing->scheduled_at->format('Y-m-d'),
                'time' => $hearing->scheduled_at->format('H:i'),
                'place' => $hearing->place,
                'school_head_name' => $hearing->school_head_name,
                'school_head_email' => $hearing->school_head_email,
                'secondary_teacher_name' => $hearing->secondary_teacher_name,
                'secondary_teacher_email' => $hearing->secondary_teacher_email,
                'notified_at' => $hearing->notified_at?->toIso8601String(),
                'changed_since_notice' => $hearing->changedSinceNotice(),
            ],
            // planen und einladen nur, solange überwiesen und nicht entschieden
            'hearing_open' => BoardHearings::applies($student),
            'hearing_defaults' => $defaults,
        ];
    }

    /** @return array<string, mixed> */
    private function receivedRules(): array
    {
        return [
            'received_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }

    /**
     * «Nicht mit Kind» ohne read_sensitive wie nicht vorhanden (404, Auflage 642).
     *
     * @return bool read_sensitive
     */
    private function assertVisible(Request $request, PlacementWish $wish): bool
    {
        // Wunsch mit heikler Angabe: gezielter Zugriff, eine Ablehnung steht im Protokoll (#322)
        $sensitive = $wish->isNegative() || $wish->content !== null
            ? $this->user($request)->can('placement_decisions.read_sensitive')
            : AccountRights::granted($this->user($request), 'placement_decisions.read_sensitive');
        if ($wish->isNegative() && ! $sensitive) {
            abort(404);
        }

        return $sensitive;
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  bool  $resetOutcomeOnNewContent  geänderter Wunsch (Art, Auswahl, Freitext) setzt ein gesetztes Ergebnis auf
     *                                          «offen» zurück und leert den Grund (das Ergebnis galt dem alten Wunsch)
     */
    private function write(PlacementWish $wish, int $version, array $values, bool $resetOutcomeOnNewContent = false): void
    {
        try {
            DB::transaction(function () use ($wish, $version, $values, $resetOutcomeOnNewContent): void {
                /** @var PlacementWish $fresh */
                $fresh = PlacementWish::query()->whereKey($wish->id)->lockForUpdate()->firstOrFail();
                $fresh->assertLockVersion($version);
                $changed = false;
                foreach (['kind', 'secondary_school_house_id', 'target_student_id', 'teacher_name', 'content'] as $key) {
                    $changed = $changed || (array_key_exists($key, $values) && $fresh->getAttribute($key) !== $values[$key]);
                }
                if ($resetOutcomeOnNewContent && $fresh->outcome !== WishOutcome::Open->value && $changed) {
                    $values += ['outcome' => WishOutcome::Open->value, 'outcome_reason' => null];
                }
                $fresh->forceFill($values)->save();
                $wish->setRawAttributes($fresh->getAttributes(), true);
            });
        } catch (StaleModel) {
            throw ValidationException::withMessages(['lock_version' => self::STALE]);
        }
    }

    private function assertEntering(TransitionStudent $student): void
    {
        if ($student->not_entering_at !== null) {
            throw ValidationException::withMessages(['wish' => 'Das Kind tritt nicht in die Sekundarschule ein. Wünsche lassen sich nicht mehr erfassen.']);
        }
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
