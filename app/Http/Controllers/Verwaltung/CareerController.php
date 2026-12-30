<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\AccountRights;
use App\Access\HouseScope;
use App\Access\HouseSight;
use App\Career\CareerEventType;
use App\Career\CareerReadLog;
use App\Career\CareerTimeline;
use App\Career\LearnerDeletion;
use App\Career\LearnerHouses;
use App\Career\MeasureReadLog;
use App\Career\SchoolLevel;
use App\Http\Controllers\Controller;
use App\Models\CareerClassAssignment;
use App\Models\CareerEvent;
use App\Models\CareerMeasure;
use App\Models\Learner;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Outbox\Outbox;
use App\Retention\RetentionDates;
use App\Support\SchoolYear;
use App\Transition\Division;
use App\Transition\MeasureType;
use App\Transition\SchoolModel;
use Carbon\CarbonImmutable;
use EduKSX\Core\Eloquent\StaleModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Schullaufbahn (#32): Lernende mit ihren Ereignissen (Eintritt, Übertritt, Promotion, Repetition, Wechsel, Austritt)
 * erfassen und anzeigen. Lesen mit career_events.read, erfassen und korrigieren mit career_events.write, löschen mit
 * career_events.admin. Abteilung und Bemerkung nur mit career_events.read_sensitive (lesen und schreiben), mit
 * Leseprotokoll; ohne dieses Recht bleiben sie beim Speichern unverändert. Anforderungsstufen (#124) kommen nur aus der
 * Übernahme der Einschulung, Anzeige nur mit read_sensitive; beim Bearbeiten bleiben sie unverändert.
 */
class CareerController extends Controller
{
    private const PER_PAGE = 50;

    /** Sortierbare Spalten der Übersicht (#1003) */
    private const SORTS = ['name', 'born_on', 'placement', 'last_event', 'status'];

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['active', 'exited', 'all'])],
            // «none» = ohne Schulhaus, sonst die ID eines Schulhauses
            'house' => ['nullable', 'string', 'max:36'],
            'sort' => ['nullable', Rule::in(self::SORTS)],
            'dir' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);
        $search = trim((string) ($filters['q'] ?? ''));
        $status = $filters['status'] ?? 'active';
        $user = $this->user($request);
        $mayAssign = LearnerHouses::mayAssign($user);
        $houses = $mayAssign ? LearnerHouses::choices() : [];
        $withoutHouse = $mayAssign && ($filters['house'] ?? null) === 'none';
        // unbekannte oder nicht erlaubte Schulhäuser filtern nicht (Auflage 2560)
        $house = in_array($filters['house'] ?? null, array_column($houses, 'id'), true) ? (string) $filters['house'] : null;
        $sort = $filters['sort'] ?? 'name';
        $descending = ($filters['dir'] ?? 'asc') === 'desc';

        // Liste, Suche und Trefferzahl nur mit den sichtbaren Personen (R2, R8)
        $query = HouseScope::sight($user, 'career_events.read')->learners(Learner::query())->with('timeline');
        if ($withoutHouse) {
            // wie eine Schulleitung ohne eigenes Schulhaus: sie sieht genau die Personen ohne (Auflage 2173)
            $query = (new HouseSight([]))->learners($query);
        } elseif ($house !== null) {
            // nur Personen, deren massgebendes Schulhaus bekannt und dieses ist
            $query = (new HouseSight([$house]))->learners($query, true);
        }
        if ($search !== '') {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($search)).'%';
            $query->where(fn (Builder $q) => $q
                ->whereRaw("lower(family_name) like ? escape '\\'", [$like])
                ->orWhereRaw("lower(given_name) like ? escape '\\'", [$like]));
        }
        if ($status !== 'all') {
            // Stand = letztes Ereignis (Datum, dann Erfassung); «ausgetreten», wenn es ein Austritt ist
            $last = $this->lastEvent('event_type');
            // Unterabfrage aus dem Query-Builder (mit Bindungen und Organisations-Scope), kein Benutzertext im SQL
            // @phpstan-ignore argument.type
            $query->whereRaw('('.$last->toSql().') '.($status === 'exited' ? '=' : '<>').' ?', [...$last->getBindings(), CareerEventType::Exit->value]);
        }
        $this->sort($query, $sort, $descending);

        $page = $query->paginate(self::PER_PAGE)->withQueryString();

        return Inertia::render('verwaltung/schullaufbahn/index', [
            'learners' => collect($page->items())->map(fn (Learner $learner): array => $this->learnerRow($learner))->values()->all(),
            'pagination' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
                'prev_url' => $page->previousPageUrl(),
                'next_url' => $page->nextPageUrl(),
            ],
            // Verwaltung: Personen, die alle Schulleitungen sehen (Auflage 2173)
            'without_house' => $this->withoutHouse($user),
            // Filter «ohne Schulhaus» nur, wer eines zuordnen kann (#805)
            'can_filter_house' => $mayAssign,
            // Schulhaus beim Erfassen (Auflage 2461)
            'houses' => $houses,
            'filters' => [
                'q' => $search, 'status' => $status, 'house' => $withoutHouse ? 'none' : ($house ?? ''),
                'sort' => $sort, 'dir' => $descending ? 'desc' : 'asc',
            ],
            'options' => $this->options(),
            'today' => now('Europe/Zurich')->toDateString(),
        ]);
    }

    /**
     * Spalte des letzten Ereignisses einer Person (Datum, dann Erfassung), als Unterabfrage zu `learners`.
     *
     * @return Builder<CareerEvent>
     */
    private function lastEvent(string $column): Builder
    {
        return CareerEvent::query()->select($column)
            ->whereColumn('career_events.learner_id', 'learners.id')
            ->orderByDesc('occurred_on')->orderByDesc('created_at')->orderByDesc('id')->limit(1);
    }

    /**
     * Reihenfolge der Übersicht über alle Seiten (#1003); bei gleichem Wert nach Name. Sortiert wird nur nach Spalten, welche die
     * Liste zeigt, nie nach Abteilung oder Bemerkung (Auflage 2561).
     *
     * @param  Builder<Learner>  $query
     */
    private function sort(Builder $query, string $sort, bool $descending): void
    {
        $direction = $descending ? 'desc' : 'asc';
        if ($sort === 'born_on') {
            $query->orderBy('born_on', $direction);
        } elseif ($sort === 'last_event') {
            $query->orderBy($this->lastEvent('occurred_on'), $direction);
        } elseif ($sort === 'status' || $sort === 'placement') {
            // Ausgetretene haben keine Stufe: beim Sortieren nach der Stufe immer am Schluss
            $type = $this->lastEvent('event_type');
            // @phpstan-ignore argument.type
            $query->orderByRaw('case when ('.$type->toSql().') = ? then 1 else 0 end '.($sort === 'status' ? $direction : 'asc'), [...$type->getBindings(), CareerEventType::Exit->value]);
        }
        if ($sort === 'placement') {
            // Wert «0» für Ausgetretene: Ihre frühere Stufe zeigt die Liste nicht, also ordnet sie auch nicht danach (Auflage 2561)
            $type = $this->lastEvent('event_type');
            $exited = [...$type->getBindings(), CareerEventType::Exit->value];
            $level = $this->lastEvent('school_level')->whereNotNull('school_level');
            $grade = $this->lastEvent('grade')->whereNotNull('school_level');
            // @phpstan-ignore argument.type
            $query->orderByRaw('case when ('.$type->toSql().') = ? then 0 else case ('.$level->toSql().') when ? then 1 when ? then 2 else 3 end end '.$direction, [
                ...$exited, ...$level->getBindings(), SchoolLevel::Kindergarten->value, SchoolLevel::Primary->value,
            ]);
            // @phpstan-ignore argument.type
            $query->orderByRaw('case when ('.$type->toSql().') = ? then 0 else ('.$grade->toSql().') end '.$direction, [...$exited, ...$grade->getBindings()]);
        }

        $names = $sort === 'name' ? $direction : 'asc';
        $query->orderBy('family_name', $names)->orderBy('given_name', $names)->orderBy('id');
    }

    /** Zahl der Personen ohne Schulhaus; null bei nur einem Schulhaus oder für wen weder Schulhäuser pflegt noch zuordnet */
    private function withoutHouse(User $user): ?int
    {
        if (HouseScope::single() || ! (AccountRights::has($user, HouseScope::MANAGE) || LearnerHouses::mayAssign($user)) || HouseScope::sight($user, 'career_events.read')->limited()) {
            return null;
        }

        return (new HouseSight([]))->learners(Learner::query())->count();
    }

    public function store(Request $request): RedirectResponse
    {
        $person = $this->validatedPerson($request);
        $event = $this->validatedEvent($request, null, CareerEventType::Entry);
        if ((string) $event['occurred_on'] < (string) $person['born_on']) {
            throw ValidationException::withMessages(['occurred_on' => 'Das Datum liegt vor dem Geburtsdatum.']);
        }

        $user = $this->user($request);
        $house = $this->validatedHouse($request);
        $learner = DB::transaction(function () use ($person, $event, $house, $user, $request): Learner {
            $learner = Learner::query()->create($person);
            if ($house !== null) {
                LearnerHouses::assign($learner, $house, (string) $event['occurred_on'], $user, true);
            }
            $entry = $learner->events()->create($event + ['recorded_by_id' => $request->user()?->getAuthIdentifier()]);
            Outbox::careerEvent('registry.learner.enrolled', $learner, $entry);

            return $learner;
        });

        return redirect()->route('verwaltung.schullaufbahn.show', $learner)->with('status', 'Person mit Eintritt erfasst.');
    }

    /**
     * Mit mehreren Schulhäusern ist eines Pflicht (#805, Auflage 2461): Eine Person ohne Schulhaus sähen alle Schulleitungen.
     *
     * @throws ValidationException
     */
    private function validatedHouse(Request $request): ?string
    {
        if (HouseScope::single()) {
            return null;
        }
        $choices = array_column(LearnerHouses::choices(), 'id');
        if ($choices === []) {
            throw ValidationException::withMessages(['house_id' => 'Alle Schulhäuser sind archiviert. Bitte zuerst eines wieder aktivieren.']);
        }

        return (string) $request->validate(['house_id' => ['required', Rule::in($choices)]], [
            'house_id.required' => 'Bitte ein Schulhaus wählen.',
            'house_id.in' => 'Dieses Schulhaus lässt sich nicht wählen. Bitte die Seite neu laden.',
        ])['house_id'];
    }

    public function show(Request $request, Learner $learner): Response
    {
        $user = $this->user($request);
        $sensitive = HouseScope::grantedLearner($user, $learner, 'career_events.read_sensitive');
        $events = $learner->timeline()->get();
        $mayAssign = LearnerHouses::mayAssign($user);
        if ($sensitive && $events->isNotEmpty()) {
            CareerReadLog::sensitive('detail', [$learner->id]);
        }

        return Inertia::render('verwaltung/schullaufbahn/show', [
            'learner' => $this->learnerRow($learner->setRelation('timeline', $events)) + [
                'family_name' => $learner->family_name,
                'given_name' => $learner->given_name,
                'linked' => $learner->platform_id !== null,
                'lock_version' => $learner->lock_version,
            ],
            'events' => $events->map(fn (CareerEvent $event): array => $this->eventProps($event, $sensitive))->values()->all(),
            'sensitive' => $sensitive,
            // Lernendendossier des Übertritts, solange es das Kind dort gibt und das Konto es sehen darf (Auflage 2562)
            'dossier_url' => $this->dossierUrl($user, $learner),
            'options' => $this->options(),
            'today' => now('Europe/Zurich')->toDateString(),
            // Klasseneinteilung (#31, K8): Schulhaus und Klasse je Zeitraum, ohne Abteilung (Datenklasse P)
            'class_assignments' => $learner->classAssignments()->orderByDesc('starts_on')->orderBy('id')->get()
                ->map(fn (CareerClassAssignment $a): array => [
                    'id' => $a->id,
                    'school_year' => SchoolYear::format($a->school_year_start),
                    'starts_on' => $a->starts_on->toDateString(),
                    'ends_on' => $a->ends_on?->toDateString(),
                    'school_house_name' => $a->school_house_name,
                    'class_name' => $a->class_name,
                ] + ($mayAssign ? ['house_id' => $a->secondary_school_house_id, 'lock_version' => $a->lock_version] : []))->values()->all(),
            // Schulhaus von Hand (#805): null = nicht zuordnen
            'house_choices' => $mayAssign ? LearnerHouses::choices() : null,
            // Löschvorschlag (#256, R9): nur mit learners.delete; null, solange die Person nicht ausgetreten ist
            'deletion' => HouseScope::grantedLearner($user, $learner, 'learners.delete') ? $this->deletionState($user, $learner) : null,
            // #83: nur mit career_measures.read, sonst gar nicht geliefert (auch nicht über Partial Reload)
            // #439 (H5): eine Schulleitung sieht sie nur, wenn das Schulhaus der Person bekannt und ihres ist
            'measures' => HouseScope::grantedLearner($user, $learner, 'career_measures.read') ? Inertia::always(fn (): array => $this->measures($learner)) : null,
            // Hinweis statt stiller Lücke: Das Recht besteht, das Schulhaus der Person ist aber nicht bekannt oder nicht das eigene
            'measures_hidden' => AccountRights::has($user, 'career_measures.read') && ! HouseScope::hasLearner($user, $learner, 'career_measures.read'),
            // Auskunft nach § 20 IDG (#267): nur mit der Zusatzrolle «Auskunft»
            'subject_access' => AccountRights::has($user, 'subject_access.export'),
        ]);
    }

    private function dossierUrl(User $user, Learner $learner): ?string
    {
        if (! AccountRights::has($user, 'placement_decisions.read')) {
            return null;
        }
        $student = HouseScope::sight($user, 'placement_decisions.read')
            ->students(TransitionStudent::query()->where('learner_id', $learner->id))->orderByDesc('created_at')->orderByDesc('id')->first();

        return $student !== null ? route('verwaltung.kinder.show', $student, false) : null;
    }

    /**
     * Löschvorschlag der Person (#256): «Rekurs» nur mit Einblick in die Zuteilung (wie die Liste, Auflage 973); ohne
     * dieses Recht nur «zurzeit nicht löschbar» (deletable false, held null).
     *
     * @return array{exit_on: string, due_on: string, due: bool, held: bool|null, deletable: bool}|null
     */
    private function deletionState(User $user, Learner $learner): ?array
    {
        $state = LearnerDeletion::state($learner, CarbonImmutable::now(RetentionDates::TIMEZONE));
        if ($state === null) {
            return null;
        }

        $restricted = $state['restricted'];
        unset($state['restricted']);   // nur «zurzeit nicht löschbar», ohne Grund (#506)

        return [
            ...$state,
            'held' => HouseScope::grantedLearner($user, $learner, 'placement_decisions.read_sensitive') ? $state['held'] : null,
            'deletable' => $state['due'] && ! $state['held'] && ! $restricted,
        ];
    }

    /**
     * Sonderpädagogische Massnahmen der Person, nach Beginn sortiert (verschlüsselt, deshalb in PHP), mit Leseprotokoll.
     *
     * @return array{items: array<int, array<string, mixed>>, types: array<int, array{value: string, label: string}>}
     */
    private function measures(Learner $learner): array
    {
        $items = CareerMeasure::query()->where('learner_id', $learner->id)->get()
            ->sortBy(fn (CareerMeasure $m): string => $m->starts_on.$m->id)->values()
            ->map(fn (CareerMeasure $m): array => [
                'id' => $m->id,
                'measure_type' => $m->measure_type,
                'type_label' => MeasureType::tryFrom($m->measure_type)?->label() ?? $m->measure_type,
                'detail' => $m->detail,
                'starts_on' => $m->starts_on,
                'ends_on' => $m->ends_on,
                'lock_version' => $m->lock_version,
            ])->all();
        MeasureReadLog::read($learner->id, count($items));

        return [
            'items' => $items,
            'types' => array_map(fn (MeasureType $t): array => ['value' => $t->value, 'label' => $t->label()], MeasureType::cases()),
        ];
    }

    public function update(Request $request, Learner $learner): RedirectResponse
    {
        $person = $this->validatedPerson($request);
        try {
            $learner->assertLockVersion($request->input('lock_version'));
            DB::transaction(function () use ($learner, $person): void {
                $this->lock($learner);
                $learner->fill($person);
                if ($learner->isDirty()) {
                    $learner->save();
                    Outbox::learner('registry.learner.updated', $learner);
                }
            });
        } catch (StaleModel) {
            throw ValidationException::withMessages(['lock_version' => 'Die Angaben wurden inzwischen geändert. Bitte die Seite neu laden.']);
        }

        return redirect()->route('verwaltung.schullaufbahn.show', $learner)->with('status', 'Personalien gespeichert.');
    }

    public function storeEvent(Request $request, Learner $learner): RedirectResponse
    {
        $data = $this->validatedEvent($request, learner: $learner);
        $this->assertAfterBirth($learner, $data);
        DB::transaction(function () use ($learner, $data, $request): void {
            $this->lock($learner);
            $this->assertTimeline($learner, null, $data);
            $created = $learner->events()->create($data + ['recorded_by_id' => $request->user()?->getAuthIdentifier()]);
            Outbox::careerEvent($created->event_type === CareerEventType::Entry ? 'registry.learner.enrolled' : 'registry.career_event.created', $learner, $created);
        });

        return redirect()->route('verwaltung.schullaufbahn.show', $learner)->with('status', 'Ereignis erfasst.');
    }

    public function updateEvent(Request $request, Learner $learner, CareerEvent $event): RedirectResponse
    {
        $this->assertBelongs($learner, $event);
        $data = $this->validatedEvent($request, $event, learner: $learner);
        $this->assertAfterBirth($learner, $data);
        try {
            DB::transaction(function () use ($learner, $event, $data, $request): void {
                $this->lock($learner);
                $event->refresh()->assertLockVersion($request->input('lock_version'));
                $this->assertTimeline($learner, $event, $data);
                $event->fill($data);
                if ($event->isDirty()) {
                    $event->save();
                    Outbox::careerEvent('registry.career_event.updated', $learner, $event);
                }
            });
        } catch (StaleModel) {
            throw ValidationException::withMessages(['lock_version' => 'Das Ereignis wurde inzwischen geändert. Bitte die Seite neu laden.']);
        }

        return redirect()->route('verwaltung.schullaufbahn.show', $learner)->with('status', 'Ereignis gespeichert.');
    }

    public function destroyEvent(Request $request, Learner $learner, CareerEvent $event): RedirectResponse
    {
        $this->assertBelongs($learner, $event);
        try {
            DB::transaction(function () use ($learner, $event, $request): void {
                $this->lock($learner);
                $event->refresh()->assertLockVersion($request->input('lock_version'));
                $this->assertTimeline($learner, $event, null);
                $event->delete();
                Outbox::careerEvent('registry.career_event.deleted', $learner, $event);
            });
        } catch (StaleModel) {
            throw ValidationException::withMessages(['lock_version' => 'Das Ereignis wurde inzwischen geändert. Bitte die Seite neu laden.']);
        }

        return redirect()->route('verwaltung.schullaufbahn.show', $learner)->with('status', 'Ereignis gelöscht.');
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    /** @return array<string, mixed> */
    private function validatedPerson(Request $request): array
    {
        $data = $request->validate([
            'family_name' => ['required', 'string', 'max:100'],
            'given_name' => ['required', 'string', 'max:100'],
            'born_on' => ['required', 'date_format:Y-m-d', 'after:1990-01-01', 'before_or_equal:today'],
        ], [
            'born_on.before_or_equal' => 'Das Geburtsdatum liegt in der Zukunft.',
        ]);

        return [
            'family_name' => trim((string) $data['family_name']),
            'given_name' => trim((string) $data['given_name']),
            'born_on' => $data['born_on'],
        ];
    }

    /**
     * Felder eines Ereignisses. Abteilung und Bemerkung nur mit career_events.read_sensitive; sonst unverändert.
     *
     * @return array<string, mixed>
     */
    private function validatedEvent(Request $request, ?CareerEvent $existing = null, ?CareerEventType $fixedType = null, ?Learner $learner = null): array
    {
        // je Person (R5): Wer das Feld auf der Seite nicht sieht, ändert es auch nicht; eine neue Person hat noch kein Schulhaus
        $sensitive = $learner !== null
            ? HouseScope::grantedLearner($this->user($request), $learner, 'career_events.read_sensitive')
            : AccountRights::granted($request->user(), 'career_events.read_sensitive');
        $data = $request->validate([
            'event_type' => $fixedType !== null ? ['nullable'] : ['required', Rule::enum(CareerEventType::class)],
            'occurred_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-08-01', 'before:2100-01-01'],
            'school_level' => ['nullable', Rule::enum(SchoolLevel::class)],
            'grade' => ['nullable', 'integer', 'between:1,6'],
            'origin_school' => ['nullable', 'string', 'max:120'],
            'destination_school' => ['nullable', 'string', 'max:120'],
        ] + ($sensitive ? [
            'division' => ['nullable', Rule::enum(Division::class)],
            'note' => ['nullable', 'string', 'max:500'],
        ] : []));

        $type = $fixedType ?? CareerEventType::from((string) $data['event_type']);
        $level = isset($data['school_level']) ? SchoolLevel::from((string) $data['school_level']) : null;
        $grade = isset($data['grade']) ? (int) $data['grade'] : null;

        $errors = [];
        if ($type->needsLevel()) {
            if ($level === null) {
                $errors['school_level'] = 'Bitte die Stufe angeben.';
            }
            if ($grade === null) {
                $errors['grade'] = 'Bitte den Jahrgang angeben.';
            } elseif ($level !== null && $grade > $level->maxGrade()) {
                $errors['grade'] = "{$level->label()}: Jahrgang 1 bis {$level->maxGrade()}.";
            }
        } else {
            $level = null;
            $grade = null;
        }

        $division = $sensitive ? ($data['division'] ?? null) : $existing?->division;
        if ($division !== null && $level !== SchoolLevel::Secondary) {
            $errors[$sensitive ? 'division' : 'school_level'] = $sensitive
                ? 'Eine Abteilung gibt es nur in der Sekundarstufe.'
                // ohne Recht auf die Abteilung nicht stillschweigend löschen (Datenrichtigkeit)
                : 'Zu diesem Ereignis ist eine Abteilung erfasst. Stufe oder Austritt kann nur die Schulleitung bzw. Administration ändern.';
        }
        // Anforderungsstufen (#124): hier nicht erfassbar, bleiben unverändert; nicht stillschweigend löschen
        $levels = $existing?->levels;
        if ($levels !== null && $levels !== [] && $level !== SchoolLevel::Secondary) {
            $errors['school_level'] ??= $sensitive
                ? 'Zu diesem Ereignis sind Anforderungsstufen der Sekundarstufe erfasst. Die Stufe muss Sekundarstufe bleiben.'
                : 'Zu diesem Ereignis sind Angaben der Sekundarstufe erfasst. Stufe oder Austritt kann nur die Schulleitung bzw. Administration ändern.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $note = $sensitive ? trim((string) ($data['note'] ?? '')) : null;
        $occurred = Carbon::parse((string) $data['occurred_on'], 'Europe/Zurich');

        return [
            'event_type' => $type->value,
            'occurred_on' => $occurred->toDateString(),
            'school_year_start' => SchoolYear::of($occurred),
            'school_level' => $level?->value,
            'grade' => $grade,
            'division' => $division,
            'levels' => $levels,
            'origin_school' => $this->text($data['origin_school'] ?? null),
            'destination_school' => $this->text($data['destination_school'] ?? null),
            'note' => $sensitive ? ($note !== '' ? $note : null) : $existing?->note,
        ];
    }

    /**
     * Reihenfolge der Ereignisse nach der Änderung prüfen (App\Career\CareerTimeline).
     *
     * @param  array<string, mixed>|null  $candidate  neue Werte; null = Ereignis wird gelöscht
     */
    private function assertTimeline(Learner $learner, ?CareerEvent $changed, ?array $candidate): void
    {
        $events = [];
        foreach ($learner->events()->get() as $event) {
            if ($changed !== null && $event->id === $changed->id) {
                continue;
            }
            $events[] = [
                'type' => $event->event_type,
                'occurred_on' => $event->occurred_on->toDateString(),
                'order' => ($event->created_at?->format('Y-m-d H:i:s.u') ?? '').$event->id,
            ];
        }
        if ($candidate !== null) {
            $events[] = [
                'type' => CareerEventType::from((string) $candidate['event_type']),
                'occurred_on' => (string) $candidate['occurred_on'],
                // ein geändertes Ereignis behält seinen Platz am selben Tag, ein neues kommt zuletzt
                'order' => $changed !== null ? ($changed->created_at?->format('Y-m-d H:i:s.u') ?? '').$changed->id : '~',
            ];
        }

        $problem = $events === []
            ? 'Das einzige Ereignis lässt sich nicht löschen: Die Laufbahn beginnt mit dem Eintritt.'
            : CareerTimeline::problem($events);
        if ($problem !== null) {
            throw ValidationException::withMessages([$candidate !== null ? 'event_type' : 'event' => $problem]);
        }
    }

    /** Gleichzeitige Änderungen derselben Laufbahn nacheinander prüfen (Reihenfolge, Zeilensperre auf der Person). */
    private function lock(Learner $learner): void
    {
        Learner::query()->whereKey($learner->id)->lockForUpdate()->first();
    }

    /** @param  array<string, mixed>  $data */
    private function assertAfterBirth(Learner $learner, array $data): void
    {
        if ((string) $data['occurred_on'] < $learner->born_on->toDateString()) {
            throw ValidationException::withMessages(['occurred_on' => 'Das Datum liegt vor dem Geburtsdatum.']);
        }
    }

    private function assertBelongs(Learner $learner, CareerEvent $event): void
    {
        abort_unless($event->learner_id === $learner->id, 404);
    }

    private function text(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text !== '' ? $text : null;
    }

    /** @return array<string, mixed> */
    private function learnerRow(Learner $learner): array
    {
        /** @var Collection<int, CareerEvent> $events */
        $events = $learner->timeline;
        $last = $events->last();
        $placement = $events->reverse()->first(fn (CareerEvent $event): bool => $event->school_level !== null);

        return [
            'id' => $learner->id,
            'name' => $learner->family_name.', '.$learner->given_name,
            'born_on' => $learner->born_on->toDateString(),
            'active' => Learner::isActive($last),
            'placement' => Learner::isActive($last) ? $placement?->placementLabel() : null,
            'last_event' => $last !== null ? [
                'type_label' => $last->event_type->label(),
                'occurred_on' => $last->occurred_on->toDateString(),
            ] : null,
        ];
    }

    /** @return array<string, mixed> */
    private function eventProps(CareerEvent $event, bool $sensitive): array
    {
        return [
            'id' => $event->id,
            'event_type' => $event->event_type->value,
            'type_label' => $event->event_type->label(),
            'occurred_on' => $event->occurred_on->toDateString(),
            'school_year' => SchoolYear::format($event->school_year_start),
            'school_level' => $event->school_level?->value,
            'grade' => $event->grade,
            'placement' => $event->placementLabel(),
            'origin_school' => $event->origin_school,
            'destination_school' => $event->destination_school,
            'lock_version' => $event->lock_version,
        ] + ($sensitive ? [
            'division' => $event->division,
            // Anforderungsstufen (#124) als Kurztext, z. B. «Mathematik II, Englisch I»; leer ohne Niveaus
            'levels' => SchoolModel::describe($event->levels),
            'note' => $event->note,
        ] : []);
    }

    /** @return array<string, mixed> */
    private function options(): array
    {
        return [
            'types' => CareerEventType::options(),
            'levels' => SchoolLevel::options(),
            'divisions' => array_map(fn (Division $division): string => $division->value, Division::cases()),
        ];
    }
}
