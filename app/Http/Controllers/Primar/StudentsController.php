<?php

namespace App\Http\Controllers\Primar;

use App\Approvals\RealDataGate;
use App\Http\Controllers\Controller;
use App\Models\MunicipalityDelivery;
use App\Models\ParentAccess;
use App\Models\SendingSchool;
use App\Models\SendingSchoolHead;
use App\Models\TransitionClass;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\TransitionStudentDetail;
use App\Models\User;
use App\Support\HashKey;
use App\Transition\Access\TransitionCodes;
use App\Transition\Bista;
use App\Transition\Delivery\DeliveredState;
use App\Transition\Delivery\DeliveryFields;
use App\Transition\Delivery\MunicipalityDeliveries;
use App\Transition\Delivery\PrimaryDeliveryState;
use App\Transition\Form\FormReviewService;
use App\Transition\Form\TransitionFormService;
use App\Transition\GuardianAuthority;
use App\Transition\GuardianTwins;
use App\Transition\Handover\HandoverConsent;
use App\Transition\Import\CodeLists;
use App\Transition\Import\ImportFields;
use App\Transition\Manual\ManualEntry;
use App\Transition\Manual\StudentInput;
use App\Transition\NameKey;
use App\Transition\Parents\AddressRelease;
use App\Transition\Parents\Details\DetailRights;
use App\Transition\RelationshipType;
use App\Transition\SocialSecurityNumberNotes;
use App\Transition\SocialSecurityNumbers;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Data\SocialSecurityNumber;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Kinder der eigenen Gemeinde nach dem Hochladen (#159 Teil B, Paket I2): Liste mit Klasse und BISTA-Ampel, Kinder
 * «ohne Klasse» einer Klasse zuteilen (Mehrfachauswahl), fehlende BISTA-Angaben nachtragen und die Lieferung
 * abschliessen. Gemeinde und Lieferauftrag kommen aus dem Konto (MunicipalityDeliveries::openFor), sonst 404
 * (Auflage 250). Angezeigt werden nur Name, Vorname, Klasse und welche BISTA-Felder fehlen – nie vorhandene Werte der
 * Kategorien K2, K3 und K5 (Auflage 460). Eine erfasste, aber ungültige AHV-Nummer gilt als fehlend und heisst «ungültig»
 * (#904, Auflage 2262). Sicherheitsereignisse nur mit IDs, Anzahl und Feldnamen (Auflage 461).
 *
 * Von Hand (#180): Kind erfassen, ändern und löschen auf einer eigenen Seite je Kind (Entscheid D1). Ausnahme zu
 * Auflage 460 (Entscheid D2, Auflage 503): Die Seite eines einzelnen Kindes zeigt vor dem Abschluss die gelieferten
 * Angaben K1/K2 und die Erziehungsberechtigten – nie in der Liste, nie K3/K5, Geschlecht oder ISR; das Öffnen wird
 * protokolliert. Ändern setzt nur die Felder des Formulars; AHV-Nummer, Geschlecht und ISR bleiben (Entscheid D3).
 */
class StudentsController extends Controller
{
    public const CLASS_LOCKED = 'Die Klasse ändert die Sekundarschule, weil die Einladung schon versendet ist.';

    /**
     * Person mit Vermerk «kein Elternzugang» (#350, Auflage 755): Name, Position und Entfernen sind für die Primar
     * gesperrt. Die Meldung nennt den Vermerk bewusst nicht (die Primar sieht ihn sonst nirgends).
     */
    public const GUARDIAN_LOCKED = 'Diese erziehungsberechtigte Person kann nur die Schulverwaltung der Sekundarschule ändern oder entfernen. E-Mail-Adresse und Mobilnummer lassen sich hier weiterhin anpassen.';

    /** Person mit Kontaktangaben von anderer Seite (RS9): Die Gemeinde sieht sie nicht und kann die Person nicht ersetzen. */
    public const GUARDIAN_COMPLETED = 'Name und Position dieser Person kann nur die Sekundarschule ändern.';

    /** Gespeicherte Einschränkung (#877, #937, Auflage 2238): lockern oder entfernen nur die Verwaltung der Sekundarschule. */
    public const GUARDIAN_RESTRICTED = 'Diese Person ist als nicht oder nur informationsberechtigt erfasst. Das aufheben, den Namen ändern oder die Person entfernen kann nur die Schulverwaltung der Sekundarschule. Steht sie an zweiter Stelle, bleibt auch Person 1 bestehen.';

    public const STUDENT_LOCKED = 'Dieses Kind kann nur die Schulverwaltung der Sekundarschule löschen.';

    public function __construct(private readonly ManualEntry $entry) {}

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

        $fixed = ManualEntry::fixed($delivery);

        return Inertia::render('primar/kinder', [
            'round' => ['id' => $round->id, 'name' => $round->name],
            'municipality' => $delivery->municipality->name,
            'delivery' => [
                'state' => PrimaryDeliveryState::of($delivery, $missing)->value,
                'due_on' => $delivery->due_on->toDateString(),
                'delivered_on' => $delivery->delivered_at?->toDateString(),
                'completed_on' => $delivery->completed_at?->toDateString(),
                'completed_automatically' => $delivery->completed_automatically,
                'expired' => $delivery->isExpired(),
                'bista_incomplete' => $missing,
                'can_complete' => $delivery->delivered_at !== null && ! $delivery->isClosed() && $missing === 0,
                'editable' => ManualEntry::editable($delivery),
                // Schulhäuser mit Klassen ohne Schulleitung: nur ein Hinweis, der Abschluss bleibt möglich
                'schools_without_head' => $classes->map(fn (TransitionClass $class): SendingSchool => $class->school)->unique('id')
                    ->whereNotIn('id', SendingSchoolHead::query()->where('transition_round_id', $round->id)->pluck('sending_school_id')->all())
                    ->pluck('name')->values()->all(),
            ],
            'students' => $students->map(fn (TransitionStudent $student): array => [
                'id' => $student->id,
                'family_name' => $student->family_name,
                'given_name' => $student->given_name,
                'class_id' => $student->transition_class_id,
                'class_locked' => ($fixed && $student->transition_class_id !== null) || ! self::classChangeable($student),
                'class' => $student->className(),
                'school' => $student->schoolName(),
                // «nicht eintretend» setzt die Sek: Die Gemeinde sieht nur, dass nichts nachzutragen ist (RS9, Auflage 1435)
                'missing' => $student->isNotEntering() ? [] : SocialSecurityNumbers::missing($student),
                // davon erfasst, aber ungültig (#904): nur der Name des Felds, nie der Wert, und nur solange es sich korrigieren lässt (2262)
                'invalid' => $student->isNotEntering() || ! ManualEntry::editable($delivery) ? [] : SocialSecurityNumbers::invalid($student),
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
        // nach dem Abschluss gesperrt wie jede Eingabe (Auflage 1421)
        [$class, $students] = $this->entry->write($user, $delivery, function (MunicipalityDelivery $delivery) use ($data, $ids, $round): array {
            // nur Kinder ohne Klasse; eine bestehende Zuteilung ändert die Sekundarschule
            $students = $this->students($delivery)->withoutClass()->whereIn('id', $ids)->get();
            if ($students->count() !== count($ids)) {
                abort(404);
            }
            $class = $this->targetClass($data, $delivery, $round);
            $delivered = self::delivered($delivery);
            foreach ($students as $student) {
                $student->transition_class_id = $class->id;
                $student->save();
                $delivered?->placed($student, $class);
            }

            return [$class, $students];
        });
        SecurityLog::record('delivery.students_assigned', $round->organization_id, [
            'delivery_id' => $delivery->id, 'class_id' => $class->id, 'students' => $students->count(),
        ], actor: new Actor('user', $user->id));

        return back()->with('status', sprintf('%d %s der Klasse %s zugeteilt.', $students->count(), $students->count() === 1 ? 'Kind' : 'Lernende', $class->name));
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
        $data = $request->validate([
            'social_security_number' => ['nullable', 'string', 'max:20'],
            'gender' => ['nullable', Rule::in(['male', 'female', 'diverse'])],
            'nationality_code' => ['nullable', 'string', 'max:60'],
            'first_language_code' => ['nullable', 'string', 'max:60'],
            'isr' => ['nullable', Rule::in(['yes', 'no'])],
            'family_name' => ['nullable', 'string', 'max:60'],
            'given_name' => ['nullable', 'string', 'max:60'],
            'born_on' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $given = fn (TransitionStudent $child): array => array_filter(
            // «nicht eintretend»: nichts nachzutragen wie in der Liste, Gelöschtes kommt nicht zurück (2401)
            $child->isNotEntering() ? [] : array_intersect_key($data, array_flip(SocialSecurityNumbers::missing($child))),
            fn (mixed $value): bool => is_string($value) && trim($value) !== '',
        );
        $values = $given($student);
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

        $this->entry->write($user, $delivery, function (MunicipalityDelivery $delivery) use ($user, $student, $studentValues, $values, $given): void {
            // hat die Sek eine Angabe inzwischen ergänzt, überschreibt der Nachtrag sie nicht
            $student = $this->students($delivery)->whereKey($student->id)->lockForUpdate()->firstOrFail();
            if (array_diff_key($values, $given($student)) !== []) {
                throw ValidationException::withMessages(['bista' => ManualEntry::STALE]);
            }
            $details = array_intersect_key($values, array_flip(['gender', 'isr']));
            if ($details !== []) {
                // nach einem Nein der Eltern bleibt die Sonderschulung (ISR) weg (#1081)
                $kept = HandoverConsent::collects($student) ? $details : array_diff_key($details, ['isr' => true]);
                TransitionStudentDetail::query()->firstOrNew(['transition_student_id' => $student->id])->fill($kept)->save();
            }
            $plain = array_diff_key($studentValues, array_flip(['gender', 'isr']));
            $own = $plain;
            if (isset($plain['social_security_number']) && SocialSecurityNumbers::withheld($student)) {
                // gesperrt: nie überschreiben, der Stand danach ist für die Schulgemeinde derselbe (#1081, Auflage 2754)
                SocialSecurityNumberNotes::deliveryIgnored($student, new Actor('user', $user->id));
                unset($own['social_security_number']);
            }
            $student->forceFill($own);
            // die AHV-Nummer steht nicht auf dem Formular (RS11)
            self::delivered($delivery)?->changed($student, $plain + $details);
            $onForm = array_diff(array_keys($student->getDirty()), ['social_security_number']) !== [];
            // speichert auch ohne geänderte Spalte, damit die Ampel neu berechnet wird
            $student->isDirty() ? $student->save() : Bista::refresh($student->id);
            if ($onForm) {
                FormReviewService::outdated($student->id);
            }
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
            return redirect()->route('primar.kinder', $round)->withErrors(['delivery' => ManualEntry::closedMessage($delivery)]);
        }

        return $this->page($round, $delivery, null);
    }

    public function store(Request $request, TransitionRound $round): RedirectResponse
    {
        $user = $this->user($request);
        $delivery = ManualEntry::delivery($user, $round);
        $input = StudentInput::validated($request, $round);
        // erstes Kind von Hand: Stand «geliefert» und Mitteilung an die Sek höchstens einmal (Auflage 512)
        $student = $this->entry->write($user, $delivery, function (MunicipalityDelivery $delivery) use ($input, $user): TransitionStudent {
            StudentInput::assertNoDuplicate($delivery, $input['student']);
            $classId = $this->classId($delivery, $input['class_id']);
            $student = new TransitionStudent([
                'transition_round_id' => $delivery->transition_round_id,
                'sending_municipality_id' => $delivery->sending_municipality_id,
                'transition_class_id' => $classId,
            ] + $input['student']);
            $student->save();
            $place = DeliveredState::place($classId === null ? null : TransitionClass::query()->with('school')->find($classId));
            self::delivered($delivery)?->created($student, $input['student'] + $place);
            $this->saveGuardians($student, $input['guardians'], new Actor('user', $user->id));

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
            return redirect()->route('primar.kinder', $round)->withErrors(['delivery' => ManualEntry::closedMessage($delivery)]);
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
        $fields = $this->entry->write($user, $delivery, function (MunicipalityDelivery $delivery) use ($target, $input, $request, $user): array {
            $fresh = ManualEntry::students($delivery)->whereKey($target->id)->lockForUpdate()->firstOrFail();
            $fresh->assertLockVersion($request->input('lock_version'));
            // was die Sek ergänzt oder geändert hat, sieht und überschreibt die Gemeinde nicht (RS9, Auflage 1421)
            $values = array_diff_key($input['student'], array_flip(DeliveryFields::hidden($fresh)));
            StudentInput::assertNoDuplicate($delivery, $values, $fresh->id);
            $classId = $this->classId($delivery, $input['class_id']);
            // Klasse wechseln nur, solange die bisherige Klasse offen und ohne Einladung ist und beim Kind nichts begonnen
            // ist; sonst ändert die Sek die Zuteilung (#180)
            if ($classId !== $fresh->transition_class_id && $fresh->transition_class_id !== null) {
                ManualEntry::assertNotFixed($delivery, 'class_id');
            }
            if ($classId !== $fresh->transition_class_id && ! self::classChangeable($fresh)) {
                throw ValidationException::withMessages(['class_id' => TransitionCodes::wanted() ? 'Die Klasse ändert jetzt die Sekundarschule.' : self::CLASS_LOCKED]);
            }
            // nur Felder des Formulars: AHV-Nummer, Geschlecht, ISR und weitere Angaben bleiben (Entscheid D3)
            // vor dem Speichern: Eine neue Adresse nimmt den Haken «Darf die Adresse sehen» weg und ändert damit die Personen
            $version = $request->input('guardians_version');
            if (is_string($version) && $version !== self::guardiansVersion($fresh)) {
                throw ValidationException::withMessages(['delivery' => ManualEntry::STALE]);
            }
            $fresh->fill($values + ['transition_class_id' => $classId]);
            $fields = array_keys($fresh->getDirty());
            $fresh->save();
            // Werte, die das Formular unverändert zurückgibt, hat nicht sie eingegeben (Auflage 2700)
            $delivered = self::delivered($delivery);
            $delivered?->changed($fresh, array_intersect_key($values, array_flip($fields)));
            if (in_array('transition_class_id', $fields, true)) {
                $delivered?->placed($fresh, $classId === null ? null : TransitionClass::query()->with('school')->find($classId));
            }
            if ($this->saveGuardians($fresh, $input['guardians'], new Actor('user', $user->id))) {
                $fields[] = 'guardians';
            }
            if ($fields !== []) {
                FormReviewService::outdated($fresh->id);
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
            ManualEntry::assertNotFixed($delivery, 'student');
            $fresh = ManualEntry::students($delivery)->whereKey($target->id)->lockForUpdate()->firstOrFail();
            // zuerst: Bei Angaben der Sekundarschule bleibt es bei dieser allgemeinen Meldung, sonst verriete die nächste eine Einschränkung (Auflage 2238)
            if (! self::deletable($fresh)) {
                throw ValidationException::withMessages(['student' => 'Dieses Kind lässt sich nicht löschen: Es stammt aus der hochgeladenen Liste, die Sekundarschule hat Angaben ergänzt oder die Arbeit am Übertritt hat schon begonnen.']);
            }
            // mit dem Kind fiele der Vermerk «kein Elternzugang» weg (#350): nur die Sek löscht dann
            if (ParentAccess::query()->where('transition_student_id', $fresh->id)->whereNotNull('no_access_at')->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['student' => self::STUDENT_LOCKED]);
            }
            // ebenso eine Einschränkung der Berechtigung (#937, Auflage 2238): sonst liesse sie sich über Löschen und neu Erfassen aufheben
            if ($fresh->guardians()->where('authority', '!=', GuardianAuthority::Parental->value)->exists()) {
                throw ValidationException::withMessages(['student' => self::STUDENT_LOCKED]);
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
        return $student->import_run_id === null && ! self::begun($student)
            // Angaben von anderer Seite gehen nicht mit verloren (RS9)
            && DeliveryFields::hidden($student) === []
            && ($guardians = $student->guardians()->get())->every(fn (TransitionGuardian $guardian): bool => DeliveryFields::hidden($guardian) === [])
            // auch keine entfernte Person (2401)
            && count(DeliveryFields::freePositions($student, $guardians)) === 2;
    }

    /**
     * Stand der Erziehungsberechtigten samt Vermerken: Ändert die Sek eine Person oder endet die Sicht, während die Seite offen
     * ist, wird die Eingabe abgelehnt statt die Person ein zweites Mal angelegt.
     */
    private static function guardiansVersion(TransitionStudent $student): string
    {
        // mit Schlüssel: Sonst wäre der Wert ohne Personen immer derselbe und verriete, dass niemand erfasst ist (2401)
        return hash_hmac('sha256', 'primary-guardians|'.$student->id.(string) json_encode($student->guardians()->orderBy('position')->get()
            ->map(fn (TransitionGuardian $guardian): array => [$guardian->id, $guardian->lock_version, $guardian->delivery_fields])->all()), HashKey::get());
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
        $guardians = $student?->guardians()->orderBy('position')->get() ?? collect();
        $hidden = $student === null ? [] : DeliveryFields::hidden($student);
        // nur selbst erfasste, unveränderte Werte (RS9, Auflage 1421)
        $own = fn (string $field): ?string => in_array($field, $hidden, true) ? null : $student?->getAttribute($field);

        return Inertia::render('primar/kind', [
            'round' => ['id' => $round->id, 'name' => $round->name],
            'municipality' => $delivery->municipality->name,
            'classes' => $classes->map(fn (TransitionClass $class): array => [
                'id' => $class->id, 'name' => $class->name, 'school' => $class->school->name,
            ])->all(),
            'student' => $student === null ? null : [
                'id' => $student->id,
                'lock_version' => $student->lock_version,
                'guardians_version' => self::guardiansVersion($student),
                'deletable' => ! ManualEntry::fixed($delivery) && self::deletable($student),
                'from_import' => $student->import_run_id !== null,
                'class_id' => $student->transition_class_id,
                'class_locked' => (ManualEntry::fixed($delivery) && $student->transition_class_id !== null) || ! self::classChangeable($student),
                // K1/K2 nur auf dieser Seite (Auflage 503); nie AHV-Nummer, Geschlecht, ISR oder K5
                'values' => [
                    'family_name' => $student->family_name,
                    'given_name' => $student->given_name,
                    'born_on' => $student->born_on->toDateString(),
                ] + array_combine(DeliveryFields::STUDENT, array_map($own, DeliveryFields::STUDENT)),
                // nicht sichtbare Felder: nur der Name des Felds, nicht ob ein Wert da ist (2401)
                'hidden' => $hidden,
                // Plätze, welche die Gemeinde nicht belegen kann; ob dort eine Person steht, sagt die Zahl nicht (2401)
                'hidden_guardians' => 2 - count(DeliveryFields::freePositions($student, $guardians)),
                'guardians' => $guardians->reject(DeliveryFields::hiddenPerson(...))->map(fn (TransitionGuardian $guardian): array => [
                    'authority' => in_array('authority', DeliveryFields::hidden($guardian), true) ? null : $guardian->authority->value,
                    'relationship' => $guardian->relationship_type->value,
                    'last_name' => $guardian->last_name,
                    'first_name' => $guardian->first_name,
                    'email' => in_array('email', DeliveryFields::hidden($guardian), true) ? null : $guardian->email,
                    'mobile_phone' => in_array('mobile_phone', DeliveryFields::hidden($guardian), true) ? null : $guardian->mobile_phone,
                    'address_released' => $guardian->address_released_at !== null,
                    'hidden' => array_values(array_intersect(DeliveryFields::hidden($guardian), ['authority', 'email', 'mobile_phone'])),
                ])->values()->all(),
            ],
            'relationships' => RelationshipType::options(),
            'authorities' => GuardianAuthority::options(),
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
            throw ValidationException::withMessages(['class_id' => 'Diese Klasse gibt es in Ihrer Schulgemeinde nicht.']);
        }

        return $classId;
    }

    /**
     * Erziehungsberechtigte je Position (1, 2) setzen. Dieselbe Person (Name und Vorname gleich) wird geändert, damit
     * die weiteren Angaben aus der Liste bleiben; eine andere Person ersetzt die bisherige: zuerst löschen, dann anlegen
     * (Eindeutigkeit Kind + Position). Gibt zurück, ob sich etwas geändert hat.
     *
     * Vermerk «kein Elternzugang» (Auflage 755, #350): Der Zugang hängt an der Person und fiele beim Neuanlegen oder
     * Löschen mit ihr weg. Trägt eine Person den Vermerk, muss sie darum mit gleichem Namen an ihrer Position bleiben;
     * alles andere ist gesperrt. Aufheben kann den Vermerk nur die Schulverwaltung der Sekundarschule.
     *
     * @param  array<int, array<string, string|null>>  $guardians
     */
    private function saveGuardians(TransitionStudent $student, array $guardians, Actor $actor): bool
    {
        $changed = false;
        $touched = [];
        $delivered = DeliveredState::recording($student->transition_round_id, $student->sending_municipality_id);
        $unseen = array_intersect(DeliveryFields::hidden($student), DetailRights::ADDRESS) !== [];
        $existing = $student->guardians()->get()->keyBy('position');
        // ohne Lücke: die zweite Person rückt auf Position 1, wenn die erste fehlt
        $byPosition = [];
        // Personen von anderer Seite bleiben unberührt; die Eingabe füllt die übrigen Positionen (RS9)
        $free = DeliveryFields::freePositions($student, $existing);
        if (count($guardians) > count($free)) {
            throw ValidationException::withMessages(['student' => 'Höchstens zwei Erziehungsberechtigte.']);
        }
        foreach (array_values($guardians) as $index => $values) {
            $byPosition[$free[$index]] = $values;
        }
        $same = fn (TransitionGuardian $guardian, ?array $values): bool => $values !== null
            && mb_strtolower($guardian->last_name) === mb_strtolower((string) $values['last_name'])
            && mb_strtolower((string) $guardian->first_name) === mb_strtolower((string) $values['first_name']);
        $marked = ParentAccess::query()->whereIn('transition_guardian_id', $existing->pluck('id'))
            ->whereNotNull('no_access_at')->lockForUpdate()->pluck('transition_guardian_id')->all();
        foreach ($existing as $position => $guardian) {
            // Kontakt von anderer Seite: Die Person bleibt, ihr Kontakt auch. Zuerst, damit die Meldung bei jedem Schutz der Kontakte gleich ist (#1031)
            if (in_array($position, $free, true) && DeliveryFields::hidden($guardian) !== [] && ! $same($guardian, $byPosition[$position] ?? null)) {
                throw ValidationException::withMessages(['student' => self::GUARDIAN_COMPLETED]);
            }
            if (in_array($guardian->id, $marked, true) && in_array($position, $free, true) && ! $same($guardian, $byPosition[$position] ?? null)) {
                // Schlüssel «student»: die Seite zeigt ihn als Meldung über dem Formular
                throw ValidationException::withMessages(['student' => self::GUARDIAN_LOCKED]);
            }
            $values = $byPosition[$position] ?? null;
            $wanted = GuardianAuthority::tryFrom((string) ($values['authority'] ?? ''));
            if (! $guardian->parental() && in_array($position, $free, true) && ! in_array('authority', DeliveryFields::hidden($guardian), true)
                && (! $same($guardian, $values) || ($wanted !== null && $guardian->authority->below($wanted)))) {
                throw ValidationException::withMessages(['student' => self::GUARDIAN_RESTRICTED]);
            }
        }
        foreach ($free as $position) {
            /** @var TransitionGuardian|null $current */
            $current = $existing->get($position);
            $values = $byPosition[$position] ?? null;
            if ($values === null) {
                if ($current !== null) {
                    $current->delete();
                    $delivered?->guardian($student, $position, null, same: false);
                    $changed = true;
                }

                continue;
            }
            // eine Adresse, die sie nicht sieht, gibt die Primarschule nicht frei; ein bestehender Haken bleibt
            $released = ($values['address_released'] ?? null) === '1' && ($current?->address_released_at !== null || ! $unseen);
            $attributes = [
                'authority' => $values['authority'] ?? $current?->authority->value ?? GuardianAuthority::Parental->value,
                'relationship_type' => $values['relationship'] ?? RelationshipType::Guardian->value,
                'last_name' => $values['last_name'],
                'first_name' => $values['first_name'],
                'email' => $values['email'],
                'mobile_phone' => $values['mobile_phone'],
            ];
            if ($current !== null && $same($current, $values)) {
                $current->fill(array_diff_key($attributes, array_flip(DeliveryFields::hidden($current))));
                if ($current->isDirty()) {
                    $delivered?->guardian($student, $position, self::entered(array_intersect_key($attributes, $current->getDirty())), same: true);
                    $current->save();
                    $changed = true;
                }
                // eigener Eintrag im Protokoll; das Formular der Klassenlehrperson bleibt gültig
                AddressRelease::set($current, $released, $actor);

                continue;
            }
            if ($current !== null) {
                $current->delete();
            }
            $create = fn (): TransitionGuardian => TransitionGuardian::query()->create($attributes + ['transition_student_id' => $student->id, 'position' => $position]);
            // berichtigter Name einer erfassten Person: auch während der Sperre vor echten Daten (#1070)
            $created = $current !== null ? RealDataGate::forCorrection($create) : $create();
            // ein Nein zur Bildverwendung bleibt wie beim Ändern des Namens (#878, Auflage 2235)
            $no = array_filter(['image_recording' => $current?->image_recording, 'image_sharing' => $current?->image_sharing], fn (?bool $answer): bool => $answer === false);
            if ($no !== []) {
                $created->forceFill($no)->save();
            }
            AddressRelease::set($created, $released, $actor);
            $delivered?->guardian($student, $position, self::entered($attributes), same: false);
            $changed = true;
            $touched[] = $created->id;
        }
        // dieselbe Person nicht ein zweites Mal mit anderen Rechten (#937)
        GuardianTwins::assertNone($student->id, $touched, 'student', ownOnly: true);

        return $changed;
    }

    private static function delivered(MunicipalityDelivery $delivery): ?DeliveredState
    {
        return DeliveredState::recording($delivery->transition_round_id, $delivery->sending_municipality_id);
    }

    /**
     * Angaben zur Person mit den Schlüsseln der Liste, ohne Berechtigung (#1031).
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private static function entered(array $attributes): array
    {
        $values = array_diff_key($attributes, ['authority' => true, 'relationship_type' => true]);

        return $values + (isset($attributes['relationship_type']) ? ['relationship' => $attributes['relationship_type']] : []);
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
                throw ValidationException::withMessages(['class_id' => 'Diese Klasse gibt es in Ihrer Schulgemeinde nicht.']);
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
            throw ValidationException::withMessages(['school_id' => 'Bitte ein Schulhaus Ihrer Schulgemeinde wählen oder erfassen.']);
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
