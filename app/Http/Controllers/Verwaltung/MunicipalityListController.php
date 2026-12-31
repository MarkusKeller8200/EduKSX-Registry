<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\AccountRights;
use App\Auth\PurposeConfirmation;
use App\Http\Controllers\Controller;
use App\Models\SendingMunicipality;
use App\Models\TransitionRound;
use App\Models\User;
use App\Support\MemoryXlsx;
use App\Support\Organization;
use App\Support\SchoolYear;
use App\Transition\Lists\StaffTable;
use App\Transition\Lists\StudentTable;
use App\Transition\RoundStatus;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * Register «Lernende» und «Personal» einer Schulgemeinde (#1029, U187, Auflagen 2630–2643), nur auf Abruf und nur per POST: nichts steht in
 * der Seite, im Verlauf oder im Zwischenspeicher. AHV-Nummer und besondere Angaben, in Anzeige und Datei, nur nach einer neuen
 * Bestätigung für genau diesen Abruf. Rechte an der Route.
 *
 * @phpstan-import-type Column from StudentTable
 * @phpstan-import-type Row from StudentTable
 */
class MunicipalityListController extends Controller
{
    private const HEADERS = ['Cache-Control' => 'no-store, private'];

    /** AHV-Nummer (K3) und besondere Angaben (K5) in diesen Listen */
    public const PROTECTED = ['student_lists.read_ahv_sensitive', 'student_lists.read_special_details'];

    public function students(Request $request, SendingMunicipality $municipality, TransitionRound $round): JsonResponse
    {
        $this->assertCurrent($round);

        return response()->json(StudentTable::read($this->user($request), $municipality, $round, 'list'), headers: self::HEADERS);
    }

    public function protected(Request $request, SendingMunicipality $municipality, TransitionRound $round): JsonResponse
    {
        $this->assertCurrent($round);
        $purpose = "students.view:{$municipality->id}:{$round->id}";
        if (! PurposeConfirmation::consume($request, $purpose)) {
            return PurposeConfirmation::ask($request, $purpose);
        }

        return response()->json(StudentTable::readProtected($this->user($request), $municipality, $round, 'list'), headers: self::HEADERS);
    }

    public function exportStudents(Request $request, SendingMunicipality $municipality, TransitionRound $round): Response|JsonResponse
    {
        $this->assertCurrent($round);
        $data = $request->validate(['all' => ['required', 'boolean'], 'protected' => ['required', 'boolean']]);
        $all = (bool) $data['all'];
        $protected = (bool) $data['protected'];
        $user = $this->user($request);
        $purpose = "students.export:{$municipality->id}:{$round->id}:".($all ? 'all' : 'main').($protected ? ':protected' : '');
        abort_unless(! $protected || AccountRights::granted($user, ...self::PROTECTED), 403);
        if (! PurposeConfirmation::consume($request, $purpose)) {
            return PurposeConfirmation::ask($request, $purpose);
        }
        $table = StudentTable::read($user, $municipality, $round, 'export', ! $all);
        if ($protected) {
            $more = StudentTable::readProtected($user, $municipality, $round, 'export');
            $byId = array_column($more['rows'], null, 'id');
            // zwei Abfragen: Wer dazwischen wegfällt, hat keine geschützten Angaben in der Datei
            $table = [
                'columns' => [...$table['columns'], ...$more['columns']],
                'rows' => array_map(fn (array $row): array => $row + ($byId[$row['id']] ?? []), $table['rows']),
            ];
        }
        $this->record('student_lists.exported', $municipality, $round, count($table['rows']), ['scope' => $all ? 'all' : 'main', 'protected' => $protected]);

        return $this->file('Lernende', 'lernende', $round, $table);
    }

    public function staff(Request $request, SendingMunicipality $municipality, TransitionRound $round, StaffTable $staff): JsonResponse
    {
        $this->assertCurrent($round);
        $table = $staff->read($municipality, $round, false);
        $this->record('municipality_staff.listed', $municipality, $round, count($table['rows']));

        return response()->json($table, headers: self::HEADERS);
    }

    public function exportStaff(Request $request, SendingMunicipality $municipality, TransitionRound $round, StaffTable $staff): Response|JsonResponse
    {
        $this->assertCurrent($round);
        $purpose = "staff.export:{$municipality->id}:{$round->id}";
        if (! PurposeConfirmation::consume($request, $purpose)) {
            return PurposeConfirmation::ask($request, $purpose);
        }
        $table = $staff->read($municipality, $round, true);
        $this->record('municipality_staff.exported', $municipality, $round, count($table['rows']));

        return $this->file('Personal', 'personal', $round, $table);
    }

    /** Wie die Seite: abgeschlossene Einschulungen erscheinen nicht (Auflage 2641). */
    private function assertCurrent(TransitionRound $round): void
    {
        abort_if($round->status === RoundStatus::Closed, 404);
    }

    /** @param  array<string, string|bool>  $more */
    private function record(string $action, SendingMunicipality $municipality, TransitionRound $round, int $count, array $more = []): void
    {
        SecurityLog::record($action, Organization::id(), ['municipality_id' => $municipality->id, 'round_id' => $round->id, 'count' => $count] + $more);
    }

    /** @param  array{columns: list<Column>, rows: list<Row>}  $table */
    private function file(string $sheet, string $name, TransitionRound $round, array $table): Response
    {
        $rows = array_map(fn (array $row): array => array_map(fn (array $column): string|int|null => $row[$column['key']] ?? null, $table['columns']), $table['rows']);
        $year = Str::slug(str_replace(['/', "\u{00A0}"], ['-', ' '], SchoolYear::format($round->school_year_start)));

        return response(MemoryXlsx::bytes($sheet, $table['columns'], $rows), 200, self::HEADERS + [
            'Content-Type' => MemoryXlsx::MIME,
            'Content-Disposition' => 'attachment; filename="'.$name.'-'.$year.'.xlsx"',
        ]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
