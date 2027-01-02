<?php

namespace App\Transition\Import;

use App\Models\ImportRow;
use App\Models\ImportRun;
use App\Models\SendingSchool;
use App\Models\TransitionClass;
use App\Models\TransitionClassTeacher;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Models\TransitionStudentDetail;
use App\Models\TransitionTeacher;
use App\Transition\Delivery\DeliveredState;
use App\Transition\ImportStatus;
use App\Transition\NameKey;
use App\Transition\RelationshipType;
use App\Transition\SocialSecurityNumbers;
use EduKSX\Core\Data\DataChanges;
use Illuminate\Support\Facades\DB;

/**
 * Schritt «Übernehmen» (Stories A1–A3, U13 Vorausfüllen): fehlerfreie Zeilen in einer Transaktion übernehmen –
 * Kind mit Personalien und weiteren Angaben der Gemeindeliste (#159 Teil B), bis zu zwei Erziehungsberechtigte, Klasse
 * und Klassenlehrperson(en) –, Historie mit Quelle «import». Schulhaus, Klasse und KLP sind freiwillig und werden mit
 * dem Bestand abgeglichen (ImportMatcher, Paket I2); ohne Klasse bleibt das Kind «ohne Klasse». Bei bestehenden Kindern
 * füllt ein erneuter Import nur leere Angaben, überschreibt nie und löscht nichts (ExistingStudentFiller, Schlusstest); Dubletten in der Datei nur auf
 * ausdrücklichen Wunsch (Entscheid an der Zeile). Danach wird der Zwischenstand gelöscht; vom Import bleibt das Protokoll
 * ohne Namen (ImportReport, #627).
 */
final class ImportApplier
{
    /**
     * @param  list<string>  $acceptedSuggestions  bestätigte Vorschläge («!») für ähnliche Schulhäuser, Klassen und LP
     * @return array<string, int> Zähler students, guardians, schools, classes, teachers, skipped, completed, unassigned, bista_incomplete
     */
    public function apply(ImportRun $run, array $acceptedSuggestions = []): array
    {
        return DataChanges::withSource('import', fn (): array => DB::transaction(function () use ($run, $acceptedSuggestions): array {
            $counts = ['students' => 0, 'guardians' => 0, 'schools' => 0, 'classes' => 0, 'teachers' => 0, 'skipped' => 0, 'completed' => 0, 'unassigned' => 0, 'bista_incomplete' => 0];
            // Bestand jetzt neu lesen (nicht dem Stand der Vorschau trauen); neu Angelegtes kommt dazu
            $matcher = new ImportMatcher($run->transition_round_id, $run->sending_municipality_id);

            // Listen der Primarschulgemeinde (#1031): nur bei ihrem eigenen Import
            $delivered = DeliveredState::recording($run->transition_round_id, $run->sending_municipality_id);

            $lines = [];
            $run->rows()->orderBy('line_number')->each(function (ImportRow $row) use ($run, $acceptedSuggestions, $matcher, $delivered, &$counts, &$lines): void {
                $include = $row->willImport();
                $lines[] = ImportReport::line($row, $include);
                if (! $include) {
                    $counts['skipped']++;
                    if ($delivered !== null && $row->duplicate_kind === 'existing' && ! $row->hasErrors() && ($known = TransitionStudent::query()->find($row->existing_student_id)) !== null) {
                        // Klasse aus der Zeile, nie die geltende des Kindes: eine Umteilung der Sekundarschule bliebe sonst nicht verborgen
                        $class = $matcher->match(array_map(fn (string|int|null $value): ?string => (string) $value === '' ? null : (string) $value, $row->values))['matches']['class']['id'] ?? null;
                        $delivered->repeated($known, array_replace($row->values, self::place($class)));
                    }
                    if ($row->duplicate_kind === 'existing' && ! $row->hasErrors() && ExistingStudentFiller::fill($row)) {
                        $counts['completed']++;
                        $lines[array_key_last($lines)][1] = 'completed';
                    }

                    return;
                }
                $v = array_map(fn (string|int|null $value): string => (string) $value, $row->values);
                $nullable = fn (string $key): ?string => ($v[$key] ?? '') !== '' ? $v[$key] : null;
                $matches = $matcher->match(array_map(fn (string $value): ?string => $value === '' ? null : $value, $v))['matches'];
                $accepted = fn (string $type): ?string => isset($matches[$type]['token'], $matches[$type]['suggestion'])
                    && in_array($matches[$type]['token'], $acceptedSuggestions, true) ? $matches[$type]['suggestion'] : null;

                // Schulhaus: bestehend, bestätigter Vorschlag oder neu (Paket I2)
                $schoolId = null;
                if (isset($matches['school'])) {
                    $schoolId = $matches['school']['id'] ?? $accepted('school');
                    if ($schoolId === null) {
                        $school = SendingSchool::query()->create(['sending_municipality_id' => $run->sending_municipality_id, 'name' => $v['school']]);
                        $matcher->addSchool($school);
                        $schoolId = $school->id;
                        $counts['schools']++;
                    }
                }

                // Klasse: nur mit Schulhaus anlegen; ohne Schulhaus nur ein eindeutiger Treffer
                $classId = null;
                if (isset($matches['class'])) {
                    $kind = $matches['class']['kind'];
                    $classId = $matches['class']['id'] ?? $accepted('class');
                    if ($classId === null && $schoolId !== null && in_array($kind, ['new', 'similar'], true)) {
                        // neues Schulhaus in dieser Zeile: die Klasse kann schon aus einer früheren Zeile bestehen
                        $class = TransitionClass::query()->where('transition_round_id', $run->transition_round_id)
                            ->where('sending_school_id', $schoolId)->where('name_key', NameKey::normalize($v['class']))->first()
                            ?? TransitionClass::query()->create([
                                'transition_round_id' => $run->transition_round_id,
                                'sending_school_id' => $schoolId,
                                'name' => $v['class'],
                            ]);
                        if ($class->wasRecentlyCreated) {
                            $counts['classes']++;
                        }
                        $matcher->addClass($class);
                        $classId = $class->id;
                    }
                }

                // KLP: E-Mail zuerst; neu nur mit E-Mail und Name, an die Gemeinde gebunden (Entscheid 4)
                $teacherId = null;
                if (isset($matches['teacher'])) {
                    $teacherId = $matches['teacher']['id'] ?? $accepted('teacher');
                    if ($teacherId === null && $matches['teacher']['kind'] === 'new') {
                        $teacher = TransitionTeacher::query()->create([
                            'transition_round_id' => $run->transition_round_id,
                            'sending_municipality_id' => $run->sending_municipality_id,
                            'family_name' => $v['teacher_family_name'],
                            'given_name' => $v['teacher_given_name'],
                            'phone' => $nullable('teacher_phone'),
                            'email' => TransitionTeacher::normalizeEmail($v['teacher_email']),
                        ]);
                        $matcher->addTeacher($teacher);
                        $teacherId = $teacher->id;
                        $counts['teachers']++;
                    } elseif ($teacherId !== null) {
                        // bestehende LP ohne Gemeinde: an diese Gemeinde binden
                        TransitionTeacher::query()->whereKey($teacherId)->whereNull('sending_municipality_id')
                            ->update(['sending_municipality_id' => $run->sending_municipality_id]);
                    }
                }
                // Klassenlehrperson(en) der Klasse; eine zweite Adresse ergibt eine zweite Lehrperson (Stellenteilung)
                if ($classId !== null && $teacherId !== null) {
                    TransitionClassTeacher::query()->firstOrCreate([
                        'transition_class_id' => $classId,
                        'transition_teacher_id' => $teacherId,
                    ]);
                }

                $student = TransitionStudent::query()->create([
                    'transition_round_id' => $run->transition_round_id,
                    // ohne Klasse: «ohne Klasse», Gemeinde und Einschulung direkt am Kind (Paket I2)
                    'transition_class_id' => $classId,
                    'sending_municipality_id' => $run->sending_municipality_id,
                    'import_run_id' => $run->id,
                    'family_name' => $v['family_name'],
                    'given_name' => $v['given_name'],
                    'born_on' => $v['born_on'],
                    'social_security_number' => SocialSecurityNumbers::enabled() ? $nullable('social_security_number') : null,
                    'nationality_code' => $nullable('nationality_code'),
                    'first_language_code' => $nullable('first_language_code'),
                    'street_address' => $nullable('street_address'),
                    'postal_code' => $nullable('postal_code'),
                    'locality' => $nullable('locality'),
                    'phone' => $nullable('phone'),
                    'external_ref' => $nullable('external_ref'),
                ]);
                // Bezeichnung der zugeordneten Klasse, damit die Liste ihrem Umbenennen folgt; ohne Klasse bleibt der Text der Datei
                $delivered?->created($student, array_replace($row->values, self::place($classId)));
                $counts['students']++;
                if ($classId === null) {
                    $counts['unassigned']++;
                }
                if (ImportPreparer::bistaMissing($row->values) !== []) {
                    $counts['bista_incomplete']++;
                }

                // weitere Felder der Gemeindeliste (#159 Teil B): nur anlegen, wenn etwas da ist
                $block = fn (string $store): array => array_filter(
                    array_combine(ImportFields::stored($store), array_map($nullable, ImportFields::stored($store))),
                    fn (?string $value): bool => $value !== null,
                );
                $personal = $block('personal') + array_filter([
                    'nationality_text' => $nullable('nationality_code_text'),
                    'first_language_text' => $nullable('first_language_code_text'),
                ], fn (?string $value): bool => $value !== null);
                $special = $block('special') + array_filter(['isr_text' => $nullable('isr_text')], fn (?string $value): bool => $value !== null);
                $schooling = $block('schooling');
                if ($personal !== [] || $special !== [] || $schooling !== [] || $nullable('gender') !== null || $nullable('isr') !== null) {
                    TransitionStudentDetail::query()->create([
                        'transition_student_id' => $student->id,
                        'gender' => $nullable('gender'),
                        'isr' => $nullable('isr'),
                        'personal' => $personal === [] ? null : $personal,
                        'schooling' => $schooling === [] ? null : $schooling,
                        'special' => $special === [] ? null : $special,
                    ]);
                }

                // höchstens zwei Erziehungsberechtigte (Position 1 und 2)
                foreach ([1, 2] as $position) {
                    $prefix = 'guardian'.$position.'_';
                    if ($nullable($prefix.'last_name') === null) {
                        continue;
                    }
                    $details = [];
                    foreach (ImportFields::GUARDIAN_FIELDS as $name) {
                        if (ImportFields::all()[$prefix.$name]['store'] === 'guardian_details' && $nullable($prefix.$name) !== null) {
                            $details[$name] = $nullable($prefix.$name);
                        }
                    }
                    TransitionGuardian::query()->create([
                        'transition_student_id' => $student->id,
                        'import_run_id' => $run->id,
                        'position' => $position,
                        'relationship_type' => $nullable($prefix.'relationship') ?? RelationshipType::Guardian->value,
                        'last_name' => $v[$prefix.'last_name'],
                        'first_name' => $nullable($prefix.'first_name'),
                        'email' => $nullable($prefix.'email'),
                        'mobile_phone' => $nullable($prefix.'mobile_phone'),
                        'details' => $details === [] ? null : $details,
                    ]);
                    $counts['guardians']++;
                }
            });

            // Zwischenstand sofort löschen (Auflage 22)
            $run->rows()->delete();
            $run->forceFill([
                'status' => ImportStatus::Applied,
                'created_count' => $counts['students'],
                'bista_incomplete_count' => $counts['bista_incomplete'],
                'unassigned_count' => $counts['unassigned'],
                'report' => ['lines' => $lines],
                'applied_at' => now(),
            ])->save();

            return $counts;
        }));
    }

    /** Import verwerfen: Zwischenstand löschen, nichts übernehmen. */
    public function discard(ImportRun $run): void
    {
        DB::transaction(function () use ($run): void {
            $run->rows()->delete();
            $run->forceFill(['status' => ImportStatus::Discarded, 'discarded_at' => now()])->save();
        });
    }

    /** @return array<string, string|null> Bezeichnung und Zuordnung für die Kopie; leer ohne Klasse */
    private static function place(?string $classId): array
    {
        return $classId === null ? [] : DeliveredState::place(TransitionClass::query()->with('school')->findOrFail($classId));
    }
}
