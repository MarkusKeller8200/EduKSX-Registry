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
use App\Transition\ImportStatus;
use App\Transition\RelationshipType;
use EduKSX\Core\Data\DataChanges;
use Illuminate\Support\Facades\DB;

/**
 * Schritt «Übernehmen» (Stories A1–A3, U13 Vorausfüllen): fehlerfreie Zeilen in einer Transaktion übernehmen –
 * Kind mit Personalien und weiteren Angaben der Gemeindeliste (#159 Teil B), bis zu zwei Erziehungsberechtigte, Klasse
 * und Klassenlehrperson(en) –, Historie mit Quelle
 * «import». Bestehende Kinder werden nicht verändert und nichts wird gelöscht (erneuter Import ergänzt nur); Dubletten
 * in der Datei nur auf ausdrücklichen Wunsch. Danach wird der Zwischenstand gelöscht.
 */
final class ImportApplier
{
    /**
     * @param  list<string>  $includeDuplicateRowIds  Zeilen mit Dublette in der Datei, die trotzdem übernommen werden
     * @return array<string, int> Zähler students, guardians, classes, teachers, skipped
     */
    public function apply(ImportRun $run, array $includeDuplicateRowIds = []): array
    {
        return DataChanges::withSource('import', fn (): array => DB::transaction(function () use ($run, $includeDuplicateRowIds): array {
            $counts = ['students' => 0, 'guardians' => 0, 'classes' => 0, 'teachers' => 0, 'skipped' => 0];
            /** @var array<string, SendingSchool> $schools */
            $schools = [];
            /** @var array<string, TransitionTeacher> $teachers */
            $teachers = [];
            /** @var array<string, TransitionClass> $classes */
            $classes = [];

            $run->rows()->orderBy('line_number')->each(function (ImportRow $row) use ($run, $includeDuplicateRowIds, &$counts, &$schools, &$teachers, &$classes): void {
                $include = ! $row->hasErrors()
                    && ($row->duplicate_kind === null || ($row->duplicate_kind === 'in_file' && in_array($row->id, $includeDuplicateRowIds, true)));
                if (! $include) {
                    $counts['skipped']++;

                    return;
                }
                $v = array_map(fn (string|int|null $value): string => (string) $value, $row->values);
                $nullable = fn (string $key): ?string => ($v[$key] ?? '') !== '' ? $v[$key] : null;

                $schoolKey = mb_strtolower($v['school']);
                $schools[$schoolKey] ??= SendingSchool::query()->firstOrCreate(
                    ['sending_municipality_id' => $run->sending_municipality_id, 'name' => $v['school']],
                );

                $email = TransitionTeacher::normalizeEmail($v['teacher_email']);
                if (! isset($teachers[$email])) {
                    $teacher = TransitionTeacher::query()
                        ->where('transition_round_id', $run->transition_round_id)
                        ->where('email_normalized', $email)
                        ->first();
                    if ($teacher === null) {
                        $teacher = TransitionTeacher::query()->create([
                            'transition_round_id' => $run->transition_round_id,
                            'family_name' => $v['teacher_family_name'],
                            'given_name' => $v['teacher_given_name'],
                            'phone' => $nullable('teacher_phone'),
                            'email' => $email,
                        ]);
                        $counts['teachers']++;
                    }
                    $teachers[$email] = $teacher;
                }

                $classKey = $schools[$schoolKey]->id.'|'.mb_strtolower($v['class']);
                if (! isset($classes[$classKey])) {
                    $class = TransitionClass::query()
                        ->where('transition_round_id', $run->transition_round_id)
                        ->where('sending_school_id', $schools[$schoolKey]->id)
                        ->where('name', $v['class'])
                        ->first();
                    if ($class === null) {
                        $class = TransitionClass::query()->create([
                            'transition_round_id' => $run->transition_round_id,
                            'sending_school_id' => $schools[$schoolKey]->id,
                            'name' => $v['class'],
                        ]);
                        $counts['classes']++;
                    }
                    $classes[$classKey] = $class;
                }
                // Klassenlehrperson(en) der Klasse; eine zweite Adresse ergibt eine zweite Lehrperson (Stellenteilung)
                TransitionClassTeacher::query()->firstOrCreate([
                    'transition_class_id' => $classes[$classKey]->id,
                    'transition_teacher_id' => $teachers[$email]->id,
                ]);

                $student = TransitionStudent::query()->create([
                    'transition_round_id' => $run->transition_round_id,
                    'transition_class_id' => $classes[$classKey]->id,
                    'import_run_id' => $run->id,
                    'family_name' => $v['family_name'],
                    'given_name' => $v['given_name'],
                    'born_on' => $v['born_on'],
                    'social_security_number' => $nullable('social_security_number'),
                    'nationality_code' => $nullable('nationality_code'),
                    'first_language_code' => $nullable('first_language_code'),
                    'street_address' => $nullable('street_address'),
                    'postal_code' => $nullable('postal_code'),
                    'locality' => $nullable('locality'),
                    'phone' => $nullable('phone'),
                    'external_ref' => $nullable('external_ref'),
                ]);
                $counts['students']++;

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
}
