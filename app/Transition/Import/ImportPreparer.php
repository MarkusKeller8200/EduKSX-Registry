<?php

namespace App\Transition\Import;

use App\Models\ImportRow;
use App\Models\ImportRun;
use App\Models\TransitionStudent;
use App\Transition\Bista;
use App\Transition\ImportStatus;
use App\Transition\RelationshipType;
use EduKSX\Core\Data\SocialSecurityNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Schritt «Spalten zuordnen» → «Vorschau» (Stories A1–A3, Formular der Sekundarschule): Zeilen auf die Felder der Allowlist
 * kürzen (übrige Spalten werden verworfen), nach Typ prüfen, Dubletten in der Datei und gegenüber bestehenden Kindern
 * der Einschulung und Gemeinde erkennen. Schlüssel: externe ID, sonst Name + Vorname + Geburtsdatum (Paket I2) – nie die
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
        // Abgleich Schulhaus/Klasse/KLP mit dem Bestand der Gemeinde (#159 Teil B, Paket I2)
        $matcher = new ImportMatcher($run->transition_round_id, $run->sending_municipality_id);
        $seen = [];
        $errors = 0;
        $duplicates = 0;
        $skipped = 0;

        DB::transaction(function () use ($run, $map, $round, $headers, $existing, $matcher, &$seen, &$errors, &$duplicates, &$skipped): void {
            $run->rows()->orderBy('line_number')->each(function (ImportRow $row) use ($map, $round, $headers, $existing, $matcher, &$seen, &$errors, &$duplicates, &$skipped): void {
                [$values, $codes, $warnings] = $this->mapRow($row->values, $map, $round->school_year_start, $headers);
                // vorbereitete Leerzeile (z. B. nur Schulgemeinde ausgefüllt): ohne Name, Vorname und Geburtsdatum weglassen
                if (($values['family_name'] ?? null) === null && ($values['given_name'] ?? null) === null && ($values['born_on'] ?? null) === null) {
                    $row->delete();
                    $skipped++;

                    return;
                }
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
                $matched = $codes === [] ? $matcher->match($values) : ['matches' => [], 'warnings' => []];
                $warnings = array_values(array_unique([...$warnings, ...$matched['warnings']]));
                $row->forceFill([
                    'values' => $values,
                    'error_codes' => $codes === [] ? null : $codes,
                    'warning_codes' => $warnings === [] ? null : $warnings,
                    'duplicate_kind' => $duplicateKind,
                    'existing_student_id' => $existingId,
                    'difference_codes' => $differences === [] ? null : $differences,
                    'matches' => $matched['matches'] === [] ? null : $matched['matches'],
                ])->save();
            });

            $run->forceFill([
                'status' => ImportStatus::Preview,
                'column_map' => array_filter($map, fn (?int $index): bool => $index !== null),
                'row_count' => max(0, $run->row_count - $skipped),
                'error_count' => $errors,
                'duplicate_count' => $duplicates,
            ])->save();

            // Spaltenprofil der Gemeinde: nur Spaltennamen (keine Werte)
            // (Felder ohne Schreibrecht behalten ihren Eintrag: Ihre Spalte hat dieser Lauf nie gesehen)
            $profile = array_intersect_key($run->municipality->import_column_map ?? [], array_flip(ImportGroups::fields($run->denied_groups ?? [])));
            foreach ($map as $field => $index) {
                if ($index !== null && isset($headers[$index])) {
                    $profile[$field] = $headers[$index];
                }
            }
            $run->municipality->forceFill(['import_column_map' => $profile])->save();
        });
    }

    /**
     * Felder, deren Spalte nach Inhalt nicht zum Typ passt (#159 Teil B, «!»): weniger als die Hälfte der ersten
     * 50 gefüllten Zellen lässt sich als Datum, AHV-Nummer, E-Mail, Geschlecht oder Ja/Nein lesen. Gibt nur
     * Feldschlüssel zurück, nie Werte.
     *
     * @param  array<string, int|null>  $map
     * @return list<string>
     */
    public function contentMismatches(ImportRun $run, array $map): array
    {
        $checked = ['date', 'any_date', 'ahv', 'email', 'gender', 'yesno'];
        $fields = array_filter(ImportFields::all(), fn (array $f, string $key): bool => in_array($f['type'], $checked, true) && ($map[$key] ?? null) !== null, ARRAY_FILTER_USE_BOTH);
        if ($fields === []) {
            return [];
        }
        $samples = [];
        foreach ($run->rows()->orderBy('line_number')->limit(50)->get() as $row) {
            foreach ($fields as $key => $field) {
                $raw = trim((string) ($row->values[$map[$key]] ?? ''));
                if ($raw !== '') {
                    $samples[$key][] = $raw;
                }
            }
        }
        $mismatches = [];
        foreach ($samples as $key => $values) {
            $type = $fields[$key]['type'];
            $ok = count(array_filter($values, fn (string $value): bool => match ($type) {
                'date', 'any_date' => $this->date($value) !== null,
                'ahv' => SocialSecurityNumber::normalize($value) !== null,
                'email' => filter_var(Str::lower($value), FILTER_VALIDATE_EMAIL) !== false,
                'gender' => self::gender($value) !== null,
                default => self::yesNo($value) !== null,
            }));
            if ($ok * 2 < count($values)) {
                $mismatches[] = $key;
            }
        }

        return $mismatches;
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
        foreach (ImportFields::all() as $field => $definition) {
            // Zusatzfelder (#159 Teil B): ein falscher Wert wird nicht übernommen und nur gemeldet, die Zeile bleibt
            // Schulhaus, Klasse und KLP sind freiwillig (Paket I2): ein falscher Wert lässt die Zeile ebenfalls stehen
            $soft = in_array($definition['store'], ['personal', 'schooling', 'special', 'guardian_details', 'gender', 'isr', 'school', 'class', 'teacher'], true);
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
                if ($soft) {
                    $warnings[] = $field.'.too_long';
                    $values[$field] = null;

                    continue;
                }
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
                    // Beziehung: unbekannter Wortlaut → «Erziehungsberechtigte:r» (nie aus der Spalte raten)
                    if ($definition['type'] === 'relationship') {
                        $warnings[] = $field.'.'.$problem;
                        $value = RelationshipType::Guardian->value;
                    } elseif ($soft || $definition['type'] === 'ahv') {
                        // AHV in falschem Format: Hinweis, Zeile bleibt (Plan 3.5)
                        $warnings[] = $field.'.'.$problem;
                        $value = null;
                    } else {
                        $codes[] = $field.'.'.$problem;
                    }
                }
                if ($warning !== null) {
                    $warnings[] = $field.'.'.$warning;
                }
                // Wortlaut behalten (Nationalität, Erstsprache, ISR): Escola braucht ihn, auch wenn kein Code passt
                if (in_array($definition['type'], ['country', 'language', 'isr'], true)) {
                    $values[$field.'_text'] = $raw;
                }
            }
            $values[$field] = $value;
        }

        foreach (['guardian1', 'guardian2'] as $guardian) {
            // eine Person gilt als angegeben, wenn Name, Vorname oder ein Kontakt da ist (Adresse allein genügt nicht)
            $given = array_filter(['last_name', 'first_name', 'email', 'mobile_phone', 'phone', 'work_phone', 'work_email'],
                fn (string $f): bool => ($values[$guardian.'_'.$f] ?? null) !== null);
            if ($given === []) {
                foreach (ImportFields::GUARDIAN_FIELDS as $f) {
                    $values[$guardian.'_'.$f] = null;
                }
                $warnings = array_values(array_diff($warnings, [$guardian.'_relationship.invalid']));

                continue;
            }
            if (($values[$guardian.'_last_name'] ?? null) === null) {
                $codes[] = $guardian.'_last_name.missing';
            }
            // nur bei leerer Zelle aus der Spalte ableiten (Vorlage: A = Mutter, B = Vater)
            if (($values[$guardian.'_relationship'] ?? null) === null) {
                $index = $map[$guardian.'_last_name'] ?? null;
                $values[$guardian.'_relationship'] = $this->relationshipFromHeader($index !== null ? ($headers[$index] ?? '') : '');
            }
        }

        // mindestens eine erziehungsberechtigte Person je Kind (Vorlage der Sek, Plan 3.4)
        if (($values['guardian1_last_name'] ?? null) === null && ($values['guardian2_last_name'] ?? null) === null
            && ! in_array('guardian1_last_name.missing', $codes, true) && ! in_array('guardian2_last_name.missing', $codes, true)) {
            $codes[] = 'guardian.missing';
        }

        if ($missingColumns) {
            $codes[] = 'row.column_count';
        }

        return [$values, array_values(array_unique($codes)), array_values(array_unique($warnings))];
    }

    /**
     * BISTA-Pflichtfelder, die in dieser Zeile fehlen (#159 Teil B); eine AHV-Nummer mit falscher Prüfziffer gilt als
     * fehlend, ISR «nein» als gefüllt (App\Transition\Bista). Nur Feldschlüssel, keine Werte.
     *
     * @param  array<array-key, mixed>  $values
     * @return list<string>
     */
    public static function bistaMissing(array $values): array
    {
        $plain = [];
        foreach (ImportFields::BISTA as $field) {
            $value = $values[$field] ?? null;
            $plain[$field] = is_scalar($value) ? (string) $value : null;
        }

        return Bista::missing(Bista::mask($plain));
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
            case 'any_date':
                $date = $this->date($value);

                return $date === null ? [null, 'invalid', null] : [$date, null, null];
            case 'email':
                $email = Str::lower($value);

                return [$email, filter_var($email, FILTER_VALIDATE_EMAIL) === false ? 'invalid' : null, null];
            case 'ahv':
                // Core (#161): falsches Format → nicht übernehmen; falsche Prüfziffer → Hinweis, die Zeile bleibt
                $problem = SocialSecurityNumber::problem($value);
                if ($problem === SocialSecurityNumber::FORMAT) {
                    return [null, 'invalid', null];
                }

                return [SocialSecurityNumber::format($value), null, $problem === SocialSecurityNumber::CHECK_DIGIT ? 'check_digit' : null];
            case 'country':
                // Name oder Code; ohne Code bleibt der Name als Text (Hinweis)
                $code = CodeLists::country($value);

                return [$code, null, $code === null ? 'unmapped' : null];
            case 'language':
                $code = CodeLists::language($value);

                return [$code, null, $code === null ? 'unmapped' : null];
            case 'relationship':
                $relationship = $this->relationship($value);

                return $relationship === null ? [null, 'invalid', null] : [$relationship, null, null];
            case 'gender':
                $gender = self::gender($value);

                return $gender === null ? [null, 'invalid', null] : [$gender, null, null];
            case 'yesno':
                $yes = self::yesNo($value);

                return $yes === null ? [null, 'invalid', null] : [$yes, null, null];
            case 'isr':
                // Ja/Nein oder Text wie «keine integrierte Sonderschulung»; ein anderer Text gilt als «ja» (Hinweis)
                $yes = self::yesNo($value);
                if ($yes !== null) {
                    return [$yes, null, null];
                }
                $normalized = ImportFields::normalize($value);
                if (str_starts_with($normalized, 'kein') || str_starts_with($normalized, 'nicht')) {
                    return ['no', null, null];
                }

                return ['yes', null, 'interpreted'];
            default:
                return [$value, null, null];
        }
    }

    /** «m», «männlich», «Knabe» → male; «w», «weiblich», «Mädchen» → female; sonst null. */
    public static function gender(string $value): ?string
    {
        $normalized = ImportFields::normalize($value);

        return match (true) {
            in_array($normalized, ['m', 'maennlich', 'mann', 'knabe', 'junge', 'male', 'herr'], true) => 'male',
            in_array($normalized, ['w', 'f', 'weiblich', 'frau', 'maedchen', 'female'], true) => 'female',
            default => null,
        };
    }

    /** «Ja», «x», «1», «true» → yes; «Nein», «0», «-» → no; sonst null. */
    public static function yesNo(string $value): ?string
    {
        $normalized = ImportFields::normalize($value);
        if ($normalized === '' && trim($value) === '-') {
            return 'no';
        }

        return match (true) {
            in_array($normalized, ['ja', 'j', 'yes', 'y', 'x', '1', 'true', 'wahr'], true) => 'yes',
            in_array($normalized, ['nein', 'n', 'no', '0', 'false', 'falsch'], true) => 'no',
            default => null,
        };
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

        [$scope] = ImportFields::split($header);
        // Vorlage der Sek: «A_» ist immer die Mutter, «B_» immer der Vater
        if (preg_match('/^[AB][_\s]/u', trim($header)) === 1) {
            return $scope === 'guardian1' ? RelationshipType::Mother->value : RelationshipType::Father->value;
        }

        return match (true) {
            str_contains($normalized, 'mutter') => RelationshipType::Mother->value,
            str_contains($normalized, 'vater') => RelationshipType::Father->value,
            default => RelationshipType::Guardian->value,
        };
    }

    /**
     * Schlüssel für Dubletten: externe ID und Name + Vorname + Geburtsdatum (nie die AHV-Nummer). Ohne Klasse, weil die
     * Klasse freiwillig ist (Paket I2): dasselbe Kind ohne bzw. mit Klasse ist eine Dublette, die Klasse eine Abweichung.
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
            // Gemeinde direkt am Kind: auch Kinder ohne Klasse (Paket I2)
            ->where('sending_municipality_id', $run->sending_municipality_id)
            ->with(['transitionClass.school'])
            ->get()
            ->map(fn (TransitionStudent $student): array => [
                'id' => $student->id,
                'family_name' => $student->family_name,
                'given_name' => $student->given_name,
                'born_on' => $student->born_on->toDateString(),
                'external_ref' => $student->external_ref,
                'class' => (string) $student->transitionClass?->name,
                'school' => $student->schoolName(),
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
            // fehlende Klasse bzw. fehlendes Schulhaus in der Datei ist keine Abweichung (freiwillig, Paket I2)
            if (in_array($field, ['class', 'school'], true) && ($values[$field] ?? null) === null) {
                continue;
            }
            if (mb_strtolower($student[$field]) !== mb_strtolower((string) ($values[$field] ?? ''))) {
                $codes[] = $field.'.changed';
            }
        }

        return $codes;
    }
}
