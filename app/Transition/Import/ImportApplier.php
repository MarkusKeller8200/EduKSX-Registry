<?php

namespace App\Transition\Import;

use App\Models\ImportRow;
use App\Models\ImportRun;
use App\Models\SendingSchool;
use App\Models\TransitionClass;
use App\Models\TransitionStudent;
use App\Models\TransitionTeacher;
use App\Transition\ImportStatus;
use EduKSX\Core\Data\DataChanges;
use Illuminate\Support\Facades\DB;

/**
 * Schritt «Übernehmen» (Stories A1–A3): fehlerfreie Zeilen in einer Transaktion übernehmen, Historie mit Quelle
 * «import». Bestehende Kinder werden nicht verändert und nichts wird gelöscht (erneuter Import ergänzt nur); Dubletten
 * in der Datei nur auf ausdrücklichen Wunsch. Danach wird der Zwischenstand gelöscht.
 */
final class ImportApplier
{
    /**
     * @param  list<string>  $includeDuplicateRowIds  Zeilen mit Dublette in der Datei, die trotzdem übernommen werden
     * @return array<string, int> Zähler students, classes, teachers, skipped
     */
    public function apply(ImportRun $run, array $includeDuplicateRowIds = []): array
    {
        return DataChanges::withSource('import', fn (): array => DB::transaction(function () use ($run, $includeDuplicateRowIds): array {
            $counts = ['students' => 0, 'classes' => 0, 'teachers' => 0, 'skipped' => 0];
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
                $phone = $v['teacher_phone'] ?? '';
                $ref = $v['external_ref'] ?? '';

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
                            'phone' => $phone !== '' ? $phone : null,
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
                            'responsible_teacher_id' => $teachers[$email]->id,
                            'name' => $v['class'],
                        ]);
                        $counts['classes']++;
                    } elseif ($class->responsible_teacher_id === null) {
                        $class->forceFill(['responsible_teacher_id' => $teachers[$email]->id])->save();
                    }
                    $classes[$classKey] = $class;
                }

                TransitionStudent::query()->create([
                    'transition_round_id' => $run->transition_round_id,
                    'transition_class_id' => $classes[$classKey]->id,
                    'import_run_id' => $run->id,
                    'family_name' => $v['family_name'],
                    'given_name' => $v['given_name'],
                    'birth_year' => (int) $v['birth_year'],
                    'external_ref' => $ref !== '' ? $ref : null,
                ]);
                $counts['students']++;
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
