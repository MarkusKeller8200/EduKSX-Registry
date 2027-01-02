<?php

namespace App\Transition\Import;

use App\Models\ImportRow;
use App\Models\ImportRun;
use App\Models\TransitionStudent;
use App\Transition\Bista;
use App\Transition\Handover\HandoverFields;
use App\Transition\ImportStatus;
use App\Transition\RelationshipType;
use App\Transition\SocialSecurityNumbers;
use EduKSX\Core\Data\SocialSecurityNumber;
use Illuminate\Database\Eloquent\Collection;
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

        DB::transaction(function () use ($run, $map, $round, $headers): void {
            $rows = $run->rows()->orderBy('line_number')->get();
            foreach ($rows as $key => $row) {
                [$values, $codes, $warnings] = $this->mapRow($row->values, $map, $round->school_year_start, $headers);
                // vorbereitete Leerzeile (z. B. nur Schulgemeinde ausgefüllt): ohne Name, Vorname und Geburtsdatum weglassen
                if (($values['family_name'] ?? null) === null && ($values['given_name'] ?? null) === null && ($values['born_on'] ?? null) === null) {
                    $row->delete();
                    $rows->forget($key);

                    continue;
                }
                $row->forceFill([
                    'values' => $values,
                    'error_codes' => $codes === [] ? null : $codes,
                    'warning_codes' => $warnings === [] ? null : $warnings,
                ]);
            }
            $run->forceFill([
                'status' => ImportStatus::Preview,
                'column_map' => array_filter($map, fn (?int $index): bool => $index !== null),
                'row_count' => $rows->count(),
            ]);
            $this->evaluate($run, $rows);

            // Spaltennamen aus Escola sind fest (#896): Das Profil gilt weiter für die Dateien der Gemeinde
            if ($run->fromEscola()) {
                return;
            }
            // Spaltenprofil der Gemeinde: nur Spaltennamen (keine Werte)
            // (Felder ohne Schreibrecht behalten ihren Eintrag: Ihre Spalte hat dieser Lauf nie gesehen)
            $profile = array_intersect_key($run->municipality->import_column_map ?? [], array_flip(ImportGroups::fields($run->denied_groups ?? [])));
            foreach ($map as $field => $index) {
                if ($index !== null && isset($headers[$index])) {
                    $profile[$field] = $headers[$index];
                }
            }
            // Läufe und Profile von vor #1010 können noch eine AHV-Nummer als Spaltennamen tragen (Auflage 2500)
            $profile = array_filter($profile, fn (string $column): bool => ! ImportStarter::hasAhv($column));
            $run->municipality->forceFill(['import_column_map' => $profile])->save();
        });
    }

    /**
     * Unmittelbar vor der Übernahme nochmals mit dem Bestand abgleichen (#630): Seit «Daten prüfen» kann ein anderer Import
     * oder eine Erfassung von Hand dieselben Kinder angelegt haben. Speichert den neuen Befund an den Zeilen.
     *
     * Ein neu vorhandenes Schulhaus, eine Klasse oder LP zählt nicht als Änderung, solange die Zeile ohne neuen Hinweis und
     * ohne neuen Vorschlag zugeordnet wird; der Übernahme genügt dafür der eigene Abgleich.
     *
     * @return int|null Zeilen, deren Kind inzwischen erfasst ist; null = nichts Wesentliches geändert, die Übernahme darf laufen
     */
    public function recheck(ImportRun $run): ?int
    {
        $rows = $run->rows()->orderBy('line_number')->get();
        $before = [];
        foreach ($rows as $row) {
            $before[$row->id] = self::finding($row);
        }
        $this->evaluate($run, $rows);

        $changed = false;
        $recorded = 0;
        foreach ($rows as $row) {
            $old = $before[$row->id];
            $new = self::finding($row);
            $changed = $changed || $old['duplicate'] !== $new['duplicate'] || array_diff($new['notices'], $old['notices']) !== [];
            if ($row->duplicate_kind === 'existing' && $old['duplicate'][0] !== 'existing') {
                $recorded++;
            }
        }

        return $changed ? $recorded : null;
    }

    /**
     * Befund einer Zeile, soweit er sich mit dem Bestand ändern kann.
     *
     * @return array{duplicate: array{0: string|null, 1: string|null, 2: list<string>}, notices: list<string>}
     */
    private static function finding(ImportRow $row): array
    {
        return [
            'duplicate' => [$row->duplicate_kind, $row->existing_student_id, $row->difference_codes ?? []],
            'notices' => [
                ...array_values(array_intersect($row->warning_codes ?? [], ImportMatcher::WARNINGS)),
                ...array_values(array_filter(array_map(fn (array $match): ?string => $match['token'] ?? null, $row->matches ?? []))),
            ],
        ];
    }

    /**
     * Dubletten in der Liste und im Bestand, Abweichungen und Abgleich von Schulhaus, Klasse und KLP für alle Zeilen;
     * speichert Zeilen und Zähler. Läuft nach dem Zuordnen und nach jeder Korrektur, weil eine Zeile andere betreffen kann.
     *
     * @param  Collection<int, ImportRow>  $rows  nach Zeilennummer
     */
    private function evaluate(ImportRun $run, Collection $rows): void
    {
        $existing = $this->existingStudents($run);
        $matcher = new ImportMatcher($run->transition_round_id, $run->sending_municipality_id);
        $seen = [];
        foreach ($rows as $row) {
            $duplicateKind = null;
            $existingId = null;
            $differences = [];
            $matched = ['matches' => [], 'warnings' => []];
            // Hinweise des Abgleichs neu bestimmen, die übrigen bleiben
            $warnings = array_values(array_diff($row->warning_codes ?? [], ImportMatcher::WARNINGS));
            if (! $row->hasErrors()) {
                /** @var array<string, string|null> $values */
                $values = $row->values;
                $keys = $this->keys($values);
                // der Bestand geht vor: ein schon erfasstes Kind lässt sich nie «als eigenes Kind» importieren
                $student = $this->match($existing, $keys);
                if ($student !== null) {
                    $duplicateKind = 'existing';
                    $existingId = $student['id'];
                    $differences = $this->differences($student, $values);
                } elseif (array_intersect_key($seen, array_flip($keys)) !== []) {
                    $duplicateKind = 'in_file';
                }
                $seen += array_fill_keys($keys, true);
                $matched = $matcher->match($values);
                $warnings = array_values(array_unique([...$warnings, ...$matched['warnings']]));
            }
            // ein Entscheid gilt nur für den Stand, zu dem er getroffen wurde
            if ($row->duplicate_kind !== $duplicateKind || $row->existing_student_id !== $existingId || ($row->difference_codes ?? []) !== $differences) {
                $row->resolution = null;
            }
            $row->forceFill([
                'warning_codes' => $warnings === [] ? null : $warnings,
                'duplicate_kind' => $duplicateKind,
                'existing_student_id' => $existingId,
                'difference_codes' => $differences === [] ? null : $differences,
                'matches' => $matched['matches'] === [] ? null : $matched['matches'],
            ])->save();
        }
        $run->forceFill([
            'error_count' => $rows->filter(fn (ImportRow $row): bool => $row->hasErrors())->count(),
            'duplicate_count' => $rows->whereNotNull('duplicate_kind')->count(),
        ])->save();
    }

    /**
     * Felder einer Zeile, die sich im Assistenten korrigieren lassen (#627): Grunddaten, Schulhaus, Klasse und eine
     * erziehungsberechtigte Person sowie jedes Feld mit Fehler oder Hinweis. Nie besondere Angaben (K5, Auflage 1432) und
     * nie Feldgruppen ohne Schreibrecht (RS8).
     *
     * @return list<string>
     */
    public function correctable(ImportRun $run, ImportRow $row): array
    {
        $fields = ['family_name', 'given_name', 'born_on', 'school', 'class', 'guardian1_last_name', 'guardian1_first_name', 'guardian1_email'];
        foreach ([...($row->error_codes ?? []), ...($row->warning_codes ?? [])] as $code) {
            $field = explode('.', $code)[0];
            $fields = $field === 'teacher'
                ? [...$fields, 'teacher_family_name', 'teacher_given_name', 'teacher_email']
                : [...$fields, $field];
        }
        // weitere Angaben nur, wenn ein Fehler die Zeile aufhält: Die Eltern haben noch nicht zugestimmt (#1081)
        $errors = array_map(fn (string $code): string => explode('.', $code)[0], $row->error_codes ?? []);
        $closed = [...ImportGroups::fields(array_values(array_unique([...($run->denied_groups ?? []), 'special_details']))), ...array_diff(HandoverFields::delivered(), $errors)];

        return array_values(array_diff(array_intersect(ImportFields::keys(), $fields), $closed));
    }

    /**
     * Zeile korrigieren und die ganze Liste neu prüfen (#627). Geprüft wird jede Angabe wie aus der Datei; bleibt ein Fehler,
     * wird nichts gespeichert und je Feld gemeldet.
     *
     * @param  array<string, string|null>  $input  nur geänderte Felder
     * @return array<string, string> Feld → Meldung; leer = gespeichert
     */
    public function correct(ImportRun $run, ImportRow $row, array $input): array
    {
        $year = $run->round->school_year_start;
        /** @var array<string, string|null> $values */
        $values = $row->values;
        // die Zeile gilt mit dem Speichern als durchgesehen, auch wenn der Datei Spalten fehlten
        $codes = array_values(array_diff($row->error_codes ?? [], ['row.column_count', 'guardian.missing', 'guardian1_last_name.missing', 'guardian2_last_name.missing']));
        $warnings = $row->warning_codes ?? [];
        $errors = [];
        $other = fn (string $field): callable => fn (string $code): bool => explode('.', $code)[0] !== $field;
        foreach ($input as $field => $raw) {
            $definition = ImportFields::all()[$field];
            unset($values[$field.'_text']);
            [$new, $newCodes, $newWarnings] = $this->mapField($field, $definition, $this->clean($raw), $year);
            $values = $new + $values;
            $codes = [...array_values(array_filter($codes, $other($field))), ...$newCodes];
            $warnings = [...array_values(array_filter($warnings, $other($field))), ...$newWarnings];
            // was hier neu eingegeben ist, geht nie still verloren
            foreach ($newWarnings as $code) {
                if ($new[$field] === null && ! str_ends_with($code, '.unmapped')) {
                    $errors[$field] = ImportErrors::message($code);
                }
            }
        }
        [$values, $codes, $warnings] = $this->guardians($values, $codes, $warnings, $run->column_map ?? [], $run->source_columns);
        foreach ($codes as $code) {
            $field = explode('.', $code)[0];
            $errors[$field === 'guardian' ? 'guardian1_last_name' : $field] ??= ImportErrors::message($code);
        }
        if ($errors !== []) {
            return $errors;
        }
        DB::transaction(function () use ($run, $row, $values, $warnings, $input): void {
            $rows = $run->rows()->orderBy('line_number')->get();
            $target = $rows->firstWhere('id', $row->id);
            if (! $target instanceof ImportRow) {
                return;
            }
            $target->forceFill([
                'values' => $values,
                'error_codes' => null,
                'warning_codes' => $warnings === [] ? null : array_values(array_unique($warnings)),
                'resolution' => null,
                'corrected_fields' => array_values(array_unique([...($target->corrected_fields ?? []), ...array_keys($input)])),
            ]);
            $this->evaluate($run, $rows);
        });

        return [];
    }

    /**
     * Vergleich für eine mögliche Dublette (#627): die Grunddaten der Zeile neben dem bestehenden Kind bzw. der ersten gleichen
     * Zeile der Liste. Nur Name, Vorname, Geburtsdatum, Schulhaus und Klasse, nie weitere Personalien (Auflage 1681).
     *
     * @return array{line: int|null, fields: list<array{key: string, label: string, file: string|null, other: string|null, different: bool}>}|null
     */
    public function comparison(ImportRun $run, ImportRow $row): ?array
    {
        /** @var array<string, string|null> $values */
        $values = $row->values;
        $line = null;
        $other = null;
        if ($row->duplicate_kind === 'existing') {
            $other = collect($this->existingStudents($run))->firstWhere('id', $row->existing_student_id);
        } elseif ($row->duplicate_kind === 'in_file') {
            $keys = $this->keys($values);
            foreach ($run->rows()->where('line_number', '<', $row->line_number)->orderBy('line_number')->get() as $earlier) {
                /** @var array<string, string|null> $candidate */
                $candidate = $earlier->values;
                if (! $earlier->hasErrors() && array_intersect($keys, $this->keys($candidate)) !== []) {
                    [$line, $other] = [$earlier->line_number, $candidate];
                    break;
                }
            }
        }
        if ($other === null) {
            return null;
        }
        $fields = [];
        foreach (['family_name', 'given_name', 'born_on', 'school', 'class'] as $field) {
            $file = $values[$field] ?? null;
            $value = ($other[$field] ?? '') === '' ? null : (string) $other[$field];
            $fields[] = [
                'key' => $field, 'label' => ImportFields::label($field), 'file' => $file, 'other' => $value,
                // fehlt Schulhaus oder Klasse in der Liste, ist das keine Abweichung (freiwillig)
                'different' => ! ($file === null && in_array($field, ['school', 'class'], true)) && mb_strtolower((string) $file) !== mb_strtolower((string) $value),
            ];
        }

        return ['line' => $line, 'fields' => $fields];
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
            $index = $map[$field] ?? null;
            if ($index !== null && ! array_key_exists($index, $cells)) {
                $missingColumns = true;
            }
            [$new, $newCodes, $newWarnings] = $this->mapField($field, $definition, $index !== null ? $this->clean((string) ($cells[$index] ?? '')) : '', $schoolYearStart);
            $values = [...$values, ...$new];
            $codes = [...$codes, ...$newCodes];
            $warnings = [...$warnings, ...$newWarnings];
        }
        [$values, $codes, $warnings] = $this->guardians($values, $codes, $warnings, $map, $headers);
        if ($missingColumns) {
            $codes[] = 'row.column_count';
        }

        return [$values, array_values(array_unique($codes)), array_values(array_unique($warnings))];
    }

    private function clean(?string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) $value));
    }

    /**
     * Eine Angabe prüfen und umwandeln.
     *
     * @param  array{type: string, required: bool, max: int, store: string, reject?: array<string, string>, ...}  $definition
     * @return array{0: array<string, string|null>, 1: list<string>, 2: list<string>} Werte (mit Wortlaut), Fehler, Hinweise
     */
    private function mapField(string $field, array $definition, string $raw, int $schoolYearStart): array
    {
        // Zusatzfelder (#159 Teil B): ein falscher Wert wird nicht übernommen und nur gemeldet, die Zeile bleibt
        // Schulhaus, Klasse und KLP sind freiwillig (Paket I2): ein falscher Wert lässt die Zeile ebenfalls stehen
        $soft = in_array($definition['store'], ['personal', 'schooling', 'special', 'guardian_details', 'gender', 'isr', 'school', 'class', 'teacher'], true);
        $values = [];
        $codes = [];
        $warnings = [];
        if ($raw === '') {
            $values[$field] = null;
            if ($definition['required']) {
                $codes[] = $field.'.missing';
            }

            return [$values, $codes, $warnings];
        }
        if (mb_strlen($raw) > $definition['max']) {
            if ($soft) {
                $warnings[] = $field.'.too_long';
                $values[$field] = null;

                return [$values, $codes, $warnings];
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

        return [$values, $codes, $warnings];
    }

    /**
     * Erziehungsberechtigte einer Zeile prüfen und die Beziehung ergänzen; mindestens eine Person je Kind.
     *
     * @param  array<string, string|null>  $values
     * @param  list<string>  $codes
     * @param  list<string>  $warnings
     * @param  array<string, int|null>  $map
     * @param  list<string>  $headers
     * @return array{0: array<string, string|null>, 1: list<string>, 2: list<string>}
     */
    private function guardians(array $values, array $codes, array $warnings, array $map, array $headers): array
    {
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

        return [$values, $codes, $warnings];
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

        return Bista::missing(Bista::mask($plain) & SocialSecurityNumbers::counted());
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

    /** «m», «männlich», «Knabe» → male; «w», «weiblich», «Mädchen» → female; «d», «divers» → diverse; sonst null. */
    public static function gender(string $value): ?string
    {
        $normalized = ImportFields::normalize($value);

        return match (true) {
            in_array($normalized, ['m', 'maennlich', 'mann', 'knabe', 'junge', 'male', 'herr'], true) => 'male',
            in_array($normalized, ['w', 'f', 'weiblich', 'frau', 'maedchen', 'female'], true) => 'female',
            in_array($normalized, ['d', 'divers', 'diverse'], true) => 'diverse',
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

        foreach (RelationshipType::cases() as $type) {
            if ($normalized === ImportFields::normalize($type->label())) {
                return $type->value;
            }
        }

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
            // feste Reihenfolge: Bei schon doppelt erfassten Kindern trifft jede Prüfung dasselbe (#630)
            ->orderBy('id')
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
