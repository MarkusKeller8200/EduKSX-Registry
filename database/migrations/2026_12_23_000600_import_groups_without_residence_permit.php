<?php

use App\Transition\Import\ImportFields;
use EduKSX\Core\Data\DataChanges;
use EduKSX\Core\Data\DataClasses;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/*
| Import nach Feldgruppen (#322 Paket 5b): Der Lauf merkt sich abgewiesene Gruppen. Die Aufenthaltsbewilligung wird nicht mehr
| erfasst (DB-Standard RS7); gespeicherte Werte werden gezählt und gelöscht, auch in offenen Importen (Auflage 1424). Das
| Protokoll der Anwendung nennt nur die Zahlen. Das Löschen lässt sich nicht rückgängig machen.
*/
return new class extends Migration
{
    private const FIELD = 'residence_permit';

    public function up(): void
    {
        if (! Schema::hasColumn('import_runs', 'denied_groups')) {
            Schema::table('import_runs', fn (Blueprint $t) => $t->json('denied_groups')->nullable());
        }
        DB::transaction(function (): void {
            $students = $this->purgeDetails();
            $rows = $this->purgeRows();
            Log::info('Aufenthaltsbewilligung gelöscht (#322)', ['students' => $students, 'import_rows' => $rows]);
        });
    }

    public function down(): void
    {
        Schema::table('import_runs', fn (Blueprint $t) => $t->dropColumn('denied_groups'));
    }

    private function purgeDetails(): int
    {
        $count = 0;
        DB::table('transition_student_details')->whereNotNull('personal')->select(['id', 'organization_id', 'personal'])->orderBy('id')
            ->chunkById(200, function ($details) use (&$count): void {
                foreach ($details as $detail) {
                    $personal = $this->read($detail->personal);
                    if (! array_key_exists(self::FIELD, $personal)) {
                        continue;
                    }
                    unset($personal[self::FIELD]);
                    DB::table('transition_student_details')->where('id', $detail->id)->update([
                        'personal' => $personal === [] ? null : $this->write($personal),
                        'lock_version' => DB::raw('lock_version + 1'),   // eine offene Maske schreibt den alten Stand nicht zurück
                    ]);
                    // am Modell vorbei: Eintrag in der Historie ohne Wert (DB-Standard A7)
                    DataChanges::write('transition_student_details', $detail->id, 'updated', DataClasses::filterChanges('transition_student_details', ['personal' => ['old' => null, 'new' => null]]), $detail->organization_id, true);
                    $count++;
                }
            });

        return $count;
    }

    /** Offene Importe: vor der Zuordnung stehen die Zellen nach Spalte, danach nach Feld. */
    private function purgeRows(): int
    {
        $columns = [];
        foreach (DB::table('import_runs')->whereIn('status', ['mapping', 'preview'])->get(['id', 'source_columns']) as $run) {
            $headers = json_decode((string) $run->source_columns, true);
            $columns[$run->id] = array_keys(array_filter(is_array($headers) ? $headers : [], fn (mixed $header): bool => is_string($header) && ImportFields::isForbiddenColumn($header)));
        }
        $count = 0;
        DB::table('import_rows')->whereIn('import_run_id', array_keys($columns))->select(['id', 'import_run_id', 'values'])->orderBy('id')
            ->chunkById(200, function ($rows) use ($columns, &$count): void {
                foreach ($rows as $row) {
                    $values = $this->read($row->values);
                    $clean = $values;
                    unset($clean[self::FIELD]);
                    if (array_is_list($clean)) {
                        foreach ($columns[$row->import_run_id] as $index) {
                            if (($clean[$index] ?? '') !== '') {
                                $clean[$index] = '';
                            }
                        }
                    }
                    if ($clean !== $values) {
                        DB::table('import_rows')->where('id', $row->id)->update(['values' => $this->write($clean)]);
                        $count++;
                    }
                }
            });

        return $count;
    }

    /** @return array<int|string, mixed> */
    private function read(mixed $value): array
    {
        $data = is_string($value) && $value !== '' ? json_decode(Crypt::decryptString($value), true) : [];

        return is_array($data) ? $data : [];
    }

    /** @param  array<int|string, mixed>  $data */
    private function write(array $data): string
    {
        return Crypt::encryptString((string) json_encode($data));
    }
};
