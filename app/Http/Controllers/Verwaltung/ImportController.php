<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Models\ImportRow;
use App\Models\ImportRun;
use App\Models\SendingMunicipality;
use App\Models\TransitionRound;
use App\Support\Organization;
use App\Transition\Import\ImportApplier;
use App\Transition\Import\ImportErrors;
use App\Transition\Import\ImportFields;
use App\Transition\Import\ImportFileException;
use App\Transition\Import\ImportPreparer;
use App\Transition\Import\ImportStarter;
use App\Transition\ImportStatus;
use App\Transition\RoundStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Import der Schülerliste einer Kreisgemeinde (Stories A1–A3, Bildschirme V3–V5): Datei → Spalten zuordnen → Vorschau
 * mit Fehlern und Dubletten → übernehmen oder verwerfen. Die Datei wird nur aus dem PHP-Temp gelesen und nie
 * gespeichert (Datenschutz-Auflage 22); die Fehlerliste zum Herunterladen enthält keine Namen (Auflage 23).
 */
class ImportController extends Controller
{
    /** Zeilen der Vorschau ohne Fehler und Dubletten, die angezeigt werden (UI-Plan V5). */
    private const PREVIEW_ROWS = 20;

    public function create(TransitionRound $round): Response
    {
        return Inertia::render('verwaltung/import/create', [
            'round' => ['id' => $round->id, 'name' => $round->name, 'closed' => $round->status === RoundStatus::Closed],
            // archivierte Gemeinden (Administration › Primarschulgemeinden, #44) nicht mehr zur Wahl
            'municipalities' => SendingMunicipality::query()->whereNull('archived_at')->orderBy('sort_order')->orderBy('name')->get(['id', 'name'])
                ->map(fn (SendingMunicipality $m): array => ['id' => $m->id, 'name' => $m->name])->values()->all(),
            'maxKilobytes' => (int) config('registry.import.max_kilobytes', 2048),
            'maxRows' => (int) config('registry.import.max_rows', 2000),
        ]);
    }

    public function store(Request $request, TransitionRound $round, ImportStarter $starter): RedirectResponse
    {
        if ($round->status === RoundStatus::Closed) {
            throw ValidationException::withMessages(['file' => 'Die Einschulung ist abgeschlossen. Ein Import ist nicht mehr möglich.']);
        }
        $data = $request->validate([
            'sending_municipality_id' => [
                'nullable', 'required_without:new_municipality_name', 'uuid',
                Rule::exists('sending_municipalities', 'id')->where('organization_id', Organization::id())->whereNull('archived_at'),
            ],
            'new_municipality_name' => ['nullable', 'required_without:sending_municipality_id', 'string', 'max:120'],
            'file' => ['required', 'file', 'max:'.(int) config('registry.import.max_kilobytes', 2048), 'extensions:csv,txt'],
        ], [
            'sending_municipality_id.required_without' => 'Bitte eine Gemeinde wählen oder eine neue erfassen.',
            'new_municipality_name.required_without' => 'Bitte eine Gemeinde wählen oder eine neue erfassen.',
            'file.required' => 'Bitte eine Datei wählen.',
            'file.max' => 'Die Datei ist grösser als 2 MB.',
            'file.extensions' => 'Die Datei konnte nicht gelesen werden. Erlaubt sind CSV-Dateien bis 2 MB.',
        ]);

        /** @var UploadedFile $file */
        $file = $request->file('file');
        // nur aus dem PHP-Temp lesen, nie speichern (Auflage 22)
        $content = (string) file_get_contents((string) $file->getRealPath());

        $userId = $request->user()?->getAuthIdentifier();

        try {
            // neue Gemeinde nur, wenn die Datei lesbar ist (eine Transaktion)
            $run = DB::transaction(function () use ($data, $round, $content, $userId, $starter): ImportRun {
                $municipality = isset($data['sending_municipality_id'])
                    ? SendingMunicipality::query()->findOrFail((string) $data['sending_municipality_id'])
                    : $this->municipalityByName(trim((string) $data['new_municipality_name']));

                return $starter->start($round, $municipality, $content, is_string($userId) ? $userId : null);
            });
        } catch (ImportFileException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }

        return redirect()->route('verwaltung.import.mapping', $run);
    }

    /**
     * Gemeinde per Namen (gross/klein egal) finden oder anlegen; eine archivierte Gemeinde wird nicht still wieder
     * verwendet (#44, Auflage 97).
     */
    private function municipalityByName(string $name): SendingMunicipality
    {
        $existing = SendingMunicipality::query()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first();
        if ($existing instanceof SendingMunicipality && $existing->archived_at !== null) {
            throw ValidationException::withMessages([
                'new_municipality_name' => 'Diese Gemeinde ist archiviert. Bitte in der Administration › Primarschulgemeinden wieder aktivieren oder eine andere wählen.',
            ]);
        }

        return $existing ?? SendingMunicipality::query()->create(['name' => $name]);
    }

    public function mapping(ImportRun $run): Response|RedirectResponse
    {
        if ($run->status !== ImportStatus::Mapping) {
            return $this->continueRun($run);
        }

        return Inertia::render('verwaltung/import/mapping', [
            'run' => $this->runProps($run),
            'columns' => $run->source_columns,
            'droppedColumns' => $run->dropped_columns ?? [],
            'groups' => ImportFields::GROUPS,
            'fields' => collect(ImportFields::FIELDS)->map(fn (array $field, string $key): array => [
                'key' => $key,
                'label' => $field['label'],
                'group' => $field['group'],
                'required' => $field['required'],
            ])->values()->all(),
            'suggestion' => ImportFields::suggest($run->source_columns, $run->municipality->import_column_map),
        ]);
    }

    public function saveMapping(Request $request, ImportRun $run, ImportPreparer $preparer): RedirectResponse
    {
        if ($run->status !== ImportStatus::Mapping) {
            return $this->continueRun($run);
        }
        $count = count($run->source_columns);
        $rules = [];
        foreach (ImportFields::FIELDS as $key => $field) {
            $rules['map.'.$key] = [$field['required'] ? 'required' : 'nullable', 'integer', 'between:0,'.($count - 1)];
        }
        $data = $request->validate($rules, ['map.*.required' => 'Bitte eine Spalte wählen.']);

        /** @var array<string, int|null> $map */
        $map = [];
        $used = [];
        foreach (ImportFields::keys() as $key) {
            $index = $data['map'][$key] ?? null;
            $map[$key] = $index === null ? null : (int) $index;
            if ($map[$key] !== null) {
                if (isset($used[$map[$key]])) {
                    throw ValidationException::withMessages(['map.'.$key => 'Diese Spalte ist schon einem anderen Feld zugeordnet.']);
                }
                $used[$map[$key]] = true;
            }
        }

        $preparer->prepare($run, $map);

        return redirect()->route('verwaltung.import.preview', $run);
    }

    public function preview(ImportRun $run, ImportPreparer $preparer): Response|RedirectResponse
    {
        if ($run->status !== ImportStatus::Preview) {
            return $this->continueRun($run);
        }
        $rows = $run->rows()->orderBy('line_number')->get();
        $valid = $rows->filter(fn (ImportRow $row): bool => ! $row->hasErrors() && $row->duplicate_kind === null);

        return Inertia::render('verwaltung/import/preview', [
            'run' => $this->runProps($run),
            'summary' => [
                'rows' => $rows->count(),
                'valid' => $valid->count(),
                'errors' => $rows->filter(fn (ImportRow $row): bool => $row->hasErrors())->count(),
                'duplicates_in_file' => $rows->where('duplicate_kind', 'in_file')->count(),
                'existing' => $rows->where('duplicate_kind', 'existing')->count(),
                'differences' => $rows->filter(fn (ImportRow $row): bool => ($row->difference_codes ?? []) !== [])->count(),
                'missing' => $preparer->missingCount($run),
                'warnings' => $rows->filter(fn (ImportRow $row): bool => ($row->warning_codes ?? []) !== [])->count(),
            ],
            // Allowlist (Auflage 51): verworfene Spalten nur mit Namen, nie mit Werten
            'ignoredColumns' => [...($run->dropped_columns ?? []), ...ImportFields::ignoredColumns($run->source_columns, $run->column_map ?? [])],
            'errorRows' => $rows->filter(fn (ImportRow $row): bool => $row->hasErrors())
                ->map(fn (ImportRow $row): array => $this->rowProps($row))->values()->all(),
            'duplicateRows' => $rows->filter(fn (ImportRow $row): bool => $row->duplicate_kind !== null)
                ->map(fn (ImportRow $row): array => $this->rowProps($row))->values()->all(),
            'validRows' => $valid->take(self::PREVIEW_ROWS)->map(fn (ImportRow $row): array => $this->rowProps($row))->values()->all(),
        ]);
    }

    /** Fehlerliste als CSV für die Gemeinde: Zeile, Code, Text – ohne Namen und Werte (Auflage 23). */
    public function errors(ImportRun $run): StreamedResponse
    {
        $lines = [['Zeile', 'Fehlercode', 'Beschreibung']];
        foreach ($run->rows()->orderBy('line_number')->get() as $row) {
            foreach ($row->error_codes ?? [] as $code) {
                $lines[] = [(string) $row->line_number, $code, ImportErrors::message($code)];
            }
        }

        return response()->streamDownload(function () use ($lines): void {
            $out = fopen('php://output', 'wb');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($lines as $line) {
                fputcsv($out, $line, ';', '"', '');
            }
            fclose($out);
        }, 'import-fehlerliste.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function apply(Request $request, ImportRun $run, ImportApplier $applier): RedirectResponse
    {
        if ($run->status !== ImportStatus::Preview) {
            return $this->continueRun($run);
        }
        if ($run->round->status === RoundStatus::Closed) {
            throw ValidationException::withMessages(['run' => 'Die Einschulung ist abgeschlossen. Ein Import ist nicht mehr möglich.']);
        }
        $data = $request->validate([
            'include_duplicates' => ['nullable', 'array', 'max:2000'],
            'include_duplicates.*' => ['string', 'uuid'],
        ]);
        $include = [];
        foreach ((array) ($data['include_duplicates'] ?? []) as $id) {
            if (is_string($id)) {
                $include[] = $id;
            }
        }
        $counts = $applier->apply($run, $include);

        return redirect()->route('verwaltung.runden.show', $run->transition_round_id)->with('status', sprintf(
            'Import übernommen: %d Kinder, %d Erziehungsberechtigte, %d Klassen und %d Lehrpersonen neu; %d Zeilen nicht übernommen.',
            $counts['students'] ?? 0, $counts['guardians'] ?? 0, $counts['classes'] ?? 0, $counts['teachers'] ?? 0, $counts['skipped'] ?? 0,
        ));
    }

    public function discard(ImportRun $run, ImportApplier $applier): RedirectResponse
    {
        if ($run->status->isOpen()) {
            $applier->discard($run);
        }

        return redirect()->route('verwaltung.runden.show', $run->transition_round_id)->with('status', 'Import verworfen. Es wurde nichts übernommen.');
    }

    /** Lauf an der passenden Stelle fortsetzen (z. B. Zurück im Browser nach dem Übernehmen). */
    private function continueRun(ImportRun $run): RedirectResponse
    {
        return match ($run->status) {
            ImportStatus::Mapping => redirect()->route('verwaltung.import.mapping', $run),
            ImportStatus::Preview => redirect()->route('verwaltung.import.preview', $run),
            default => redirect()->route('verwaltung.runden.show', $run->transition_round_id)
                ->with('status', 'Dieser Import ist schon abgeschlossen.'),
        };
    }

    /** @return array<string, mixed> */
    private function runProps(ImportRun $run): array
    {
        return [
            'id' => $run->id,
            'round' => ['id' => $run->round->id, 'name' => $run->round->name],
            'municipality' => $run->municipality->name,
            'row_count' => $run->row_count,
            'file_encoding' => $run->file_encoding,
        ];
    }

    /**
     * Zeile für die Vorschau in der Verwaltung (nicht für die Fehlerliste): Grunddaten (K1) und Anzahl
     * Erziehungsberechtigte; keine AHV-Nummer und keine weiteren Personalien (Auflage 39, Datensparsamkeit).
     *
     * @return array<string, mixed>
     */
    private function rowProps(ImportRow $row): array
    {
        $v = $row->values;

        return [
            'id' => $row->id,
            'line' => $row->line_number,
            'family_name' => $v['family_name'] ?? null,
            'given_name' => $v['given_name'] ?? null,
            'born_on' => $v['born_on'] ?? null,
            'guardians' => count(array_filter([$v['guardian1_last_name'] ?? null, $v['guardian2_last_name'] ?? null], fn (mixed $x): bool => $x !== null)),
            'class' => $v['class'] ?? null,
            'school' => $v['school'] ?? null,
            'teacher' => trim(($v['teacher_given_name'] ?? '').' '.($v['teacher_family_name'] ?? '')),
            'teacher_email' => $v['teacher_email'] ?? null,
            'errors' => array_map(fn (string $code): array => ['code' => $code, 'message' => ImportErrors::message($code)], $row->error_codes ?? []),
            'duplicate' => $row->duplicate_kind,
            'differences' => array_map(fn (string $code): string => ImportErrors::message($code), $row->difference_codes ?? []),
            'warnings' => array_map(fn (string $code): string => ImportErrors::message($code), $row->warning_codes ?? []),
        ];
    }
}
