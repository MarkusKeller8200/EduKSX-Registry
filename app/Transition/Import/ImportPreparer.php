<?php

namespace App\Transition\Import;

use App\Models\ImportRow;
use App\Models\ImportRun;
use App\Models\TransitionStudent;
use App\Support\SocialSecurityNumber;
use App\Transition\ImportStatus;
use App\Transition\RelationshipType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Schritt «Spalten zuordnen» → «Vorschau» (Stories A1–A3, Formular Sek Bülach): Zeilen auf die Felder der Allowlist
 * kürzen (übrige Spalten werden verworfen), nach Typ prüfen, Dubletten in der Datei und gegenüber bestehenden Kindern
 * der Einschulung und Gemeinde erkennen. Schlüssel: externe ID, sonst Name + Vorname + Geburtsdatum + Klasse – nie die
 * AHV-Nummer (Auflage 39).
 */
final class ImportPreparer
{
    /**
     * @param  array<string, int|null>  $map  Zielfeld → Spaltenindex
     */
    public function prepare(ImportRun $run, array $map): void
    {
        $round = $run->round;
        $headers = $run->source_columns;
        $existing = $this->existingStudents($run);
        $seen = [];
        $errors = 0;
        $duplicates = 0;

        DB::transaction(function () use ($run, $map, $round, $headers, $existing, &$seen, &$errors, &$duplicates): void {
            $run->rows()->orderBy('line_number')->each(function (ImportRow $row) use ($map, $round, $headers, $existing, &$seen, &$errors, &$duplicates): void {
                [$values, $codes, $warnings] = $this->mapRow($row->values, $map, $round->school_year_start, $headers);
                $duplicateKind = null;
                $existingId = null;
                $differences = [];
                if ($codes === []) {
                    $keys = $this->keys($values);
                    foreach ($keys as $key) {
                        if (isset($seen[$key])) {
                            $duplicateKind = 'in_file';
                        }
                    }
                    foreach ($keys as $key) {
                        $seen[$key] = true;
                    }
                    if ($duplicateKind === null) {
                        $student = $this->match($existing, $keys);
                        if ($student !== null) {
                            $duplicateKind = 'existing';
                            $existingId = $student['id'];
                            $differences = $this->differences($student, $values);
                        }
                    }
                } else {
                    $errors++;
                }
                if ($duplicateKind !== null) {
                    $duplicates++;
                }
                $row->forceFill([
                    'values' => $values,
                    'error_codes' => $codes === [] ? null : $codes,
                    'warning_codes' => $warnings === [] ? null : $warnings,
                    'duplicate_kind' => $duplicateKind,
                    'existing_student_id' => $existingId,
                    'difference_codes' => $differences === [] ? null : $differences,
                ])->save();
            });

            $run->forceFill([
                'status' => ImportStatus::Preview,
                'column_map' => array_filter($map, fn (?int $index): bool => $index !== null),
                'error_count' => $errors,
                'duplicate_count' => $duplicates,
            ])->save();

            // Spaltenprofil der Gemeinde: nur Spaltennamen (keine Werte)
            $profile = [];
            foreach ($map as $field => $index) {
                if ($index !== null && isset($headers[$index])) {
                    $profile[$field] = $headers[$index];
                }
            }
            $run->municipality->forceFill(['import_column_map' => $profile])->save();
        });
    }

    /** Bestehende Kinder der Einschulung aus dieser Gemeinde, die in der Datei nicht mehr vorkommen. */
    public function missingCount(ImportRun $run): int
    {
        $matched = $run->rows()->whereNotNull('existing_student_id')->pluck('existing_student_id')->all();

        return count(array_diff(array_column($this->existingStudents($run), 'id'), $matched));
    }

    /**
     * Zeile auf die Felder der Allowlist abbilden und prüfen.
     *
     * @param  array<int|string, string|int|null>  $cells
     * @param  array<string, int|null>  $map
     * @param  list<string>  $headers  Spaltennamen (Beziehung aus «Mutter»/«Vater» ableiten)
     * @return array{0: array<string, string|null>, 1: list<string>, 2: list<string>} Werte, Fehler, Hinweise
     */
    public function mapRow(array $cells, array $map, int $schoolYearStart, array $headers = []): array
    {
        $values = [];
        $codes = [];
        $warnings = [];
        $missingColumns = false;
        foreach (ImportFields::FIELDS as $field => $definition) {
            $index = $map[$field] ?? null;
            if ($index !== null && ! array_key_exists($index, $cells)) {
                $missingColumns = true;
            }
            $raw = $index !== null ? trim((string) preg_replace('/\s+/u', ' ', (string) ($cells[$index] ?? ''))) : '';
            if ($raw === '') {
                $values[$field] = null;
                if ($definition['required']) {
                    $codes[] = $field.'.missing';
                }

                continue;
            }
            if (mb_strlen($raw) > $definition['max']) {
                $codes[] = $field.'.too_long';
            }
            $value = $raw;
            foreach ($definition['reject'] ?? [] as $code => $pattern) {
                if (preg_match($pattern, $raw) === 1) {
                    $codes[] = $field.'.'.$code;
                    $value = null;   // abgelehnter Wert bleibt auch nicht im Zwischenstand
                }
            }
            if ($value !== null) {
                [$value, $problem, $warning] = $this->typed($definition['type'], $value, $schoolYearStart);
                if ($problem !== null) {
                    $codes[] = $field.'.'.$problem;
                }
                if ($warning !== null) {
                    $warnings[] = $field.'.'.$warning;
                }
            }
            $values[$field] = $value;
        }

        foreach (['guardian1', 'guardian2'] as $guardian) {
            $given = array_filter(ImportFields::GUARDIAN_FIELDS, fn (string $f): bool => ($values[$guardian.'_'.$f] ?? null) !== null);
            if ($given === []) {
                continue;
            }
            if (($values[$guardian.'_last_name'] ?? null) === null) {
                $codes[] = $guardian.'_last_name.missing';
            }
            if (($values[$guardian.'_relationship'] ?? null) === null && ! in_array($guardian.'_relationship.invalid', $codes, true)) {
                $index = $map[$guardian.'_last_name'] ?? null;
                $values[$guardian.'_relationship'] = $this->relationshipFromHeader($index !== null ? ($headers[$index] ?? '') : '');
            }
        }

        if ($missingColumns) {
            $codes[] = 'row.column_count';
        }

        return [$values, array_values(array_unique($codes)), array_values(array_unique($warnings))];
    }

    /**
     * Wert nach Typ umwandeln: [Wert, Fehlercode, Hinweiscode].
     *
     * @return array{0: string|null, 1: string|null, 2: string|null}
     */
    private function typed(string $type, string $value, int $schoolYearStart): array
    {
        switch ($type) {
            case 'date':
                $date = $this->date($value);
                if ($date === null) {
                    return [null, 'invalid', null];
                }
                $year = (int) substr($date, 0, 4);

                return [$date, ($year < $schoolYearStart - 16 || $year > $schoolYearStart - 9) ? 'implausible' : null, null];
            case 'email':
                $email = Str::lower($value);

                return [$email, filter_var($email, FILTER_VALIDATE_EMAIL) === false ? 'invalid' : null, null];
            case 'ahv':
                $digits = SocialSecurityNumber::digits($value);
                if ($digits === null) {
                    return [null, 'invalid', null];
                }

                return [SocialSecurityNumber::format($digits), null, SocialSecurityNumber::hasValidCheckDigit($digits) ? null : 'check_digit'];
            case 'country':
                return preg_match('/^[A-Za-z]{2}$/', $value) === 1 ? [strtoupper($value), null, null] : [null, 'invalid', null];
            case 'language':
                return preg_match('/^[A-Za-z]{2,3}$/', $value) === 1 ? [strtolower($value), null, null] : [null, 'invalid', null];
            case 'relationship':
                $relationship = $this->relationship($value);

                return $relationship === null ? [null, 'invalid', null] : [$relationship, null, null];
            default:
                return [$value, null, null];
        }
    }

    /** Datum «12.03.2015», «2015-03-12» → «2015-03-12»; sonst null. */
    public function date(string $value): ?string
    {
        $value = trim($value);
        if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/', $value, $m) === 1) {
            [$day, $month, $year] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})(?:[ T].*)?$/', $value, $m) === 1) {
            [$year, $month, $day] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } else {
            return null;
        }

        return checkdate($month, $day, $year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null;
    }

    private function relationship(string $value): ?string
    {
        $normalized = ImportFields::normalize($value);

        return match (true) {
            in_array($normalized, ['mutter', 'm', 'mother', 'mama'], true) => RelationshipType::Mother->value,
            in_array($normalized, ['vater', 'v', 'father', 'papa'], true) => RelationshipType::Father->value,
            str_starts_with($normalized, 'erziehungsberechtig'), in_array($normalized, ['beistand', 'vormund', 'guardian', 'andere'], true) => RelationshipType::Guardian->value,
            default => null,
        };
    }

    private function relationshipFromHeader(string $header): string
    {
        $normalized = ImportFields::normalize($header);

        return match (true) {
            str_contains($normalized, 'mutter') => RelationshipType::Mother->value,
            str_contains($normalized, 'vater') => RelationshipType::Father->value,
            default => RelationshipType::Guardian->value,
        };
    }

    /**
     * Schlüssel für Dubletten: externe ID und Name + Vorname + Geburtsdatum + Klasse (nie die AHV-Nummer).
     *
     * @param  array<string, string|null>  $values
     * @return list<string>
     */
    public function keys(array $values): array
    {
        $keys = [];
        $ref = $values['external_ref'] ?? null;
        if ($ref !== null && $ref !== '') {
            $keys[] = 'ref:'.mb_strtolower($ref);
        }
        $keys[] = 'npk:'.implode('|', [
            mb_strtolower((string) ($values['family_name'] ?? '')),
            mb_strtolower((string) ($values['given_name'] ?? '')),
            (string) ($values['born_on'] ?? ''),
            mb_strtolower((string) ($values['class'] ?? '')),
        ]);

        return $keys;
    }

    /**
     * @return array<int, array{id: string, family_name: string, given_name: string, born_on: string, external_ref: ?string, class: string, school: string}>
     */
    private function existingStudents(ImportRun $run): array
    {
        return TransitionStudent::query()
            ->where('transition_round_id', $run->transition_round_id)
            ->whereHas('transitionClass.school', fn ($query) => $query->where('sending_municipality_id', $run->sending_municipality_id))
            ->with(['transitionClass.school'])
            ->get()
            ->map(fn (TransitionStudent $student): array => [
                'id' => $student->id,
                'family_name' => $student->family_name,
                'given_name' => $student->given_name,
                'born_on' => $student->born_on->toDateString(),
                'external_ref' => $student->external_ref,
                'class' => $student->transitionClass->name,
                'school' => $student->transitionClass->school->name,
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<int, array{id: string, family_name: string, given_name: string, born_on: string, external_ref: ?string, class: string, school: string}>  $existing
     * @param  list<string>  $keys
     * @return array{id: string, family_name: string, given_name: string, born_on: string, external_ref: ?string, class: string, school: string}|null
     */
    private function match(array $existing, array $keys): ?array
    {
        foreach ($keys as $key) {
            foreach ($existing as $student) {
                $values = ['external_ref' => $student['external_ref'], 'family_name' => $student['family_name'], 'given_name' => $student['given_name'], 'born_on' => $student['born_on'], 'class' => $student['class']];
                if (in_array($key, $this->keys($values), true)) {
                    return $student;
                }
            }
        }

        return null;
    }

    /**
     * Abweichungen gegenüber dem bestehenden Kind (nur Codes, keine Werte; Personalien K2/K3 werden nicht verglichen).
     *
     * @param  array{id: string, family_name: string, given_name: string, born_on: string, external_ref: ?string, class: string, school: string}  $student
     * @param  array<string, string|null>  $values
     * @return list<string>
     */
    private function differences(array $student, array $values): array
    {
        $codes = [];
        foreach (['family_name', 'given_name', 'born_on', 'class', 'school'] as $field) {
            if (mb_strtolower($student[$field]) !== mb_strtolower((string) ($values[$field] ?? ''))) {
                $codes[] = $field.'.changed';
            }
        }

        return $codes;
    }
}
