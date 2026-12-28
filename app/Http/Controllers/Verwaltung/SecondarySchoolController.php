<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\AccountRights;
use App\Access\HouseScope;
use App\Http\Controllers\Controller;
use App\Models\CareerClassAssignment;
use App\Models\SecondaryClass;
use App\Models\SecondaryClassAssignment;
use App\Models\SecondaryHouseRule;
use App\Models\SecondarySchoolHouse;
use App\Models\SecondarySchoolHouseHead;
use App\Models\SecondarySchoolHouseImage;
use App\Models\TransitionRound;
use App\Models\User;
use App\Support\Organization;
use App\Transition\ClassAssignment\ClassAssignmentService;
use App\Transition\ClassAssignment\ClassAssignmentVariants;
use App\Transition\ClassAssignment\HouseForecast;
use App\Transition\ClassAssignment\HouseGaps;
use App\Transition\ClassAssignment\SecondarySchoolHouseHeads;
use App\Transition\NameKey;
use App\Transition\SchoolModel;
use EduKSX\Core\Eloquent\StaleModel;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Schulhäuser und Sek-Klassen je Einschulung (#31, K1, Entscheid F1): befristet, bis connect sie liefert (Ausnahme zu
 * KONZEPT-REGISTRY R6). Schulhäuser gelten dauerhaft je Schule, Klassen je Einschulung.
 *
 * - Seite und alle Änderungen nur mit class_assignments.write und placement_decisions.read_sensitive (Route, Auflage
 *   521); die Abteilung einer Klasse verrät die Abteilung der Kinder (Auflage 524).
 * - Schulhäuser und Schulleitungen nur mit class_assignments.manage_houses; eine Schulleitung bearbeitet hier nur die
 *   Klassen ihres Schulhauses (#439, H3).
 * - Schulhaus löschen: ohne Klassen endgültig, mit Klassen nur archivieren (keine neuen Kinder, bestehende Einteilungen
 *   bleiben). Klasse löschen nur ohne zugeteilte Kinder (Meldung mit Anzahl).
 * - «Aus letzter Einschulung übernehmen»: Klassen der letzten Einschulung mit Klassen, ohne Kinder; bestehende Namen
 *   werden übersprungen, Klassen archivierter Schulhäuser ebenso (mit Namen in der Meldung).
 * - Umbenennen führt die Abschrift in der Schullaufbahn übernommener Kinder in derselben Transaktion nach (Auflage 534).
 * - Kapazität je Klasse freiwillig (#710), Überbelegung sperrt nichts. Datenherkunft «manual» oder «connect».
 * - Hinweis am Feld: keine Abteilung im Klassennamen (Auflage 526). Sicherheitsprotokoll nur mit IDs (Auflage 532).
 */
class SecondarySchoolController extends Controller
{
    public const STALE = 'Die Angaben wurden inzwischen geändert. Bitte die Seite neu laden.';

    /** Feldhinweis Klassenbezeichnung (Auflage 526) */
    public const CLASS_NAME_HINT = 'Ohne Abteilung im Namen (z. B. «1a», nicht «1a Sek A»); die Abteilung der Klasse separat wählen.';

    public function index(Request $request, TransitionRound $round): Response
    {
        /** @var User $user */
        $user = $request->user();
        $manage = AccountRights::has($user, HouseScope::MANAGE);
        $own = HouseScope::classHouses($user);
        $visible = HouseScope::sight($user, 'class_assignments.write', 'placement_decisions.read_sensitive')->houses;
        $counts = SecondaryClassAssignment::query()->where('transition_round_id', $round->id)
            ->selectRaw('secondary_class_id, secondary_school_house_id, count(*) as n')
            ->groupBy('secondary_class_id', 'secondary_school_house_id')->toBase()->get();
        $byClass = [];
        $byHouse = [];
        foreach ($counts as $row) {
            if ($row->secondary_class_id !== null) {
                $byClass[$row->secondary_class_id] = (int) $row->n;
            }
            $byHouse[$row->secondary_school_house_id] = ($byHouse[$row->secondary_school_house_id] ?? 0) + (int) $row->n;
        }
        $classesInRounds = SecondaryClass::query()->selectRaw('secondary_school_house_id, count(*) as n')->groupBy('secondary_school_house_id')
            ->toBase()->pluck('n', 'secondary_school_house_id');
        $housesWithChildren = SecondaryClassAssignment::query()->distinct()->toBase()->pluck('secondary_school_house_id')->flip();
        $housesInCareer = CareerClassAssignment::query()->whereNotNull('secondary_school_house_id')->distinct()->toBase()->pluck('secondary_school_house_id')->flip();
        $housesWithRules = SecondaryHouseRule::query()->distinct()->toBase()->pluck('secondary_school_house_id')->flip();

        $houses = SecondarySchoolHouse::query()->ordered()->get();
        $images = SecondarySchoolHouseImage::urls();
        // Schulleitung je Schulhaus (#221): nur Konten mit Rolle Schulleitung, gesperrte bzw. ohne Rolle markiert
        $candidates = SecondarySchoolHouseHeads::candidates();
        $heads = SecondarySchoolHouseHead::query()->with('user')->get()->groupBy('secondary_school_house_id');
        $classes = SecondaryClass::query()->where('transition_round_id', $round->id)->ordered()->get()->groupBy('secondary_school_house_id');

        return Inertia::render('verwaltung/runden/sek-klassen', [
            'round' => ['id' => $round->id, 'name' => $round->name, 'lock_version' => $round->lock_version],
            'houses' => $houses->map(fn (SecondarySchoolHouse $house): array => [
                'id' => $house->id,
                'name' => $house->name,
                'archived' => $house->archived_at !== null,
                'source' => self::source($house),
                'color' => $house->color ?? SecondarySchoolHouse::COLORS[0],
                // eigenes Bild (#720); null = Zeichnung in der Standortfarbe
                'image_url' => $images[$house->id] ?? null,
                'lock_version' => $house->lock_version,
                'assigned' => $byHouse[$house->id] ?? 0,
                // Klassen, eingeteilte Kinder, Schullaufbahn oder Regeln in allen Einschulungen: nur archivieren (gleich wie destroyHouse)
                'in_use' => (int) ($classesInRounds[$house->id] ?? 0) > 0 || $housesWithChildren->has($house->id) || $housesWithRules->has($house->id) || $housesInCareer->has($house->id),
                'can_edit_classes' => $own === null || in_array($house->id, $own, true),
                'heads' => $heads->get($house->id, collect())->map(fn (SecondarySchoolHouseHead $head): array => [
                    'id' => $head->user_id,
                    'name' => $head->user->name,
                    // Rolle entzogen oder gesperrt: zählt nicht für die Weiterleitung (Auflage 702)
                    'active' => $candidates->contains('id', $head->user_id),
                    // Zuordnung seit, für die jährliche Überprüfung (R9); Rolle aus EduKSX-Ident ist hier nicht prüfbar (R10)
                    'since' => $head->created_at?->toDateString(),
                    'ident' => AccountRights::managedInIdent($head->user),
                ])->sortBy('name')->values()->all(),
                'classes' => $classes->get($house->id, collect())->map(fn (SecondaryClass $class): array => [
                    'id' => $class->id,
                    'name' => $class->name,
                    'division' => $class->division,
                    'teacher_name' => $class->teacher_name,
                    'source' => self::source($class),
                    // eigener Wert und geltende Plätze (ohne eigenen Wert die Klassengrösse der Abteilung, #709)
                    'capacity' => $class->capacity,
                    'seats' => $class->seats($round->planned_class_sizes),
                    'lock_version' => $class->lock_version,
                    // Klassen anderer Schulhäuser: Zahl nur je Schulhaus (#439)
                    'assigned' => $visible === null || in_array($house->id, $visible, true) ? ($byClass[$class->id] ?? 0) : null,
                ])->values()->all(),
            ])->values()->all(),
            'divisions' => SchoolModel::fromRound($round)->divisionValues(),
            // auch Abteilungen übernommener Klassen, gleich wie bei den Schulhausregeln (#709)
            'size_divisions' => HouseForecast::divisions($round, HouseForecast::classes($round)),
            'class_sizes' => (object) ($round->planned_class_sizes ?? []),
            'previous_round' => $this->previousRound($round)?->only(['id', 'name']),
            'class_name_hint' => self::CLASS_NAME_HINT,
            'can_manage' => $manage,
            'head_candidates' => $manage ? $candidates->map(fn (User $candidate): array => ['id' => $candidate->id, 'name' => $candidate->name, 'self' => $candidate->id === $user->id])->values()->all() : [],
            // Kinder ohne Schulhaus, Primarschulhäuser ohne Regel, Schulleitungen ohne Schulhaus (#439 R7, R12)
            'gaps' => $manage ? HouseGaps::of($round, $candidates) : null,
        ]);
    }

    /** Schulleitung des Schulhauses festlegen (#221): ersetzt die bisherige Zuordnung. */
    public function heads(Request $request, SecondarySchoolHouse $house, SecondarySchoolHouseHeads $heads): RedirectResponse
    {
        $data = $request->validate([
            'user_ids' => ['present', 'array', 'max:20'],
            'user_ids.*' => ['uuid', 'distinct'],
        ]);
        /** @var list<string> $ids */
        $ids = array_values($data['user_ids']);
        /** @var User $actor */
        $actor = $request->user();
        $heads->assign($house, $ids, $actor);

        return back()->with('status', 'Schulleitung gespeichert.');
    }

    public function storeHouse(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => $this->houseNameRules()]);
        $house = new SecondarySchoolHouse;
        $house->forceFill(['name' => (string) $data['name'], 'sort_order' => $this->nextHouseOrder()]);
        $this->saveUnique($house, 'name', 'Dieses Schulhaus gibt es schon.');
        SecurityLog::record('class_assignment.house_created', Organization::id(), ['house_id' => $house->id]);

        return back()->with('status', 'Schulhaus angelegt.');
    }

    public function updateHouse(Request $request, SecondarySchoolHouse $house): RedirectResponse
    {
        $data = $request->validate(['name' => $this->houseNameRules(), 'lock_version' => ['required', 'integer', 'min:0']]);
        $this->guarded(fn () => DB::transaction(function () use ($house, $data): void {
            $house->assertLockVersion($data['lock_version']);
            $house->forceFill(['name' => (string) $data['name']]);
            $this->saveUnique($house, 'name', 'Dieses Schulhaus gibt es schon.');
            // Abschrift in der Schullaufbahn übernommener Kinder nachführen (gleiche Transaktion)
            ClassAssignmentService::renameCareer($house);
        }));
        SecurityLog::record('class_assignment.house_updated', Organization::id(), ['house_id' => $house->id]);

        return back()->with('status', 'Schulhaus umbenannt.');
    }

    /** Ohne Klassen löschen, mit Klassen archivieren (bleibt in bestehenden Einschulungen sichtbar). */
    public function destroyHouse(Request $request, SecondarySchoolHouse $house): RedirectResponse
    {
        $data = $request->validate(['lock_version' => ['required', 'integer', 'min:0']]);
        $archived = false;
        $classes = 0;
        $children = 0;
        $rules = 0;
        $people = 0;
        $gone = [];
        $this->guarded(function () use ($house, $data, &$archived, &$classes, &$children, &$rules, &$people, &$gone): void {
            DB::transaction(function () use ($house, $data, &$archived, &$classes, &$children, &$rules, &$people, &$gone): void {
                /** @var SecondarySchoolHouse $fresh */
                $fresh = SecondarySchoolHouse::query()->whereKey($house->id)->lockForUpdate()->firstOrFail();
                $fresh->assertLockVersion($data['lock_version']);
                $classes = SecondaryClass::query()->where('secondary_school_house_id', $fresh->id)->count();
                $children = SecondaryClassAssignment::query()->where('secondary_school_house_id', $fresh->id)->count();
                // mit Regeln bestimmt das Schulhaus, wer Kinder sieht: gelöscht sähen es alle Schulleitungen (Auflage 1553)
                $rules = SecondaryHouseRule::query()->where('secondary_school_house_id', $fresh->id)->count();
                // ebenso die Zeiträume der Schullaufbahn (Auflage 1553)
                $people = CareerClassAssignment::query()->where('secondary_school_house_id', $fresh->id)->distinct()->count('learner_id');
                if ($classes > 0 || $children > 0 || $rules > 0 || $people > 0) {
                    $fresh->forceFill(['archived_at' => now()])->save();
                    $archived = true;
                } else {
                    ClassAssignmentVariants::removePlaces('secondary_school_house_id', $fresh->id);
                    // Schulleitungen gehen mit dem Schulhaus: vorher festhalten (Auflage 1556)
                    $gone = [
                        'removed' => SecondarySchoolHouseHead::query()->where('secondary_school_house_id', $fresh->id)->pluck('user_id')->all(),
                    ];
                    $fresh->delete();
                }
            });
        });
        SecurityLog::record($archived ? 'class_assignment.house_archived' : 'class_assignment.house_deleted', Organization::id(), ['house_id' => $house->id] + $gone);

        return back()->with('status', $archived
            ? 'Schulhaus archiviert statt gelöscht: Es hat '.($classes === 1 ? '1 Klasse' : $classes.' Klassen')
                .', '.($children === 1 ? '1 eingeteiltes Kind' : $children.' eingeteilte Kinder').' und '.($rules === 1 ? '1 Schulhausregel' : $rules.' Schulhausregeln')
                .' (alle Einschulungen)'
                .($people > 0 ? '; dazu '.($people === 1 ? '1 Person' : $people.' Personen').' in der Schullaufbahn' : '')
                .'. Es nimmt keine neuen Kinder auf; bestehende Einteilungen bleiben.'
            : 'Schulhaus gelöscht.');
    }

    public function restoreHouse(Request $request, SecondarySchoolHouse $house): RedirectResponse
    {
        $data = $request->validate(['lock_version' => ['required', 'integer', 'min:0']]);
        $this->guarded(function () use ($house, $data): void {
            $house->assertLockVersion($data['lock_version']);
            $house->forceFill(['archived_at' => null])->save();
        });
        SecurityLog::record('class_assignment.house_restored', Organization::id(), ['house_id' => $house->id]);

        return back()->with('status', 'Schulhaus wieder aktiv.');
    }

    public function storeClass(Request $request, TransitionRound $round): RedirectResponse
    {
        $data = $request->validate($this->classRules($round) + [
            'house_id' => ['required', 'uuid'],
        ]);
        $house = SecondarySchoolHouse::query()->active()->find((string) $data['house_id']);
        if (! $house instanceof SecondarySchoolHouse) {
            throw ValidationException::withMessages(['house_id' => 'Bitte ein aktives Schulhaus wählen.']);
        }
        self::authorizeClass($request, $house->id);
        $class = new SecondaryClass;
        $class->forceFill([
            'transition_round_id' => $round->id,
            'secondary_school_house_id' => $house->id,
            'name' => (string) $data['name'],
            'division' => $data['division'] ?? null,
            'teacher_name' => self::teacherName($data),
            'capacity' => $data['capacity'] ?? null,
            'sort_order' => (int) SecondaryClass::query()->where('transition_round_id', $round->id)->where('secondary_school_house_id', $house->id)->count(),
        ]);
        $this->saveUnique($class, 'name', 'Diese Klasse gibt es in diesem Schulhaus schon.');
        SecurityLog::record('class_assignment.class_created', Organization::id(), ['round_id' => $round->id, 'class_id' => $class->id]);

        return back()->with('status', 'Klasse angelegt.');
    }

    public function updateClass(Request $request, SecondaryClass $class): RedirectResponse
    {
        self::authorizeClass($request, $class->secondary_school_house_id);
        $data = $request->validate($this->classRules($class->round) + ['lock_version' => ['required', 'integer', 'min:0']]);
        $this->guarded(fn () => DB::transaction(function () use ($class, $data): void {
            $class->assertLockVersion($data['lock_version']);
            $class->forceFill(['name' => (string) $data['name'], 'division' => $data['division'] ?? null, 'teacher_name' => self::teacherName($data), 'capacity' => $data['capacity'] ?? null]);
            $this->saveUnique($class, 'name', 'Diese Klasse gibt es in diesem Schulhaus schon.');
            // Abschrift in der Schullaufbahn übernommener Kinder nachführen (gleiche Transaktion)
            ClassAssignmentService::renameCareer($class->house, $class);
        }));
        SecurityLog::record('class_assignment.class_updated', Organization::id(), ['round_id' => $class->transition_round_id, 'class_id' => $class->id]);

        return back()->with('status', 'Klasse geändert.');
    }

    public function destroyClass(Request $request, SecondaryClass $class): RedirectResponse
    {
        self::authorizeClass($request, $class->secondary_school_house_id);
        $data = $request->validate(['lock_version' => ['required', 'integer', 'min:0']]);
        $drafts = 0;
        $this->guarded(function () use ($class, $data, &$drafts): void {
            DB::transaction(function () use ($class, $data, &$drafts): void {
                /** @var SecondaryClass $fresh */
                $fresh = SecondaryClass::query()->whereKey($class->id)->lockForUpdate()->firstOrFail();
                $fresh->assertLockVersion($data['lock_version']);
                $assigned = SecondaryClassAssignment::query()->where('transition_round_id', $fresh->transition_round_id)
                    ->where('secondary_class_id', $fresh->id)->count();
                if ($assigned > 0) {
                    throw ValidationException::withMessages(['class' => $assigned === 1
                        ? 'Der Klasse ist 1 Kind zugeteilt. Bitte das Kind zuerst umteilen.'
                        : 'Der Klasse sind '.$assigned.' Kinder zugeteilt. Bitte die Kinder zuerst umteilen.']);
                }
                $drafts = ClassAssignmentVariants::removePlaces('secondary_class_id', $fresh->id);
                $fresh->delete();
            });
        });
        SecurityLog::record('class_assignment.class_deleted', Organization::id(), ['round_id' => $class->transition_round_id, 'class_id' => $class->id]);

        return back()->with('status', 'Klasse gelöscht.'.($drafts > 0 ? ' Wer in einer Variante der Klasseneinteilung dort eingeteilt war, ist es in der Variante nicht mehr.' : ''));
    }

    /** Klassen der letzten Einschulung übernehmen (K1.5): Namen, Abteilung, Kapazität, Reihenfolge; ohne Kinder und ohne Klassenlehrperson. */
    public function copyFromPrevious(TransitionRound $round): RedirectResponse
    {
        $previous = $this->previousRound($round);
        if ($previous === null) {
            throw ValidationException::withMessages(['copy' => 'Keine frühere Einschulung mit Klassen gefunden.']);
        }
        $created = 0;
        $skippedArchived = [];
        try {
            DB::transaction(function () use ($round, $previous, &$created, &$skippedArchived): void {
                $existing = SecondaryClass::query()->where('transition_round_id', $round->id)->get()
                    ->map(fn (SecondaryClass $c): string => $c->secondary_school_house_id.'|'.$c->name_key)->flip();
                $houses = SecondarySchoolHouse::query()->get()->keyBy('id');
                foreach (SecondaryClass::query()->where('transition_round_id', $previous->id)->ordered()->get() as $source) {
                    $house = $houses->get($source->secondary_school_house_id);
                    if (! $house instanceof SecondarySchoolHouse) {
                        continue;
                    }
                    if ($house->archived_at !== null) {
                        $skippedArchived[$house->id] = $house->name;

                        continue;
                    }
                    if ($existing->has($source->secondary_school_house_id.'|'.mb_substr(NameKey::normalize($source->name), 0, SecondaryClass::MAX_NAME))) {
                        continue;
                    }
                    $class = new SecondaryClass;
                    $class->forceFill([
                        'transition_round_id' => $round->id,
                        'secondary_school_house_id' => $source->secondary_school_house_id,
                        'name' => $source->name,
                        'division' => $source->division,
                        'capacity' => $source->capacity,
                        'sort_order' => $source->sort_order,
                    ])->save();
                    $created++;
                }
            });
        } catch (UniqueConstraintViolationException) {
            // gleichzeitig angelegt oder übernommen: nichts übernommen (Transaktion zurückgerollt)
            throw ValidationException::withMessages(['copy' => 'Die Klassen wurden inzwischen geändert. Bitte die Seite neu laden und erneut übernehmen.']);
        }
        SecurityLog::record('class_assignment.classes_copied', Organization::id(), ['round_id' => $round->id, 'source_round_id' => $previous->id, 'count' => $created]);

        $message = $created === 1 ? '1 Klasse übernommen.' : $created.' Klassen übernommen.';
        if ($skippedArchived !== []) {
            $names = array_values($skippedArchived);
            sort($names);
            $message .= ' Nicht übernommen (archiviert): '.implode(', ', $names).'.';
        }

        return back()->with('status', $message);
    }

    private static function authorizeClass(Request $request, string $houseId): void
    {
        /** @var User $user */
        $user = $request->user();
        HouseScope::authorizeClass($user, $houseId);
    }

    /** Letzte andere Einschulung mit Klassen (früheres Schuljahr bzw. früher angelegt). */
    private function previousRound(TransitionRound $round): ?TransitionRound
    {
        return TransitionRound::query()->whereKeyNot($round->id)
            ->whereHas('secondaryClasses')
            ->where(fn ($q) => $q->where('school_year_start', '<', $round->school_year_start)
                ->orWhere(fn ($q) => $q->where('school_year_start', $round->school_year_start)->where('created_at', '<', $round->created_at)))
            ->orderByDesc('school_year_start')->orderByDesc('created_at')->first();
    }

    /** @return list<mixed> */
    private function houseNameRules(): array
    {
        return ['required', 'string', 'max:'.SecondarySchoolHouse::MAX_NAME, 'not_regex:/^\s*$/'];
    }

    /** @return array<string, list<mixed>> */
    private function classRules(TransitionRound $round): array
    {
        return [
            'name' => ['required', 'string', 'max:'.SecondaryClass::MAX_NAME, 'not_regex:/^\s*$/'],
            'division' => ['nullable', Rule::in(SchoolModel::fromRound($round)->divisionValues())],
            'teacher_name' => ['nullable', 'string', 'max:'.SecondaryClass::MAX_TEACHER_NAME],
            'capacity' => ['nullable', 'integer', 'between:1,'.SecondaryClass::MAX_CAPACITY],
        ];
    }

    /**
     * Datenherkunft (#710): Einen Verweis auf die Plattform (`platform_id`) gibt es erst mit der Synchronisation aus
     * connect, bis dahin ist alles von Hand erfasst.
     */
    private static function source(SecondarySchoolHouse|SecondaryClass $model): string
    {
        return $model->platform_id !== null ? 'connect' : 'manual';
    }

    /** @param  array<string, mixed>  $data */
    private static function teacherName(array $data): ?string
    {
        $name = trim((string) ($data['teacher_name'] ?? ''));

        return $name !== '' ? $name : null;
    }

    private function nextHouseOrder(): int
    {
        return (int) SecondarySchoolHouse::query()->max('sort_order') + 1;
    }

    /** Speichern; doppelter Name (UNIQUE name_key) als Hinweis am Feld. */
    private function saveUnique(SecondarySchoolHouse|SecondaryClass $model, string $field, string $message): void
    {
        try {
            DB::transaction(fn () => $model->save());
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }

    private function guarded(callable $write): void
    {
        try {
            $write();
        } catch (StaleModel) {
            throw ValidationException::withMessages(['lock_version' => self::STALE]);
        }
    }
}
