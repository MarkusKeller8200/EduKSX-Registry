<?php

namespace App\Transition\Manual;

use App\Models\MunicipalityDelivery;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Transition\GuardianAuthority;
use App\Transition\Import\CodeLists;
use App\Transition\Import\ImportFields;
use App\Transition\Import\ImportPreparer;
use App\Transition\RelationshipType;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Prüfung der Angaben eines Kindes, das die Primar-Verwaltung von Hand erfasst oder ändert (#180): dieselben Felder
 * und Prüfungen wie der Import (Feldliste #159 Teil B: Pflicht, Längen aus ImportFields, Codelisten, Geburtsdatum mit
 * Plausibilität, externe ID ohne AHV-Nummer, bis zwei Erziehungsberechtigte). Nicht im Formular: AHV-Nummer,
 * Geschlecht und ISR (nur über «BISTA nachtragen», Entscheid D3). Dubletten nur innerhalb der Gemeinde und ohne Werte
 * in der Meldung (Auflage 501).
 */
final class StudentInput
{
    /** Felder des Kindes im Formular (Spalten an transition_students). */
    public const STUDENT_FIELDS = ['family_name', 'given_name', 'born_on', 'external_ref', 'nationality_code', 'first_language_code', 'street_address', 'postal_code', 'locality', 'phone'];

    /** Felder je erziehungsberechtigter Person im Formular. */
    public const GUARDIAN_FIELDS = ['relationship', 'last_name', 'first_name', 'email', 'mobile_phone'];

    public const DUPLICATE = 'Ein Kind mit diesem Namen, Vornamen und Geburtsdatum ist in Ihrer Schulgemeinde schon erfasst.';

    public const DUPLICATE_REF = 'Diese externe ID ist in Ihrer Schulgemeinde schon vergeben.';

    /**
     * @return array{student: array<string, string|null>, guardians: array<int, array<string, string|null>>, class_id: string|null}
     */
    public static function validated(Request $request, TransitionRound $round): array
    {
        $trim = fn (mixed $v): mixed => is_string($v) ? trim((string) preg_replace('/\s+/u', ' ', $v)) : $v;
        $input = array_map($trim, $request->only([...self::STUDENT_FIELDS, 'class_id']));
        $guardians = $request->input('guardians');
        $input['guardians'] = is_array($guardians) ? array_map(fn (mixed $g): mixed => is_array($g) ? array_map($trim, $g) : $g, array_values($guardians)) : [];
        $request->merge($input);

        $max = fn (string $field): string => 'max:'.ImportFields::all()[$field]['max'];
        $rules = [
            'family_name' => ['required', 'string', $max('family_name')],
            'given_name' => ['required', 'string', $max('given_name')],
            'born_on' => ['required', 'date_format:Y-m-d'],
            'external_ref' => ['nullable', 'string', $max('external_ref'), 'not_regex:/^756[.\s-]?\d{4}[.\s-]?\d{4}[.\s-]?\d{2}$/'],
            'nationality_code' => ['nullable', 'string', $max('nationality_code')],
            'first_language_code' => ['nullable', 'string', $max('first_language_code')],
            'street_address' => ['nullable', 'string', $max('street_address')],
            'postal_code' => ['nullable', 'string', $max('postal_code')],
            'locality' => ['nullable', 'string', $max('locality')],
            'phone' => ['nullable', 'string', $max('phone')],
            'class_id' => ['nullable', 'string', 'uuid'],
            'guardians' => ['array', 'max:2'],
            'guardians.*' => ['array'],
            // Haken «Darf die Adresse des Kindes sehen» (#874)
            'guardians.*.address_released' => ['nullable', 'boolean'],
            'guardians.*.authority' => ['nullable', Rule::enum(GuardianAuthority::class)],
            'guardians.*.relationship' => ['nullable', Rule::enum(RelationshipType::class)],
            'guardians.*.last_name' => ['nullable', 'string', $max('guardian1_last_name')],
            'guardians.*.first_name' => ['nullable', 'string', $max('guardian1_first_name')],
            'guardians.*.email' => ['nullable', 'string', 'email:rfc,filter', $max('guardian1_email')],
            'guardians.*.mobile_phone' => ['nullable', 'string', $max('guardian1_mobile_phone')],
        ];
        $messages = [
            'family_name.required' => 'Bitte den Namen angeben.',
            'given_name.required' => 'Bitte den Vornamen angeben.',
            'born_on.required' => 'Bitte das Geburtsdatum angeben.',
            'born_on.date_format' => 'Bitte ein gültiges Datum angeben.',
            'external_ref.not_regex' => 'Eine AHV-Nummer gehört nicht in die externe ID.',
            'guardians.max' => 'Höchstens zwei Erziehungsberechtigte.',
            'guardians.*.email.email' => 'Bitte eine gültige E-Mail-Adresse angeben.',
            '*.max' => 'Die Angabe ist zu lang (höchstens :max Zeichen).',
            'guardians.*.*.max' => 'Die Angabe ist zu lang (höchstens :max Zeichen).',
        ];
        /** @var array<string, mixed> $data */
        $data = $request->validate($rules, $messages);

        $errors = [];
        $student = [];
        foreach (self::STUDENT_FIELDS as $field) {
            $value = $data[$field] ?? null;
            $student[$field] = is_string($value) && $value !== '' ? $value : null;
        }
        // Geburtsdatum wie beim Import: Jahrgang passt zur Einschulung
        $year = (int) substr((string) $student['born_on'], 0, 4);
        if (! checkdate((int) substr((string) $student['born_on'], 5, 2), (int) substr((string) $student['born_on'], 8, 2), $year)) {
            $errors['born_on'] = 'Bitte ein gültiges Datum angeben.';
        } elseif ($year < $round->school_year_start - 16 || $year > $round->school_year_start - 9) {
            $errors['born_on'] = 'Das Geburtsdatum passt nicht zu einem Kind der 6. Klasse in dieser Einschulung. Bitte prüfen.';
        }
        if ($student['nationality_code'] !== null) {
            $code = CodeLists::country($student['nationality_code']);
            $code === null ? $errors['nationality_code'] = 'Land nicht erkannt. Bitte den Namen des Landes oder den zweistelligen Code (z. B. CH) erfassen.' : $student['nationality_code'] = $code;
        }
        if ($student['first_language_code'] !== null) {
            $code = CodeLists::language($student['first_language_code']);
            $code === null ? $errors['first_language_code'] = 'Sprache nicht erkannt. Bitte den Namen der Sprache oder den Code (z. B. de) erfassen.' : $student['first_language_code'] = $code;
        }

        $guardians = [];
        /** @var list<array<string, mixed>> $rows */
        $rows = $data['guardians'] ?? [];
        foreach ($rows as $index => $row) {
            $values = [];
            foreach (self::GUARDIAN_FIELDS as $field) {
                $value = $row[$field] ?? null;
                $values[$field] = is_string($value) && $value !== '' ? $value : null;
            }
            // leere Zeile weglassen; eine Person gilt als angegeben, wenn Name, Vorname oder ein Kontakt da ist (wie Import)
            if ($values['last_name'] === null && $values['first_name'] === null && $values['email'] === null && $values['mobile_phone'] === null) {
                continue;
            }
            if ($values['last_name'] === null) {
                $errors['guardians.'.$index.'.last_name'] = 'Bitte den Namen der erziehungsberechtigten Person angeben.';
            }
            $values['relationship'] ??= RelationshipType::Guardian->value;
            if ($values['email'] !== null) {
                $values['email'] = mb_strtolower($values['email']);
            }
            $values['authority'] = is_string($row['authority'] ?? null) && $row['authority'] !== '' ? $row['authority'] : null;
            $values['address_released'] = filter_var($row['address_released'] ?? false, FILTER_VALIDATE_BOOL) ? '1' : null;
            $guardians[$index + 1] = $values;
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
        $classId = $data['class_id'] ?? null;

        return ['student' => $student, 'guardians' => $guardians, 'class_id' => is_string($classId) && $classId !== '' ? $classId : null];
    }

    /**
     * Dublette in der Gemeinde und Einschulung (externe ID bzw. Name + Vorname + Geburtsdatum, wie ImportPreparer::keys;
     * nie die AHV-Nummer). Fehler am Feld ohne Werte (Auflage 501).
     *
     * @param  array<string, string|null>  $student
     */
    public static function assertNoDuplicate(MunicipalityDelivery $delivery, array $student, ?string $except = null): void
    {
        $preparer = new ImportPreparer;
        $keys = $preparer->keys($student);
        $existing = ManualEntry::students($delivery)->when($except !== null, fn ($q) => $q->whereKeyNot($except))
            ->get(['id', 'family_name', 'given_name', 'born_on', 'external_ref']);
        foreach ($existing as $other) {
            /** @var TransitionStudent $other */
            $otherKeys = $preparer->keys([
                'external_ref' => $other->external_ref, 'family_name' => $other->family_name,
                'given_name' => $other->given_name, 'born_on' => $other->born_on->toDateString(),
            ]);
            $same = array_intersect($keys, $otherKeys);
            if ($same !== []) {
                $ref = array_filter($same, fn (string $key): bool => str_starts_with($key, 'ref:')) !== [];
                throw ValidationException::withMessages($ref ? ['external_ref' => self::DUPLICATE_REF] : ['family_name' => self::DUPLICATE]);
            }
        }
    }
}
