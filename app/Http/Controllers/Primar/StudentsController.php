<?php

namespace App\Http\Controllers\Primar;

use App\Http\Controllers\Controller;
use App\Models\MunicipalityDelivery;
use App\Models\SendingSchool;
use App\Models\TransitionClass;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\TransitionStudentDetail;
use App\Models\User;
use App\Support\SocialSecurityNumber;
use App\Transition\Bista;
use App\Transition\Delivery\MunicipalityDeliveries;
use App\Transition\Import\CodeLists;
use App\Transition\Import\ImportFields;
use App\Transition\NameKey;
use EduKSX\Core\Data\Actor;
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
 */
class StudentsController extends Controller
{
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
            ],
            'students' => $students->map(fn (TransitionStudent $student): array => [
                'id' => $student->id,
                'family_name' => $student->family_name,
                'given_name' => $student->given_name,
                'class_id' => $student->transition_class_id,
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
                    $digits = SocialSecurityNumber::digits($value);
                    if ($digits === null || ! SocialSecurityNumber::hasValidCheckDigit($digits)) {
                        $errors[$field] = 'Die AHV-Nummer ist ungültig (13 Ziffern, beginnt mit 756, Prüfziffer).';
                    } else {
                        $studentValues[$field] = SocialSecurityNumber::format($digits);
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
