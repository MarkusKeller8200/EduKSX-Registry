<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\AccountRights;
use App\Access\HouseScope;
use App\Http\Controllers\Controller;
use App\Models\PlacementWish;
use App\Models\SecondaryClass;
use App\Models\SecondaryClassAssignment;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Retention\RetentionDates;
use App\Support\Features;
use App\Transition\ClassAssignment\ClassTeachers;
use App\Transition\Process\PlacementWishes;
use App\Transition\Process\WishKind;
use App\Transition\Process\WishOutcome;
use App\Transition\Process\WishReason;
use App\Transition\Process\WishRelations;
use App\Transition\ReadLog;
use Closure;
use EduKSX\Core\Eloquent\StaleModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Zuteilungswünsche der Eltern (#115, #704, Schritt 10), Grundlage der Klasseneinteilung (#31).
 *
 * - Seite und Wünsche erfassen, ändern, löschen: placement_wishes.write (admin, school_head, secretariat).
 * - Ergebnis setzen und Grund lesen/schreiben nur mit placement_decisions.read_sensitive, auch nicht über Partial Reload
 *   oder die Kinderseite (Auflagen 196, 266).
 * - Wünsche mit Auswahl (#204, Z9, U46): Schulhaus, mit / nicht mit Kind derselben Einschulung, bei Lehrperson; «nicht
 *   mit Kind» nur mit placement_decisions.read_sensitive – ohne das Recht weder gezeigt noch erfassbar, Zugriff 404
 *   (Auflage 642). Bisherige Freitext-Wünsche: Freitext nur mit read_sensitive lesbar, ohne das Recht nur Art und
 *   Ergebnis (Auflage 642); Ändern (überführt in die Auswahl, Freitext geleert) nur mit read_sensitive, ohne nur löschen.
 * - Freitext, Lehrperson und Grund verschlüsselt (Auflage 265). Sicherheitsprotokoll placement_wish.* nur mit IDs.
 * - Gesuche aus dem Elternzugang (#746) bleiben, wie die Eltern sie gestellt haben: Die Verwaltung ordnet nur den Namen
 *   einem Kind zu, der Name wird dabei geleert (Auflage 1998). Gesuche aus E-Mails erfasst sie mit Herkunft und Grund.
 * - Auch nach Abschluss der Einschulung möglich (Wünsche und Rekurse kommen bis zur Klasseneinteilung), nicht für Kinder
 *   «nicht eintretend».
 */
class PlacementWishController extends Controller
{
    public const STALE = 'Der Wunsch wurde inzwischen geändert. Bitte die Seite neu laden und erneut erfassen.';

    private const RECEIVED_MESSAGES = ['received_on.required_if' => 'Bitte eintragen, wann die E-Mail eingegangen ist.'];

    /** Hinweis am Formular (Auflagen 265, 640) */
    public const CONTENT_HINT = PlacementWishes::HINT;

    /** Bisherige Seite «Rekurse und Wünsche»: Lesezeichen führen auf die Seite, die zum Recht passt (#704, #706). */
    public function index(Request $request, TransitionRound $round): RedirectResponse
    {
        $page = AccountRights::granted($this->user($request), 'placement_decisions.read_sensitive') ? 'schulpflege' : 'zuteilungswuensche';

        return redirect('/verwaltung/einschulungen/'.$round->id.'/'.$page);
    }

    /**
     * Seite «Zuteilungswünsche» (#704): Wünsche der eintretenden Kinder mit Hinweisen auf gegenseitige und widersprüchliche
     * Wünsche; der Stand nach der Klasseneinteilung nur mit deren Rechten (assignment, sonst null).
     */
    public function wishes(Request $request, TransitionRound $round): Response
    {
        $user = $this->user($request);
        $sensitive = AccountRights::granted($user, 'placement_decisions.read_sensitive');
        $sight = HouseScope::sight($user, 'placement_wishes.write');
        $students = $sight->students(TransitionStudent::query())->where('transition_round_id', $round->id)->entering()
            ->with(['transitionClass', 'placementWishes' => fn ($q) => $q->visibleTo($sensitive)->with(['house', 'student', 'target.transitionClass'])])
            ->orderBy('family_name')->orderBy('given_name')->get();
        // «nicht mit Kind», Freitext und Grund nur zu Kindern, zu denen auch dieses Recht gilt (#439 R5)
        $open = $sensitive ? HouseScope::sight($user, 'placement_decisions.read_sensitive')->only($students) : [];
        $students->each(fn (TransitionStudent $s) => $s->setRelation('placementWishes',
            $s->placementWishes->filter(fn (PlacementWish $w): bool => ! $w->isNegative() || isset($open[$s->id]))->values()));
        $relations = WishRelations::of($students->flatMap(fn (TransitionStudent $s) => $s->placementWishes));
        $targets = $sight->only($students->flatMap(fn (TransitionStudent $s) => $s->placementWishes->map(fn (PlacementWish $w) => $w->target))->filter());
        $placing = $sensitive && Features::classAssignment() && AccountRights::granted($user, 'class_assignments.write');
        // Namen der Klassenlehrpersonen nur mit den Rechten der Klasseneinteilung (Auflage 1926)
        $teachers = $placing ? ClassTeachers::of($round, $sight) : null;

        $wishes = [];
        foreach ($students as $student) {
            foreach ($student->placementWishes as $wish) {
                $known = $wish->target === null || isset($targets[$wish->target_student_id]);
                $wishes[] = [
                    'student_id' => $student->id,
                    'student' => $student->given_name.' '.$student->family_name,
                    'class' => $student->className(),
                    // das gewünschte Kind wie im Kopf der Karte, sonst die Anzeige aus wishProps
                    ...($wish->target !== null && $known ? ['detail' => $wish->target->given_name.' '.$wish->target->family_name.' · '.$wish->target->className()] : []),
                    'relations' => $relations[$wish->id] ?? [],
                    'teacher_classes' => $wish->kind === WishKind::WithTeacher->value ? ($teachers?->classesFor($wish->teacher_name) ?? []) : [],
                    // Kinder mit Eintritt an eine andere Schule werden nicht eingeteilt und zählen nicht zum Erfüllungsgrad
                    'placeable' => ! $placing || ! $student->isNotPlaced(),
                ] + self::wishProps($wish, isset($open[$student->id]), $known);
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
            'reasons' => WishReason::options(),
            'content_hint' => self::CONTENT_HINT,
            // Gesuche ohne zugeordnetes Kind löscht der Lösch-Job an diesem Tag (#746, Auflage 1998)
            'unassigned_deleted_on' => RetentionDates::unassignedWishesDue($round)->toDateString(),
            'assignment' => $placing && $wishes !== [] ? $this->assignment($user, $round, $wishes) : null,
        ]);
    }

    /**
     * Schulhaus und Klasse der Kinder, die einen Wunsch haben oder darin genannt sind, mit Leseprotokoll (Auflage 529).
     *
     * @param  list<array<string, mixed>>  $wishes
     * @return array<string, array{house_id: string, class_id: string|null, label: string}> Kind-ID → Einteilung
     */
    private function assignment(User $user, TransitionRound $round, array $wishes): array
    {
        $ids = array_values(array_unique(array_filter([...array_column($wishes, 'student_id'), ...array_column($wishes, 'target_student_id')])));
        $classes = SecondaryClass::query()->where('transition_round_id', $round->id)->pluck('name', 'id');
        $houses = array_column(PlacementWishes::houseOptions(archived: true), 'label', 'value');
        $placed = [];
        foreach (SecondaryClassAssignment::query()->where('transition_round_id', $round->id)->whereIn('transition_student_id', $ids)
            ->whereIn('transition_student_id', HouseScope::sight($user, 'class_assignments.write', 'placement_decisions.read_sensitive')->idsIn($round->id))->get() as $row) {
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
        $sensitive = AccountRights::has($user, 'placement_decisions.read_sensitive');

        return PlacementWish::query()
            ->where(fn (Builder $q) => $q->where('kind', '<>', WishKind::NotWithStudent->value)
                ->when($sensitive, fn (Builder $q) => $q->orWhereIn('transition_student_id', HouseScope::sight($user, 'placement_decisions.read_sensitive')->idsIn($round->id))))
            ->whereIn('transition_student_id', HouseScope::sight($user, 'placement_wishes.write')->idsIn($round->id))
            ->where('placement_wishes.transition_round_id', $round->id)->where('outcome', WishOutcome::Open->value)
            ->whereHas('student', fn ($q) => $q->entering())->count();
    }

    public function store(Request $request, TransitionStudent $student): RedirectResponse
    {
        $this->assertEntering($student);
        $user = $this->user($request);
        $sensitive = HouseScope::granted($user, $student, 'placement_decisions.read_sensitive');
        $received = $request->validate($this->receivedRules(), self::RECEIVED_MESSAGES);
        $values = PlacementWishes::validated($request->all(), $student, $sensitive, $this->targets($user));
        $source = (string) ($received['source'] ?? PlacementWish::SOURCE_SCHOOL);
        $wish = new PlacementWish;
        $wish->forceFill($values + [
            'transition_student_id' => $student->id,
            'received_on' => $received['received_on'] ?? null,
            'source' => $source,
            'reason_code' => self::reason($received, $source, $values['kind']),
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
        // nennt ein Kind eines anderen Schulhauses: ändern kann das nur die Verwaltung (Auflage 1558)
        if ($wish->target !== null && ! HouseScope::sight($this->user($request), 'placement_wishes.write')->includes($wish->target)) {
            throw ValidationException::withMessages(['wish' => 'Dieser Wunsch nennt ein Kind eines anderen Schulhauses. Ändern kann ihn nur die Verwaltung.']);
        }
        if ($wish->source === PlacementWish::SOURCE_PARENT) {
            return $this->assign($request, $wish, $student, $sensitive);
        }
        $data = $request->validate($this->receivedRules() + ['lock_version' => ['required', 'integer', 'min:0']], self::RECEIVED_MESSAGES);
        // bisherige Freitext-Wünsche werden beim Ändern in die Auswahl überführt (Freitext geleert)
        $values = PlacementWishes::validated($request->all(), $student, $sensitive, $this->targets($this->user($request)));
        // die Klassenlehrperson bleibt die Herkunft ihres Wunsches
        $source = $wish->source === PlacementWish::SOURCE_CLASS_TEACHER ? $wish->source : (string) ($data['source'] ?? $wish->source);
        $this->write($wish, (int) $data['lock_version'], $values + [
            'received_on' => $data['received_on'] ?? null,
            'source' => $source,
            'reason_code' => self::reason($data, $source, $values['kind']),
        ], resetOutcomeOnNewContent: true);
        PlacementWishes::log('placement_wish.updated', $wish, $student);

        return back()->with('status', 'Wunsch geändert.');
    }

    /** Gesuch aus dem Elternzugang: nur das genannte Kind zuordnen, der Name der Eltern wird dabei geleert (Auflage 1998). */
    private function assign(Request $request, PlacementWish $wish, TransitionStudent $student, bool $sensitive): RedirectResponse
    {
        if (WishKind::tryFrom($wish->kind)?->needsStudent() !== true) {
            throw ValidationException::withMessages(['wish' => 'Dieses Gesuch haben die Eltern gestellt. Ändern können es nur sie selbst.']);
        }
        $version = (int) $request->validate(['lock_version' => ['required', 'integer', 'min:0']])['lock_version'];
        $values = PlacementWishes::validated(['kind' => $wish->kind, 'target_student_id' => $request->input('target_student_id')], $student, $sensitive, $this->targets($this->user($request)));
        $this->write($wish, $version, ['target_student_id' => $values['target_student_id'], 'named_person' => null],
            resetOutcomeOnNewContent: $wish->target_student_id !== null);
        PlacementWishes::log('placement_wish.assigned', $wish, $student);

        return back()->with('status', 'Kind zugeordnet.');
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
        if ($student->not_entering_at !== null || ! HouseScope::granted($user, $student, 'placement_wishes.write')) {
            return null;
        }
        $sensitive = HouseScope::granted($user, $student, 'placement_decisions.read_sensitive');
        $wishes = $student->placementWishes()->visibleTo($sensitive)->with(['house', 'target.transitionClass'])->get();
        $targets = HouseScope::sight($user, 'placement_wishes.write')->only($wishes->map(fn (PlacementWish $w) => $w->target)->filter());

        return array_values($wishes->map(fn (PlacementWish $w): array => self::wishProps($w, $sensitive, $w->target === null || isset($targets[$w->target_student_id])))->all());
    }

    /**
     * Bisheriger Freitext (content) nur mit read_sensitive: ohne das Recht detail null und nicht änderbar (Auflage 642).
     *
     * @param  bool  $known  sieht das Konto das genannte Kind? Sonst nur dessen Name, ohne ID und Klasse, nicht änderbar (Auflage 1558)
     * @return array<string, mixed>
     */
    public static function wishProps(PlacementWish $wish, bool $sensitive, bool $known): array
    {
        $freeText = $wish->content !== null;

        return [
            'id' => $wish->id,
            'kind' => $wish->kind,
            'kind_label' => WishKind::tryFrom($wish->kind)?->label() ?? $wish->kind,
            // Anzeige: Schulhaus, Kind, Lehrperson oder bisheriger Freitext (Freitext nur mit read_sensitive)
            'detail' => $freeText && ! $sensitive ? null : ($known ? PlacementWishes::detail($wish) : $wish->target?->given_name.' '.$wish->target?->family_name),
            'legacy' => $freeText || (WishKind::tryFrom($wish->kind)?->isLegacy() ?? false),
            // ein Gesuch aus dem Elternzugang lässt sich nur einem Kind zuordnen (#746)
            'editable' => $known && ($wish->source === PlacementWish::SOURCE_PARENT
                ? WishKind::tryFrom($wish->kind)?->needsStudent() === true
                : (! $freeText || $sensitive)),
            'from_parents' => $wish->source === PlacementWish::SOURCE_PARENT,
            'unassigned' => $wish->isUnassigned(),
            'reason_code' => $wish->reason_code,
            'reason_label' => WishReason::tryFrom((string) $wish->reason_code)?->label(),
            // Hinweis der Eltern wie bisheriger Freitext nur mit read_sensitive (Auflage 1997); sonst nur, dass es ihn gibt
            'reason_note' => $sensitive ? $wish->reason_note : null,
            'has_reason_note' => $wish->reason_note !== null,
            'source' => $wish->source,
            'secondary_school_house_id' => $wish->secondary_school_house_id,
            'target_student_id' => $known ? $wish->target_student_id : null,
            'teacher_name' => $wish->teacher_name,
            'source_label' => PlacementWish::SOURCES[$wish->source] ?? $wish->source,
            'received_on' => $wish->received_on?->toDateString(),
            'outcome' => $wish->outcome,
            'outcome_label' => WishOutcome::tryFrom($wish->outcome)?->label() ?? $wish->outcome,
            'outcome_reason' => $sensitive ? $wish->outcome_reason : null,
            'lock_version' => $wish->lock_version,
        ];
    }

    /** @return array<string, mixed> */
    private function receivedRules(): array
    {
        return [
            'received_on' => ['nullable', 'required_if:source,'.PlacementWish::SOURCE_EMAIL, 'date_format:Y-m-d', 'before_or_equal:today'],
            // Verwaltung (Gespräch, Telefon, Brief) oder E-Mail der Eltern (#746)
            'source' => ['nullable', Rule::in([PlacementWish::SOURCE_SCHOOL, PlacementWish::SOURCE_EMAIL])],
            'reason_code' => ['nullable', Rule::enum(WishReason::class)],
        ];
    }

    /**
     * Grund aus der Liste nur zu einem Gesuch per E-Mail und nie zu «nicht mit Kind» (Auflage 1997).
     *
     * @param  array<string, mixed>  $data
     */
    private static function reason(array $data, string $source, string $kind): ?string
    {
        return $source === PlacementWish::SOURCE_EMAIL && $kind !== WishKind::NotWithStudent->value ? ($data['reason_code'] ?? null) : null;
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
            ? $this->user($request)->can('placement_decisions.read_sensitive') && HouseScope::has($this->user($request), $wish->student, 'placement_decisions.read_sensitive')
            : HouseScope::granted($this->user($request), $wish->student, 'placement_decisions.read_sensitive');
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

    /** @return Closure(Builder<TransitionStudent>): void Kinder, die das Konto in einem Wunsch nennen darf (Auflage 1558) */
    private function targets(User $user): Closure
    {
        return function (Builder $students) use ($user): void {
            /** @var Builder<TransitionStudent> $students */
            HouseScope::sight($user, 'placement_wishes.write')->students($students);
        };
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
