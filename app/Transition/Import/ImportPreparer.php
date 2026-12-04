<?php

namespace App\Transition\Import;

use App\Models\ImportRow;
use App\Models\ImportRun;
use App\Models\TransitionStudent;
use App\Transition\ImportStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Schritt «Spalten zuordnen» → «Vorschau» (Stories A1–A3): Zeilen auf die Zielfelder kürzen (nicht zugeordnete Spalten
 * werden verworfen, Geburtsdatum → Jahrgang), prüfen, Dubletten in der Datei und gegenüber bestehenden Kindern der
 * Runde und Gemeinde erkennen. Schlüssel: externe ID, sonst Name + Vorname + Jahrgang + Klasse.
 */
final class ImportPreparer
{
    /**
     * @param  array<string, int|null>  $map  Zielfeld → Spaltenindex
     */
    public function prepare(ImportRun $run, array $map): void
    {
        $round = $run->round;
        $existing = $this->existingStudents($run);
        $seen = [];
        $errors = 0;
        $duplicates = 0;

        DB::transaction(function () use ($run, $map, $round, $existing, &$seen, &$errors, &$duplicates): void {
            $run->rows()->orderBy('line_number')->each(function (ImportRow $row) use ($map, $round, $existing, &$seen, &$errors, &$duplicates): void {
                [$values, $codes] = $this->mapRow($row->values, $map, $round->school_year_start);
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
                if ($index !== null && isset($run->source_columns[$index])) {
                    $profile[$field] = $run->source_columns[$index];
                }
            }
            $run->municipality->forceFill(['import_column_map' => $profile])->save();
        });
    }

    /** Bestehende Kinder der Runde aus dieser Gemeinde, die in der Datei nicht mehr vorkommen. */
    public function missingCount(ImportRun $run): int
    {
        $matched = $run->rows()->whereNotNull('existing_student_id')->pluck('existing_student_id')->all();

        return count(array_diff(array_column($this->existingStudents($run), 'id'), $matched));
    }

    /**
     * Zeile auf die Zielfelder abbilden und prüfen.
     *
     * @param  array<int|string, string|int|null>  $cells
     * @param  array<string, int|null>  $map
     * @return array{0: array<string, string|int|null>, 1: list<string>}
     */
    public function mapRow(array $cells, array $map, int $schoolYearStart): array
    {
        $values = [];
        $codes = [];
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
            if ($value !== null && $definition['type'] === 'year') {
                // Jahrgang: aus einem Datum nur das Jahr (TODO Delta: Geburtsdatum als eigenes Feld)
                $value = $this->year($raw);
                if ($value === null) {
                    $codes[] = $field.'.invalid';
                } elseif ($value < $schoolYearStart - 16 || $value > $schoolYearStart - 9) {
                    $codes[] = $field.'.implausible';
                }
            } elseif ($value !== null && $definition['type'] === 'email') {
                $value = Str::lower($value);
                if (filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
                    $codes[] = $field.'.invalid';
                }
            }
            $values[$field] = $value;
        }
        if ($missingColumns) {
            $codes[] = 'row.column_count';
        }

        return [$values, array_values(array_unique($codes))];
    }

    /** Jahr aus «2014», «12.03.2014», «2014-03-12» oder «3/12/2014»; sonst null. */
    public function year(string $value): ?int
    {
        $value = trim($value);
        $patterns = [
            '/^(\d{4})$/' => 1,
            '/^\d{1,2}\.\d{1,2}\.(\d{4})$/' => 1,
            '/^(\d{4})-\d{1,2}-\d{1,2}(?:[ T].*)?$/' => 1,
            '/^\d{1,2}\/\d{1,2}\/(\d{4})$/' => 1,
        ];
        foreach ($patterns as $pattern => $group) {
            if (preg_match($pattern, $value, $m) === 1) {
                return (int) $m[$group];
            }
        }

        return null;
    }

    /**
     * Schlüssel für Dubletten: externe ID und Name + Vorname + Jahrgang + Klasse.
     *
     * @param  array<string, string|int|null>  $values
     * @return list<string>
     */
    public function keys(array $values): array
    {
        $keys = [];
        if (($values['external_ref'] ?? null) !== null && $values['external_ref'] !== '') {
            $keys[] = 'ref:'.mb_strtolower((string) $values['external_ref']);
        }
        $keys[] = 'npk:'.implode('|', [
            mb_strtolower((string) $values['family_name']),
            mb_strtolower((string) $values['given_name']),
            (string) $values['birth_year'],
            mb_strtolower((string) $values['class']),
        ]);

        return $keys;
    }

    /**
     * @return array<int, array{id: string, family_name: string, given_name: string, birth_year: int, external_ref: ?string, class: string, school: string, teacher_email: ?string}>
     */
    private function existingStudents(ImportRun $run): array
    {
        return TransitionStudent::query()
            ->where('transition_round_id', $run->transition_round_id)
            ->whereHas('transitionClass.school', fn ($query) => $query->where('sending_municipality_id', $run->sending_municipality_id))
            ->with(['transitionClass.school', 'transitionClass.teacher'])
            ->get()
            ->map(fn (TransitionStudent $student): array => [
                'id' => $student->id,
                'family_name' => $student->family_name,
                'given_name' => $student->given_name,
                'birth_year' => $student->birth_year,
                'external_ref' => $student->external_ref,
                'class' => $student->transitionClass->name,
                'school' => $student->transitionClass->school->name,
                'teacher_email' => $student->transitionClass->teacher?->email_normalized,
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<int, array{id: string, family_name: string, given_name: string, birth_year: int, external_ref: ?string, class: string, school: string, teacher_email: ?string}>  $existing
     * @param  list<string>  $keys
     * @return array{id: string, family_name: string, given_name: string, birth_year: int, external_ref: ?string, class: string, school: string, teacher_email: ?string}|null
     */
    private function match(array $existing, array $keys): ?array
    {
        foreach ($keys as $key) {
            foreach ($existing as $student) {
                $values = ['external_ref' => $student['external_ref'], 'family_name' => $student['family_name'], 'given_name' => $student['given_name'], 'birth_year' => $student['birth_year'], 'class' => $student['class']];
                if (in_array($key, $this->keys($values), true)) {
                    return $student;
                }
            }
        }

        return null;
    }

    /**
     * Abweichungen gegenüber dem bestehenden Kind (nur Codes, keine Werte).
     *
     * @param  array{id: string, family_name: string, given_name: string, birth_year: int, external_ref: ?string, class: string, school: string, teacher_email: ?string}  $student
     * @param  array<string, string|int|null>  $values
     * @return list<string>
     */
    private function differences(array $student, array $values): array
    {
        $codes = [];
        foreach (['family_name', 'given_name', 'class', 'school', 'teacher_email'] as $field) {
            if (mb_strtolower((string) $student[$field]) !== mb_strtolower((string) ($values[$field] ?? ''))) {
                $codes[] = $field.'.changed';
            }
        }
        if ($student['birth_year'] !== $values['birth_year']) {
            $codes[] = 'birth_year.changed';
        }

        return $codes;
    }
}
