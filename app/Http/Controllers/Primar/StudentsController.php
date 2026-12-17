<?php

namespace App\Http\Controllers\Primar;

use App\Http\Controllers\Controller;
use App\Models\MunicipalityDelivery;
use App\Models\ParentAccess;
use App\Models\SendingSchool;
use App\Models\TransitionClass;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\TransitionStudentDetail;
use App\Models\User;
use App\Transition\Bista;
use App\Transition\Delivery\MunicipalityDeliveries;
use App\Transition\Form\TransitionFormService;
use App\Transition\Import\CodeLists;
use App\Transition\Import\ImportFields;
use App\Transition\Manual\ManualEntry;
use App\Transition\Manual\StudentInput;
use App\Transition\NameKey;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\RelationshipType;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Data\SocialSecurityNumber;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Kinder der eigenen Gemeinde nach dem Hochladen (#159 Teil B, Paket I2): Liste mit Klasse und BISTA-Ampel, Kinder
 * «ohne Klasse» einer Klasse zuteilen (Mehrfachauswahl), fehlende BISTA-Angaben nachtragen und die Lieferung
 * abschliessen. Gemeinde und Lieferauftrag kommen aus dem Konto (MunicipalityDeliveries::openFor), sonst 404
 * (Auflage 250). Angezeigt werden nur Name, Vorname, Klasse und welche BISTA-Felder fehlen – nie vorhandene Werte der
 * Kategorien K2, K3 und K5 (Auflage 460). Sicherheitsereignisse nur mit IDs, Anzahl und Feldnamen (Auflage 461).
 *
 * Von Hand (#180): Kind erfassen, ändern und löschen auf einer eigenen Seite je Kind (Entscheid D1). Ausnahme zu
 * Auflage 460 (Entscheid D2, Auflage 503): Die Seite eines einzelnen Kindes zeigt vor dem Abschluss die gelieferten
 * Angaben K1/K2 und die Erziehungsberechtigten – nie in der Liste, nie K3/K5, Geschlecht oder ISR; das Öffnen wird
 * protokolliert. Ändern setzt nur die Felder des Formulars; AHV-Nummer, Geschlecht und ISR bleiben (Entscheid D3).
 */
class StudentsController extends Controller
{
    public const CLASS_LOCKED = 'Die Klasse ändert die Sekundarschule, weil die Einladung schon versendet ist.';

    /** Person mit Vermerk «kein Elternzugang» lässt sich nicht ersatzlos entfernen (#350, Auflage 755) */
    public const NO_ACCESS_LOCKED = 'Bei dieser Person ist «kein Elternzugang» vermerkt. Entfernen kann sie nur die Schulverwaltung der Sekundarschule, nachdem sie den Vermerk aufgehoben hat.';

    public function __construct(private readonly ManualEntry $entry, private readonly ParentAccessService $parentAccess) {}

    public function index(Request $request, TransitionRound $round): Response
    {
        $user = $this->user($request);
        $delivery = $this->delivery($user, $round);
        $students = $this->students($delivery)->with('transitionClass.school')
            ->orderBy('family_name')->orderBy('given_name')->get();
        $classes = TransitionClass::query()->where('transition_round_id', $round->id)
            ->where('sending_municipality_id', $delivery->sending_municipality_id)->with('school')->get()
            ->sortBy(fn (TransitionClass $class): string => $class->school->name.' '.$class->name)->values();
        $schools = SendingSchool::query()->where('sending_municipality_id', $delivery->sending_municipality_id)
            ->orderBy('name')->get(['id', 'name']);
        $missing = MunicipalityDeliveries::bistaIncomplete($delivery);

        // Leseprotokoll (Auflage 461): nur IDs und Anzahl
        SecurityLog::record('delivery.students_read', $round->organization_id, [
            'delivery_id' => $delivery->id, 'students' => $students->count(),
        ], actor: new Actor('user', $user->id));

        return Inertia::render('primar/kinder', [
            'round' => ['id' => $round->id, 'name' => $round->name],
            'municipality' => $delivery->municipality->name,
            'delivery' => [
                'delivered_on' => $delivery->delivered_at?->toDateString(),
                'completed_on' => $delivery->completed_at?->toDateString(),
                'bista_incomplete' => $missing,
                'can_complete' => $delivery->delivered_at !== null && $delivery->completed_at === null && $missing === 0,
                'editable' => ManualEntry::editable($delivery),
            ],
            'students' => $students->map(fn (TransitionStudent $student): array => [
                'id' => $student->id,
                'family_name' => $student->family_name,
                'given_name' => $student->given_name,
                'class_id' => $student->transition_class_id,
                'class_locked' => ! self::classChangeable($student),
                'class' => $student->className(),
                'school' => $student->schoolName(),
                'not_entering' => $student->isNotEntering(),
                'missing' => Bista::missing($student->bista_missing_mask),
            ])->values()->all(),
            'classes' => $classes->map(fn (TransitionClass $class): array => [
                'id' => $class->id, 'name' => $class->name, 'school' => $class->school->name,
            ])->all(),
            'schools' => $schools->map(fn (SendingSchool $school): array => ['id' => $school->id, 'name' => $school->name])->values()->all(),
            'labels' => collect(Bista::BITS)->keys()->mapWithKeys(fn (string $key): array => [$key => ImportFields::label($key)])->all(),
        ]);
    }

    /**
     * Mehrere Kinder einer Klasse zuteilen: bestehende Klasse der Gemeinde oder neue Klasse in einem Schulhaus der
     * Gemeinde (bestehend oder neu). Gleicher Name (normalisiert) = bestehende Klasse bzw. bestehendes Schulhaus.
     */
    public function assign(Request $request, TransitionRound $round): RedirectResponse
    {
        $user = $this->user($request);
        $delivery = $this->delivery($user, $round);
        $data = $request->validate([
            'student_ids' => ['required', 'array', 'min:1', 'max:2000'],
            'student_ids.*' => ['string', 'uuid'],
            'class_id' => ['nullable', 'string', 'uuid', 'required_without:class_name'],
            'class_name' => ['nullable', 'string', 'max:40', 'required_without:class_id'],
            'school_id' => ['nullable', 'string', 'uuid'],
            'school_name' => ['nullable', 'string', 'max:120'],
        ], [
            'student_ids.required' => 'Bitte mindestens ein Kind wählen.',
            'class_id.required_without' => 'Bitte eine Klasse wählen oder eine neue Klasse erfassen.',
            'class_name.required_without' => 'Bitte eine Klasse wählen oder eine neue Klasse erfassen.',
        ]);
        /** @var list<string> $ids */
        $ids = array_values(array_unique($data['student_ids']));
        // nur Kinder ohne Klasse; eine bestehende Zuteilung ändert die Sekundarschule
        $students = $this->students($delivery)->withoutClass()->whereIn('id', $ids)->get();
        if ($students->count() !== count($ids)) {
            abort(404);
        }

        $class = DB::transaction(function () use ($data, $delivery, $round, $students): TransitionClass {
            $class = $this->targetClass($data, $delivery, $round);
            foreach ($students as $student) {
                $student->transition_class_id = $class->id;
                $student->save();
            }

            return $class;
        });
        SecurityLog::record('delivery.students_assigned', $round->organization_id, [
            'delivery_id' => $delivery->id, 'class_id' => $class->id, 'students' => $students->count(),
        ], actor: new Actor('user', $user->id));

        return back()->with('status', sprintf('%d %s der Klasse %s zugeteilt.', $students->count(), $students->count() === 1 ? 'Kind' : 'Kinder', $class->name));
    }

    /**
     * Fehlende BISTA-Angaben eines Kindes nachtragen. Nur Felder, die heute fehlen, werden angenommen; vorhandene Werte
     * werden weder angezeigt noch überschrieben. Name, Vorname und Geburtsdatum sind nach dem Import immer vorhanden.
     */
    public function bista(Request $request, TransitionRound $round, TransitionStudent $student): RedirectResponse
    {
        $user = $this->user($request);
        $delivery = $this->delivery($user, $round);
        if (! $this->students($delivery)->whereKey($student->id)->exists()) {
            abort(404);
        }
        $missing = Bista::missing($student->bista_missing_mask);
        $data = $request->validate([
            'social_security_number' => ['nullable', 'string', 'max:20'],
            'gender' => ['nullable', Rule::in(['male', 'female'])],
            'nationality_code' => ['nullable', 'string', 'max:60'],
            'first_language_code' => ['nullable', 'string', 'max:60'],
            'isr' => ['nullable', Rule::in(['yes', 'no'])],
            'family_name' => ['nullable', 'string', 'max:60'],
            'given_name' => ['nullable', 'string', 'max:60'],
            'born_on' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $values = array_filter(
            array_intersect_key($data, array_flip($missing)),
            fn (mixed $value): bool => is_string($value) && trim($value) !== '',
        );
        if ($values === []) {
            throw ValidationException::withMessages(['bista' => 'Bitte mindestens eine fehlende Angabe erfassen.']);
        }

        $studentValues = [];
        $errors = [];
        foreach ($values as $field => $value) {
            $value = trim((string) $value);
            switch ($field) {
                case 'social_security_number':
                    // BISTA ergänzen: nur eine gültige Nummer zählt (Core, #161); Meldung ohne den Wert
                    $problem = SocialSecurityNumber::problem($value);
                    if ($problem !== null) {
                        $errors[$field] = (string) TransitionFormService::socialSecurityNumberMessage($problem);
                    } else {
                        $studentValues[$field] = (string) SocialSecurityNumber::format($value);
                    }
                    break;
                case 'nationality_code':
                    $code = CodeLists::country($value);
                    $code === null ? $errors[$field] = 'Land nicht erkannt. Bitte den Namen des Landes oder den zweistelligen Code (z. B. CH) erfassen.' : $studentValues[$field] = $code;
                    break;
                case 'first_language_code':
                    $code = CodeLists::language($value);
                    $code === null ? $errors[$field] = 'Sprache nicht erkannt. Bitte den Namen der Sprache oder den Code (z. B. de) erfassen.' : $studentValues[$field] = $code;
                    break;
                case 'born_on':
                    $studentValues[$field] = Carbon::createFromFormat('Y-m-d', $value)?->toDateString();
                    break;
                default:
                    $studentValues[$field] = $value;
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($student, $studentValues, $values): void {
            $details = array_intersect_key($values, array_flip(['gender', 'isr']));
            if ($details !== []) {
                $detail = TransitionStudentDetail::query()->firstOrNew(['transition_student_id' => $student->id]);
                $detail->fill($details)->save();
            }
            $plain = array_diff_key($studentValues, array_flip(['gender', 'isr']));
            $student->refresh();
            $student->forceFill($plain);
            // speichert auch ohne geänderte Spalte, damit die Ampel neu berechnet wird
            $student->isDirty() ? $student->save() : Bista::refresh($student->id);
        });
        SecurityLog::record('delivery.bista_completed', $round->organization_id, [
            'delivery_id' => $delivery->id, 'student_id' => $student->id, 'fields' => array_keys($values),
        ], actor: new Actor('user', $user->id));

        return back()->with('status', 'BISTA-Angaben gespeichert.');
    }

    /** Kind von Hand erfassen (#180): eigene Seite. */
    public function create(Request $request, TransitionRound $round): Response|RedirectResponse
    {
        $delivery = ManualEntry::delivery($this->user($request), $round);
        if (! ManualEntry::editable($delivery)) {
            return redirect()->route('primar.kinder', $round)->withErrors(['delivery' => ManualEntry::COMPLETED]);
        }

        return $this->page($round, $delivery, null);
    }

    public function store(Request $request, TransitionRound $round): RedirectResponse
    {
        $user = $this->user($request);
        $delivery = ManualEntry::delivery($user, $round);
        $input = StudentInput::validated($request, $round);
        // erstes Kind von Hand: Stand «geliefert» und Mitteilung an die Sek höchstens einmal (Auflage 512)
        $student = $this->entry->write($user, $delivery, function (MunicipalityDelivery $delivery) use ($input): TransitionStudent {
            StudentInput::assertNoDuplicate($delivery, $input['student']);
            $classId = $this->classId($delivery, $input['class_id']);
            $student = new TransitionStudent([
                'transition_round_id' => $delivery->transition_round_id,
                'sending_municipality_id' => $delivery->sending_municipality_id,
                'transition_class_id' => $classId,
            ] + $input['student']);
            $student->save();
            $this->saveGuardians($student, $input['guardians']);

            return $student;
        }, deliver: true);
        ManualEntry::log('student_created', $this->user($request), $delivery, [
            'student_id' => $student->id,
            'fields' => array_keys(array_filter($input['student'], fn (?string $v): bool => $v !== null)),
            'guardians' => count($input['guardians']),
        ]);

        return redirect()->route('primar.kinder', $round)->with('status', 'Kind erfasst.');
    }

    /** Seite eines Kindes mit den gelieferten Angaben K1/K2 (Entscheid D2, Auflage 503); das Öffnen wird protokolliert. */
    public function edit(Request $request, TransitionRound $round, string $student): Response|RedirectResponse
    {
        $user = $this->user($request);
        $delivery = ManualEntry::delivery($user, $round);
        $target = ManualEntry::students($delivery)->whereKey($student)->firstOrFail();
        if (! ManualEntry::editable($delivery)) {
            return redirect()->route('primar.kinder', $round)->withErrors(['delivery' => ManualEntry::COMPLETED]);
        }
        ManualEntry::log('student_read', $user, $delivery, ['student_id' => $target->id]);

        return $this->page($round, $delivery, $target);
    }

    public function update(Request $request, TransitionRound $round, string $student): RedirectResponse
    {
        $user = $this->user($request);
        $delivery = ManualEntry::delivery($user, $round);
        $target = ManualEntry::students($delivery)->whereKey($student)->firstOrFail();
        $input = StudentInput::validated($request, $round);
        $fields = $this->entry->write($user, $delivery, function (MunicipalityDelivery $delivery) use ($target, $input, $request): array {
            $fresh = ManualEntry::students($delivery)->whereKey($target->id)->lockForUpdate()->firstOrFail();
            $fresh->assertLockVersion($request->input('lock_version'));
            StudentInput::assertNoDuplicate($delivery, $input['student'], $fresh->id);
            $classId = $this->classId($delivery, $input['class_id']);
            // Klasse wechseln nur, solange die bisherige Klasse offen und ohne Einladung ist und beim Kind nichts begonnen
            // ist; sonst ändert die Sek die Zuteilung (#180)
            if ($classId !== $fresh->transition_class_id && ! self::classChangeable($fresh)) {
                throw ValidationException::withMessages(['class_id' => self::CLASS_LOCKED]);
            }
            // nur Felder des Formulars: AHV-Nummer, Geschlecht, ISR und weitere Angaben bleiben (Entscheid D3)
            $fresh->fill($input['student'] + ['transition_class_id' => $classId]);
            $fields = array_keys($fresh->getDirty());
            $fresh->save();
            if ($this->saveGuardians($fresh, $input['guardians'])) {
                $fields[] = 'guardians';
            }

            return $fields;
        });
        ManualEntry::log('student_updated', $user, $delivery, ['student_id' => $target->id, 'fields' => $fields]);

        return redirect()->route('primar.kinder', $round)->with('status', 'Angaben gespeichert.');
    }

    /**
     * Kind löschen, solange nichts begonnen ist (Auflage 508): kein Formular, kein Entscheid, keine Unterschrift, kein
     * Gespräch, kein Wunsch, keine Massnahme, Personalien nicht geprüft und nicht aus einem Import. Erziehungsberechtigte
     * und weitere Angaben werden mitgelöscht.
     */
    public function destroy(Request $request, TransitionRound $round, string $student): RedirectResponse
    {
        $user = $this->user($request);
        $delivery = ManualEntry::delivery($user, $round);
        $target = ManualEntry::students($delivery)->whereKey($student)->firstOrFail();
        $this->entry->write($user, $delivery, function (MunicipalityDelivery $delivery) use ($target): void {
            $fresh = ManualEntry::students($delivery)->whereKey($target->id)->lockForUpdate()->firstOrFail();
            if (! self::deletable($fresh)) {
                throw ValidationException::withMessages(['student' => 'Dieses Kind lässt sich nicht löschen: Es stammt aus der hochgeladenen Liste oder die Arbeit am Übertritt hat schon begonnen.']);
            }
            $fresh->guardians()->get()->each(fn (TransitionGuardian $guardian) => $guardian->delete());
            $fresh->details()->first()?->delete();
            $fresh->delete();
        });
        ManualEntry::log('student_deleted', $user, $delivery, ['student_id' => $target->id]);

        return redirect()->route('primar.kinder', $round)->with('status', 'Kind gelöscht.');
    }

    public static function deletable(TransitionStudent $student): bool
    {
        return $student->import_run_id === null && ! self::begun($student);
    }

    /** Hat die Arbeit am Übertritt begonnen (Formular, Entscheid, Unterschrift, Gespräch, Wunsch, Massnahme, Personalien geprüft)? */
    private static function begun(TransitionStudent $student): bool
    {
        return $student->personal_data_reviewed_at !== null
            || $student->form()->exists() || $student->placementDecisions()->exists()
            || $student->signatureRequests()->exists() || $student->secondTalkPlan()->exists()
            || $student->placementWishes()->exists() || $student->measures()->exists();
    }

    /**
     * Darf die Gemeinde die Klasse des Kindes wechseln? Ohne Klasse immer (wie «Klasse zuteilen» in der Liste); sonst nur
     * aus einer offenen Klasse ohne Einladung und nur, solange beim Kind nichts begonnen ist (gleiche Bedingungen wie
     * beim Löschen von Klasse bzw. Kind).
     */
    public static function classChangeable(TransitionStudent $student): bool
    {
        $class = $student->transition_class_id === null ? null : TransitionClass::query()->find($student->transition_class_id);

        return $class === null || (ManualEntry::classLocked($class) === null && ! self::begun($student));
    }

    private function page(TransitionRound $round, MunicipalityDelivery $delivery, ?TransitionStudent $student): Response
    {
        $classes = ManualEntry::classes($delivery)->with('school')->get()
            ->sortBy(fn (TransitionClass $class): string => $class->school->name.' '.$class->name)->values();
        $guardians = $student?->guardians()->get() ?? collect();

        return Inertia::render('primar/kind', [
            'round' => ['id' => $round->id, 'name' => $round->name],
            'municipality' => $delivery->municipality->name,
            'classes' => $classes->map(fn (TransitionClass $class): array => [
                'id' => $class->id, 'name' => $class->name, 'school' => $class->school->name,
            ])->all(),
            'student' => $student === null ? null : [
                'id' => $student->id,
                'lock_version' => $student->lock_version,
                'deletable' => self::deletable($student),
                'from_import' => $student->import_run_id !== null,
                'class_id' => $student->transition_class_id,
                'class_locked' => ! self::classChangeable($student),
                // K1/K2 nur auf dieser Seite (Auflage 503); nie AHV-Nummer, Geschlecht, ISR oder K5
                'values' => [
                    'family_name' => $student->family_name,
                    'given_name' => $student->given_name,
                    'born_on' => $student->born_on->toDateString(),
                    'external_ref' => $student->external_ref,
                    'nationality_code' => $student->nationality_code,
                    'first_language_code' => $student->first_language_code,
                    'street_address' => $student->street_address,
                    'postal_code' => $student->postal_code,
                    'locality' => $student->locality,
                    'phone' => $student->phone,
                ],
                'guardians' => $guardians->map(fn (TransitionGuardian $guardian): array => [
                    'relationship' => $guardian->relationship_type->value,
                    'last_name' => $guardian->last_name,
                    'first_name' => $guardian->first_name,
                    'email' => $guardian->email,
                    'mobile_phone' => $guardian->mobile_phone,
                ])->values()->all(),
            ],
            'relationships' => collect(RelationshipType::cases())->map(fn (RelationshipType $type): array => [
                'value' => $type->value, 'label' => $type->label(),
            ])->all(),
            'labels' => collect(StudentInput::STUDENT_FIELDS)->mapWithKeys(fn (string $key): array => [$key => ImportFields::label($key)])->all(),
        ]);
    }

    /** Klasse der Gemeinde in dieser Einschulung (sonst Fehler am Feld); leer = «ohne Klasse». */
    private function classId(MunicipalityDelivery $delivery, ?string $classId): ?string
    {
        if ($classId === null) {
            return null;
        }
        if (! ManualEntry::classes($delivery)->whereKey($classId)->exists()) {
            throw ValidationException::withMessages(['class_id' => 'Diese Klasse gibt es in Ihrer Gemeinde nicht.']);
        }

        return $classId;
    }

    /**
     * Erziehungsberechtigte je Position (1, 2) setzen. Dieselbe Person (Name und Vorname gleich) wird geändert, damit
     * die weiteren Angaben aus der Liste bleiben; eine andere Person ersetzt die bisherige: zuerst löschen, dann anlegen
     * (Eindeutigkeit Kind + Position). Gibt zurück, ob sich etwas geändert hat.
     *
     * Vermerk «kein Elternzugang» (Auflage 755, #350): Der Zugang hängt an der Person und fiele beim Neuanlegen weg.
     * Der Vermerk geht darum auf die neu angelegte Person über (gleicher Name an anderer Position oder geänderter Name
     * an derselben Position); eine Person mit Vermerk ersatzlos zu entfernen ist gesperrt. Aufheben kann den Vermerk
     * nur die Schulverwaltung der Sekundarschule (`parent_access.write`).
     *
     * @param  array<int, array<string, string|null>>  $guardians
     */
    private function saveGuardians(TransitionStudent $student, array $guardians): bool
    {
        $changed = false;
        $existing = $student->guardians()->get()->keyBy('position');
        // ohne Lücke: die zweite Person rückt auf Position 1, wenn die erste fehlt
        $byPosition = [];
        foreach (array_values($guardians) as $index => $values) {
            $byPosition[$index + 1] = $values;
        }
        $name = fn (?string $last, ?string $first): string => mb_strtolower(trim((string) $last))."\n".mb_strtolower(trim((string) $first));
        // Vermerke der bisherigen Personen: je Person und je Name (für das Aufrücken von Position 2 auf 1)
        $marked = ParentAccess::query()->whereIn('transition_guardian_id', $existing->pluck('id'))
            ->whereNotNull('no_access_at')->get()->keyBy('transition_guardian_id');
        $markedByName = [];
        $existingNames = [];
        foreach ($existing as $guardian) {
            $existingNames[] = $name($guardian->last_name, $guardian->first_name);
            if ($marked->has($guardian->id)) {
                $markedByName[$name($guardian->last_name, $guardian->first_name)] = $marked->get($guardian->id)->no_access_at;
            }
        }
        $newNames = array_map(fn (array $values): string => $name($values['last_name'] ?? null, $values['first_name'] ?? null), $byPosition);
        foreach ($existing as $position => $guardian) {
            // ersatzlos entfernt: Position bleibt leer und der Name kommt in der Eingabe nicht mehr vor
            if ($marked->has($guardian->id) && ! isset($byPosition[$position]) && ! in_array($name($guardian->last_name, $guardian->first_name), $newNames, true)) {
                throw ValidationException::withMessages(['guardians' => self::NO_ACCESS_LOCKED]);
            }
        }
        foreach ([1, 2] as $position) {
            /** @var TransitionGuardian|null $current */
            $current = $existing->get($position);
            $values = $byPosition[$position] ?? null;
            if ($values === null) {
                if ($current !== null) {
                    $current->delete();
                    $changed = true;
                }

                continue;
            }
            $attributes = [
                'relationship_type' => $values['relationship'] ?? RelationshipType::Guardian->value,
                'last_name' => $values['last_name'],
                'first_name' => $values['first_name'],
                'email' => $values['email'],
                'mobile_phone' => $values['mobile_phone'],
            ];
            if ($current !== null && mb_strtolower($current->last_name) === mb_strtolower((string) $values['last_name'])
                && mb_strtolower((string) $current->first_name) === mb_strtolower((string) $values['first_name'])) {
                $current->fill($attributes);
                if ($current->isDirty()) {
                    $current->save();
                    $changed = true;
                }

                continue;
            }
            $key = $name($values['last_name'], $values['first_name']);
            // derselbe Name an anderer Position behält seinen Vermerk; ein neuer Name übernimmt den der ersetzten Person
            $since = $markedByName[$key]
                ?? ($current !== null && ! in_array($key, $existingNames, true)
                    && ! in_array($name($current->last_name, $current->first_name), $newNames, true)
                    ? $marked->get($current->id)?->no_access_at : null);
            if ($current !== null) {
                $current->delete();
            }
            $created = TransitionGuardian::query()->create($attributes + ['transition_student_id' => $student->id, 'position' => $position]);
            if ($since !== null) {
                $this->parentAccess->keepNoAccess($created, $since);
            }
            $changed = true;
        }

        return $changed;
    }

    public function complete(Request $request, TransitionRound $round, MunicipalityDeliveries $deliveries): RedirectResponse
    {
        $user = $this->user($request);
        $deliveries->complete($user, $this->delivery($user, $round));

        return redirect()->route('primar.index')->with('status', 'Lieferung abgeschlossen. Die Sekundarschule sieht den Stand.');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function targetClass(array $data, MunicipalityDelivery $delivery, TransitionRound $round): TransitionClass
    {
        $classId = $data['class_id'] ?? null;
        if (is_string($classId)) {
            $class = TransitionClass::query()->where('transition_round_id', $round->id)
                ->where('sending_municipality_id', $delivery->sending_municipality_id)->whereKey($classId)->first();
            if (! $class instanceof TransitionClass) {
                throw ValidationException::withMessages(['class_id' => 'Diese Klasse gibt es in Ihrer Gemeinde nicht.']);
            }

            return $class;
        }

        $school = null;
        $schoolId = $data['school_id'] ?? null;
        $schoolName = trim((string) ($data['school_name'] ?? ''));
        if (is_string($schoolId)) {
            $school = SendingSchool::query()->where('sending_municipality_id', $delivery->sending_municipality_id)
                ->whereKey($schoolId)->first();
        } elseif ($schoolName !== '') {
            $school = SendingSchool::query()->where('sending_municipality_id', $delivery->sending_municipality_id)
                ->where('name_key', NameKey::normalize($schoolName))->first()
                ?? SendingSchool::query()->create(['sending_municipality_id' => $delivery->sending_municipality_id, 'name' => $schoolName]);
        }
        if (! $school instanceof SendingSchool) {
            throw ValidationException::withMessages(['school_id' => 'Bitte ein Schulhaus Ihrer Gemeinde wählen oder erfassen.']);
        }
        $className = trim((string) $data['class_name']);

        return TransitionClass::query()->where('transition_round_id', $round->id)->where('sending_school_id', $school->id)
            ->where('name_key', NameKey::normalize($className))->first()
            ?? TransitionClass::query()->create([
                'transition_round_id' => $round->id, 'sending_school_id' => $school->id, 'name' => $className,
            ]);
    }

    /** @return Builder<TransitionStudent> Kinder der Gemeinde in dieser Einschulung */
    private function students(MunicipalityDelivery $delivery): Builder
    {
        return TransitionStudent::query()->where('transition_round_id', $delivery->transition_round_id)
            ->where('sending_municipality_id', $delivery->sending_municipality_id);
    }

    /** Lieferauftrag der eigenen Gemeinde (sonst 404, Auflage 250); vor dem Hochladen ist die Liste der Kinder leer. */
    private function delivery(User $user, TransitionRound $round): MunicipalityDelivery
    {
        $delivery = MunicipalityDeliveries::openFor($user, $round);
        if ($delivery === null) {
            abort(404);
        }

        return $delivery;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }
}
