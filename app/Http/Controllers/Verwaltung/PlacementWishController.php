<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Models\PlacementDecision;
use App\Models\PlacementWish;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Support\Organization;
use App\Transition\Process\EffectivePlacement;
use App\Transition\Process\StudentStage;
use App\Transition\Process\WishKind;
use App\Transition\Process\WishOutcome;
use App\Transition\ReadLog;
use EduKSX\Core\Eloquent\StaleModel;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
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
 * - Wunsch und Grund verschlüsselt, höchstens 500 Zeichen (Auflage 265). Sicherheitsprotokoll placement_wish.* nur mit IDs.
 * - Auch nach Abschluss der Einschulung möglich (Wünsche und Rekurse kommen bis zur Klasseneinteilung), nicht für Kinder
 *   «nicht eintretend».
 */
class PlacementWishController extends Controller
{
    public const STALE = 'Der Wunsch wurde inzwischen geändert. Bitte die Seite neu laden und erneut erfassen.';

    /** Hinweis am Feld (Auflage 265) */
    public const CONTENT_HINT = 'Nur den Wunsch, keine Begründung oder Gesundheitsangaben.';

    public function index(Request $request, TransitionRound $round): Response
    {
        $sensitive = Gate::forUser($this->user($request))->allows('placement_decisions.read_sensitive');
        $students = TransitionStudent::query()->where('transition_round_id', $round->id)->entering()
            ->with(['transitionClass', 'placementWishes'])
            ->orderBy('family_name')->orderBy('given_name')->get();

        $wishes = [];
        foreach ($students as $student) {
            foreach ($student->placementWishes as $wish) {
                $wishes[] = ['student_id' => $student->id, 'student' => $student->family_name.', '.$student->given_name, 'class' => $student->transitionClass->name]
                    + self::wishProps($wish, $sensitive);
            }
        }

        return Inertia::render('verwaltung/runden/rekurse-wuensche', [
            'round' => ['id' => $round->id, 'name' => $round->name, 'status' => $round->status->value],
            // Abschnitt Schulpflege/Rekurs nur mit read_sensitive (Auflagen 196, 266), sonst null
            'board_cases' => $sensitive ? $this->boardCases($round) : null,
            'wishes' => $wishes,
            'open_count' => count(array_filter($wishes, fn (array $w): bool => $w['outcome'] === WishOutcome::Open->value)),
            'students' => $students->map(fn (TransitionStudent $s): array => [
                'id' => $s->id, 'name' => $s->family_name.', '.$s->given_name, 'class' => $s->transitionClass->name,
            ])->values()->all(),
            'kinds' => WishKind::options(),
            'outcomes' => WishOutcome::options(),
            'content_hint' => self::CONTENT_HINT,
        ]);
    }

    public function store(Request $request, TransitionStudent $student): RedirectResponse
    {
        $this->assertEntering($student);
        $data = $request->validate($this->rules());
        $wish = new PlacementWish;
        $wish->forceFill([
            'transition_student_id' => $student->id,
            'kind' => $data['kind'],
            'content' => trim((string) $data['content']),
            'received_on' => $data['received_on'] ?? null,
            'created_by_id' => $this->user($request)->id,
        ])->save();
        $this->log('placement_wish.created', $wish, $student);

        return back()->with('status', 'Wunsch erfasst.');
    }

    public function update(Request $request, PlacementWish $wish): RedirectResponse
    {
        $student = $wish->student;
        $this->assertEntering($student);
        $data = $request->validate($this->rules() + ['lock_version' => ['required', 'integer', 'min:0']]);
        $this->write($wish, (int) $data['lock_version'], [
            'kind' => $data['kind'],
            'content' => trim((string) $data['content']),
            'received_on' => $data['received_on'] ?? null,
        ], resetOutcomeOnNewContent: true);
        $this->log('placement_wish.updated', $wish, $student);

        return back()->with('status', 'Wunsch geändert.');
    }

    /** Ergebnis und Grund: nur mit placement_decisions.read_sensitive (Route, Auflage 266). */
    public function outcome(Request $request, PlacementWish $wish): RedirectResponse
    {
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
        $this->log('placement_wish.outcome_set', $wish, $student);

        return back()->with('status', 'Ergebnis gespeichert.');
    }

    public function destroy(Request $request, PlacementWish $wish): RedirectResponse
    {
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
        $this->log('placement_wish.deleted', $wish, $student);

        return back()->with('status', 'Wunsch gelöscht.');
    }

    /**
     * Wünsche eines Kindes für die Kinderseite: null ohne Recht; Grund nur mit read_sensitive (Auflage 266).
     *
     * @return list<array<string, mixed>>|null
     */
    public static function forStudent(User $user, TransitionStudent $student): ?array
    {
        $gate = Gate::forUser($user);
        if ($student->not_entering_at !== null || ! $gate->allows('placement_wishes.write')) {
            return null;
        }
        $sensitive = $gate->allows('placement_decisions.read_sensitive');

        return array_values($student->placementWishes()->get()->map(fn (PlacementWish $w): array => self::wishProps($w, $sensitive))->all());
    }

    /** @return array<string, mixed> */
    public static function wishProps(PlacementWish $wish, bool $sensitive): array
    {
        return [
            'id' => $wish->id,
            'kind' => $wish->kind,
            'kind_label' => WishKind::tryFrom($wish->kind)?->label() ?? $wish->kind,
            'content' => $wish->content,
            'received_on' => $wish->received_on?->toDateString(),
            'outcome' => $wish->outcome,
            'outcome_label' => WishOutcome::tryFrom($wish->outcome)?->label() ?? $wish->outcome,
            'outcome_reason' => $sensitive ? $wish->outcome_reason : null,
            'lock_version' => $wish->lock_version,
        ];
    }

    /**
     * Kinder im Stand «Schulpflegeentscheid verlangt» bis «Rekurs entschieden» mit Daten und massgebender Abteilung;
     * nur mit read_sensitive aufrufen (Leseprotokoll).
     *
     * @return list<array<string, mixed>>
     */
    private function boardCases(TransitionRound $round): array
    {
        $students = TransitionStudent::query()->where('transition_round_id', $round->id)->entering()
            ->whereHas('form', fn ($q) => $q->whereNotNull('submitted_at'))
            ->with(['transitionClass', 'form', 'placementDecisions'])
            ->orderBy('family_name')->orderBy('given_name')->get()
            ->filter(fn (TransitionStudent $s): bool => StudentStage::of($s, true)->needsBoard())->values();
        ReadLog::placementDecisions('list', $students->pluck('id')->values()->all(), $round->id);

        return array_values($students->map(function (TransitionStudent $student): array {
            $stage = StudentStage::of($student, true);
            /** @var PlacementDecision|null $board */
            $board = $student->placementDecisions->firstWhere('stage', 3);

            return [
                'id' => $student->id,
                'name' => $student->family_name.', '.$student->given_name,
                'class' => $student->transitionClass->name,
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

    /** @return array<string, mixed> */
    private function rules(): array
    {
        return [
            'kind' => ['required', Rule::enum(WishKind::class)],
            'content' => ['required', 'string', 'max:'.PlacementWish::MAX_LENGTH],
            'received_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  bool  $resetOutcomeOnNewContent  geänderter Wunschtext setzt ein gesetztes Ergebnis auf «offen» zurück und
     *                                          leert den Grund (das Ergebnis galt dem alten Wunsch)
     */
    private function write(PlacementWish $wish, int $version, array $values, bool $resetOutcomeOnNewContent = false): void
    {
        try {
            DB::transaction(function () use ($wish, $version, $values, $resetOutcomeOnNewContent): void {
                /** @var PlacementWish $fresh */
                $fresh = PlacementWish::query()->whereKey($wish->id)->lockForUpdate()->firstOrFail();
                $fresh->assertLockVersion($version);
                if ($resetOutcomeOnNewContent && $fresh->outcome !== WishOutcome::Open->value && $fresh->content !== ($values['content'] ?? $fresh->content)) {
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

    private function log(string $action, PlacementWish $wish, TransitionStudent $student): void
    {
        SecurityLog::record($action, Organization::id(), [
            'wish_id' => $wish->id,
            'student_id' => $student->id,
            'round_id' => $student->transition_round_id,
        ]);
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
