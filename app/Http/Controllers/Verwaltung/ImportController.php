<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\AccountRights;
use App\Http\Controllers\Controller;
use App\Models\ImportRow;
use App\Models\ImportRun;
use App\Models\SendingMunicipality;
use App\Models\TransitionClass;
use App\Models\TransitionRound;
use App\Models\User;
use App\Support\CsvDownload;
use App\Support\Organization;
use App\Support\Quantity;
use App\Transition\Delivery\MunicipalityDeliveries;
use App\Transition\Handover\HandoverFields;
use App\Transition\Import\ImportApplier;
use App\Transition\Import\ImportErrors;
use App\Transition\Import\ImportFields;
use App\Transition\Import\ImportFileException;
use App\Transition\Import\ImportGroups;
use App\Transition\Import\ImportMatcher;
use App\Transition\Import\ImportPreparer;
use App\Transition\Import\ImportReport;
use App\Transition\Import\ImportStarter;
use App\Transition\ImportStatus;
use App\Transition\NameKey;
use App\Transition\RelationshipType;
use App\Transition\RoundLock;
use App\Transition\RoundStatus;
use App\Transition\SocialSecurityNumbers;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use EduKSX\Core\Spreadsheet\Download;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Klassenlisten importieren (Stories A1–A3, #626, #627): Assistent mit den Schritten Datei wählen → Spalten zuordnen →
 * Daten prüfen (korrigieren, vergleichen, auslassen) → Importieren, danach Ergebnis mit Protokoll. Die Datei wird nur aus dem PHP-Temp gelesen und nie
 * gespeichert (Datenschutz-Auflage 22); die Fehlerliste zum Herunterladen enthält keine Namen (Auflage 23).
 */
class ImportController extends Controller
{
    public function create(Request $request, TransitionRound $round): Response
    {
        return Inertia::render('verwaltung/import/create', [
            'round' => ['id' => $round->id, 'name' => $round->name, 'closed' => $round->status === RoundStatus::Closed],
            'urls' => ['store' => route('verwaltung.import.store', $round, false), 'back' => route('verwaltung.runden.show', $round, false), 'template' => route('verwaltung.list-template', [], false)],
            'layout' => 'admin',
            // nur die Primarschule hat ein Konto in ihrer Escola (#896)
            'escola' => null,
            'fixedMunicipality' => null,
            // archivierte Gemeinden (Administration › Primarschulgemeinden, #44) nicht mehr zur Wahl
            'municipalities' => SendingMunicipality::query()->whereNull('archived_at')->orderBy('sort_order')->orderBy('name')->get(['id', 'name'])
                ->map(fn (SendingMunicipality $m): array => ['id' => $m->id, 'name' => $m->name])->values()->all(),
            'maxKilobytes' => (int) config('registry.import.max_kilobytes', 2048),
            'maxRows' => (int) config('registry.import.max_rows', 2000),
            // Eingelesene Listen (#572, früher auf der Einschulung): wie dort nur mit «Einschulungen lesen»
            // Auswahl der Einschulung, auch abgeschlossene: deren Importe bleiben auffindbar
            'rounds' => $request->user()?->can('transition_rounds.read') === true
                ? TransitionRound::query()->orderByDesc('school_year_start')->get()
                    ->map(fn (TransitionRound $r): array => ['id' => $r->id, 'name' => $r->name])->values()->all()
                : [],
            'imports' => $request->user()?->can('transition_rounds.read') === true
                ? $round->importRuns()->with('municipality')->latest()->limit(20)->get()->map($this->historyProps(...))->values()->all()
                : null,
            // nach «Zurück» aus Schritt 2 oder 3: dieselbe Schulgemeinde wieder gewählt
            'selectedMunicipality' => $request->string('schulgemeinde')->toString() ?: null,
        ]);
    }

    /**
     * Eintrag der Importhistorie (#626), ohne Namen von Kindern.
     *
     * @return array<string, mixed>
     */
    protected function historyProps(ImportRun $run): array
    {
        return [
            'id' => $run->id,
            'municipality' => $run->municipality->name,
            'status' => $run->status->value,
            'created_at' => $run->created_at?->toIso8601String(),
            'row_count' => $run->row_count,
            'error_count' => $run->error_count,
            'duplicate_count' => $run->duplicate_count,
            'created_count' => $run->created_count,
            'continue_url' => match ($run->status) {
                ImportStatus::Mapping => route($this->route('mapping'), $run, false),
                ImportStatus::Preview => route($this->route('preview'), $run, false),
                default => null,
            },
            'report_url' => $run->report !== null ? route($this->route('report'), $run, false) : null,
        ];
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
            'file' => ['required', 'file', 'max:'.(int) config('registry.import.max_kilobytes', 2048), 'extensions:csv,txt,xlsx'],
        ], [
            'sending_municipality_id.required_without' => 'Bitte eine Schulgemeinde wählen oder eine neue erfassen.',
            'new_municipality_name.required_without' => 'Bitte eine Schulgemeinde wählen oder eine neue erfassen.',
            'file.required' => 'Bitte eine Datei wählen.',
            'file.max' => 'Die Datei ist grösser als 2 MB.',
            'file.extensions' => 'Die Datei konnte nicht gelesen werden. Erlaubt sind Excel-Dateien (.xlsx) und CSV-Dateien bis 2 MB.',
        ]);

        /** @var UploadedFile $file */
        $file = $request->file('file');
        // nur aus dem PHP-Temp lesen, nie speichern (Auflage 22)
        $path = (string) $file->getRealPath();

        $userId = $request->user()?->getAuthIdentifier();
        $denied = $this->deniedGroups($request);

        try {
            // neue Gemeinde nur, wenn die Datei lesbar ist (eine Transaktion)
            $run = DB::transaction(function () use ($data, $round, $path, $userId, $starter, $denied): ImportRun {
                $municipality = isset($data['sending_municipality_id'])
                    ? SendingMunicipality::query()->findOrFail((string) $data['sending_municipality_id'])
                    : $this->municipalityByName(trim((string) $data['new_municipality_name']));

                return $starter->start($round, $municipality, $path, is_string($userId) ? $userId : null, $denied);
            });
        } catch (ImportFileException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }

        if ($denied !== []) {
            SecurityLog::record('imports.groups_denied', $run->organization_id, ['import_run_id' => $run->id, 'denied_groups' => $denied], actor: new Actor('user', (string) $request->user()?->getAuthIdentifier()));
        }

        return redirect()->route($this->route('mapping'), $run);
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
                'new_municipality_name' => 'Diese Schulgemeinde ist archiviert. Bitte unter «Vorbereitung und Planung» › Schulgemeinde wieder aktivieren oder eine andere wählen.',
            ]);
        }

        return $existing ?? SendingMunicipality::query()->create(['name' => $name]);
    }

    public function mapping(Request $request, ImportRun $run): Response|RedirectResponse
    {
        $this->authorizeRun($request, $run);
        if ($run->status !== ImportStatus::Mapping) {
            return $this->continueRun($run);
        }

        $suggestion = $this->suggestion($run);

        return Inertia::render('verwaltung/import/mapping', [
            'run' => $this->runProps($run),
            'urls' => $this->urls($run),
            'layout' => $this->layout(),
            'columns' => $run->source_columns,
            'droppedColumns' => $run->dropped_columns ?? [],
            // bewusst nicht gespeicherte Spalten (berechnet oder doppelt) ohne «!» (#159 Teil B)
            'knownIgnoredColumns' => array_values(array_filter($run->source_columns, ImportFields::isKnownIgnored(...))),
            // Spalten ohne Namen (Trennspalten der Vorlage, «Spalte N»): nicht melden
            'emptyColumns' => array_values(array_filter($run->source_columns, fn (string $c): bool => preg_match('/^Spalte \d+$/', $c) === 1)),
            'groups' => ImportFields::GROUPS,
            'fields' => collect(array_diff_key(ImportFields::all(), array_flip(ImportGroups::fields($run->denied_groups ?? []))))->map(fn (array $field, string $key): array => [
                'key' => $key,
                'label' => $field['label'],
                'group' => $field['group'],
                'required' => $field['required'],
                'bista' => $field['bista'],
            ])->values()->all(),
            'suggestion' => $suggestion['map'],
            'uncertain' => $suggestion['uncertain'],
            // Felder, deren Spalte aus einem früheren Import dieser Schulgemeinde bekannt ist (#626)
            'remembered' => $this->remembered($run, $suggestion['map']),
        ]);
    }

    public function saveMapping(Request $request, ImportRun $run, ImportPreparer $preparer): RedirectResponse
    {
        $this->authorizeRun($request, $run);
        if ($run->status !== ImportStatus::Mapping) {
            return $this->continueRun($run);
        }
        $count = count($run->source_columns);
        $rules = [];
        foreach (ImportFields::all() as $key => $field) {
            $rules['map.'.$key] = [$field['required'] ? 'required' : 'nullable', 'integer', 'between:0,'.($count - 1)];
        }
        $rules['confirmed'] = ['nullable', 'array'];
        $rules['confirmed.*'] = ['string'];
        // Felder ohne Schreibrecht sind kein Ziel (RS8)
        foreach (ImportGroups::fields($run->denied_groups ?? []) as $key) {
            $rules['map.'.$key] = ['prohibited'];
        }
        $data = $request->validate($rules, ['map.*.required' => 'Bitte eine Spalte wählen.', 'map.*.prohibited' => 'Diese Angabe darfst du nicht erfassen.']);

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

        // ohne Ansicht der besonderen Angaben gehen ihre Spalten nur in ihre Felder, sonst stünden sie in der Vorschau (1432)
        if ($this->blind($request)) {
            $special = ImportGroups::fields(['special_details']);
            $columns = ImportGroups::specialColumns($run->source_columns, $run->municipality->import_column_map);
            foreach ($map as $key => $index) {
                if ($index !== null && in_array($index, $columns, true) && ! in_array($key, $special, true)) {
                    throw ValidationException::withMessages(['map.'.$key => 'Diese Spalte enthält besondere Angaben und lässt sich nur diesen zuordnen.']);
                }
            }
        }

        // unsichere Zuordnungen («!», #159 Teil B) nur nach Bestätigung; eine selbst gewählte Spalte gilt als geprüft
        $suggestion = $this->suggestion($run);
        $confirmed = array_map('strval', (array) ($data['confirmed'] ?? []));
        $unconfirmed = [];
        foreach ($suggestion['uncertain'] as $key) {
            if ($map[$key] !== null && $map[$key] === $suggestion['map'][$key] && ! in_array($key, $confirmed, true)) {
                $unconfirmed['map.'.$key] = 'Zuordnung unsicher: bitte Spalte prüfen und bestätigen.';
            }
        }
        if ($unconfirmed !== []) {
            throw ValidationException::withMessages($unconfirmed);
        }

        $preparer->prepare($run, $map);

        return redirect()->route($this->route('preview'), $run);
    }

    /**
     * Vorschlag mit Sicherheit: Spaltennamen (ImportFields) und Inhalt der ersten Zeilen (ImportPreparer). Nur
     * Feldschlüssel und Spaltenindizes, nie Werte.
     *
     * @return array{map: array<string, int|null>, uncertain: list<string>}
     */
    private function suggestion(ImportRun $run): array
    {
        $suggestion = ImportFields::suggestWithCertainty($run->source_columns, $run->fromEscola() ? null : $run->municipality->import_column_map);
        $mismatches = app(ImportPreparer::class)->contentMismatches($run, $suggestion['map']);
        $suggestion['uncertain'] = array_values(array_unique([...$suggestion['uncertain'], ...$mismatches]));

        return $suggestion;
    }

    /**
     * @param  array<string, int|null>  $map
     * @return list<string>
     */
    private function remembered(ImportRun $run, array $map): array
    {
        $profile = $run->fromEscola() ? [] : $run->municipality->import_column_map ?? [];

        return array_keys(array_filter($map, fn (?int $index, string $field): bool => $index !== null && isset($profile[$field])
            && ImportFields::normalize($profile[$field]) === ImportFields::normalize($run->source_columns[$index]), ARRAY_FILTER_USE_BOTH));
    }

    public function preview(Request $request, ImportRun $run, ImportPreparer $preparer): Response|RedirectResponse
    {
        $this->authorizeRun($request, $run);
        if ($run->status !== ImportStatus::Preview) {
            return $this->continueRun($run);
        }
        $rows = $run->rows()->orderBy('line_number')->get();
        $hidden = false;
        $blind = $this->blind($request);
        // Hinweise zu weiteren Angaben nie je Kind, nur dass es solche gibt (1432), auch nicht für das Sekretariat: Die
        // Eltern haben noch nicht zugestimmt (#1081)
        foreach ($rows as $row) {
            $codes = $row->warning_codes ?? [];
            $row->warning_codes = array_values(array_filter($codes, fn (string $code): bool => ! in_array(explode('.', $code)[0], HandoverFields::delivered(), true)));
            $hidden = $hidden || count($row->warning_codes) !== count($codes);
        }
        $valid = $rows->filter(fn (ImportRow $row): bool => ! $row->hasErrors() && $row->duplicate_kind === null);
        // Zahlen und Vorschläge zu dem, was wirklich importiert wird, auch Dubletten «als eigenes Kind» (#627)
        $importing = $rows->filter(fn (ImportRow $row): bool => $row->willImport());
        $this->logPreview($request, $run);
        $known = self::knownClasses($run, $rows);

        return Inertia::render('verwaltung/import/preview', [
            'run' => $this->runProps($run),
            'urls' => $this->urls($run),
            'layout' => $this->layout(),
            'reopens' => $this->reopens($request, $run),
            'summary' => [
                'rows' => $rows->count(),
                'valid' => $valid->count(),
                // Klärungsbedarf ohne Entscheid und Zeilen, die importiert werden (#627)
                'open' => $rows->filter(fn (ImportRow $row): bool => $row->needsDecision() && $row->resolution === null)->count(),
                'importing' => $importing->count(),
                'errors' => $rows->filter(fn (ImportRow $row): bool => $row->hasErrors())->count(),
                'duplicates_in_file' => $rows->where('duplicate_kind', 'in_file')->count(),
                'existing' => $rows->where('duplicate_kind', 'existing')->count(),
                'differences' => $rows->filter(fn (ImportRow $row): bool => ($row->difference_codes ?? []) !== [])->count(),
                // Primar-Verwaltung: kein Abgleich mit Kindern, die die Sek schon erfasst hat (Hinweis Datenschutz H1, #111)
                'missing' => $this->layout() === 'primary' ? 0 : $preparer->missingCount($run),
                'warnings' => $importing->filter(fn (ImportRow $row): bool => ($row->warning_codes ?? []) !== [])->count(),
                // BISTA (#159 Teil B): Zeilen ohne alle Pflichtfelder werden übernommen, aber markiert
                'bista_incomplete' => $importing->filter(fn (ImportRow $row): bool => ImportPreparer::bistaMissing($row->values) !== [])->count(),
                // Paket I2: Kinder, die ohne Klasse übernommen werden (Zuteilung danach von Hand)
                'unassigned' => $importing->filter(fn (ImportRow $row): bool => ! self::withClass($row))->count(),
            ],
            'hiddenWarnings' => $hidden,
            // ähnliche Namen («!») mit Vorschlag: nur bestätigte Vorschläge werden übernommen (Paket I2)
            'suggestions' => $this->suggestions($run, $importing),
            // Allowlist (Auflage 51): verworfene Spalten nur mit Namen, nie mit Werten
            'ignoredColumns' => [...($run->dropped_columns ?? []), ...ImportFields::ignoredColumns($run->source_columns, $run->column_map ?? [])],
            'errorRows' => $rows->filter(fn (ImportRow $row): bool => $row->hasErrors())
                ->map(fn (ImportRow $row): array => $this->rowProps($row, $blind, $known[$row->id] ?? null))->values()->all(),
            'duplicateRows' => $rows->filter(fn (ImportRow $row): bool => $row->duplicate_kind !== null)
                ->map(fn (ImportRow $row): array => $this->rowProps($row, $blind, $known[$row->id] ?? null))->values()->all(),
            'validRows' => $valid->map(fn (ImportRow $row): array => $this->rowProps($row, $blind, $known[$row->id] ?? null))->values()->all(),
        ]);
    }

    /**
     * Eine Zeile zum Korrigieren bzw. Vergleichen (#627), erst beim Öffnen geladen: Die Liste selbst enthält keine
     * Angaben zu Erziehungsberechtigten (Auflage 1680). Die AHV-Nummer lässt sich ersetzen, aber nicht ansehen (Auflage 39).
     */
    public function row(Request $request, ImportRun $run, string $row, ImportPreparer $preparer): JsonResponse
    {
        $this->authorizeRun($request, $run);
        abort_unless($run->status === ImportStatus::Preview, 409);
        $target = $this->findRow($run, $row);
        $codes = [...($target->error_codes ?? []), ...($target->warning_codes ?? [])];
        $fields = $preparer->correctable($run, $target);
        $hidden = ['social_security_number', ...$this->unreadable($request, $run, $fields)];
        SecurityLog::record('imports.row_read', $run->organization_id, [
            'import_run_id' => $run->id, 'line' => $target->line_number, 'fields' => array_values(array_diff($fields, $hidden)),
        ], actor: new Actor('user', (string) $request->user()?->getAuthIdentifier()));

        return response()->json([
            'fields' => array_map(fn (string $field): array => [
                'key' => $field,
                'label' => ImportFields::label($field),
                'type' => ImportFields::all()[$field]['type'],
                'options' => self::options(ImportFields::all()[$field]['type']),
                'required' => ImportFields::all()[$field]['required'],
                'value' => in_array($field, $hidden, true) ? '' : (string) ($target->values[$field] ?? $target->values[$field.'_text'] ?? ''),
                'hidden' => in_array($field, $hidden, true),
                'problem' => collect($codes)->filter(fn (string $code): bool => explode('.', $code)[0] === $field)->map(ImportErrors::message(...))->first(),
            ], $fields),
            'comparison' => $preparer->comparison($run, $target),
        ])->header('Cache-Control', 'no-store');
    }

    /**
     * Sprache und Herkunft zeigt die Verwaltung der Sek nur mit dem Leserecht dieser Gruppe, mit Eintrag im Zugriffsprotokoll
     * (Auflagen 1354, 1680).
     *
     * @param  list<string>  $fields
     * @return list<string> Felder, deren Wert verborgen bleibt
     */
    protected function unreadable(Request $request, ImportRun $run, array $fields): array
    {
        $user = $request->user();
        $hidden = [];
        foreach (['languages' => 'student_languages.read_protected', 'origins' => 'student_origins.read_protected'] as $group => $ability) {
            $shown = array_values(array_intersect($fields, ImportGroups::fields([$group])));
            if ($shown !== [] && ! ($user instanceof User && AccountRights::grantedOrFail($user, $ability, [$run->id]))) {
                $hidden = [...$hidden, ...$shown];
            }
        }

        return $hidden;
    }

    /** Leseprotokoll der Vorschau: nur IDs und Anzahl (Auflage 1680). */
    protected function logPreview(Request $request, ImportRun $run): void
    {
        SecurityLog::record('imports.preview_read', $run->organization_id, ['import_run_id' => $run->id, 'rows' => $run->row_count],
            actor: new Actor('user', (string) $request->user()?->getAuthIdentifier()));
    }

    /** @return list<array{value: string, label: string}>|null Auswahl statt Freitext */
    private static function options(string $type): ?array
    {
        return match ($type) {
            'relationship' => RelationshipType::options(),
            'gender' => [['value' => 'female', 'label' => 'weiblich'], ['value' => 'male', 'label' => 'männlich'], ['value' => 'diverse', 'label' => 'divers']],
            'yesno' => [['value' => 'yes', 'label' => 'Ja'], ['value' => 'no', 'label' => 'Nein']],
            default => null,
        };
    }

    /** Zeile korrigieren (#627): nur im Zwischenstand; die Datei der Schulgemeinde bleibt, wie sie ist. */
    public function correct(Request $request, ImportRun $run, string $row, ImportPreparer $preparer): RedirectResponse
    {
        $this->authorizeRun($request, $run);
        $data = $request->validate(['values' => ['required', 'array'], 'values.*' => ['nullable', 'string', 'max:1000']]);
        DB::transaction(function () use ($request, $run, $row, $preparer, $data): void {
            $locked = $this->lockPreview($run);
            $target = $this->findRow($locked, $row);
            /** @var array<string, string|null> $values */
            $values = $data['values'];
            $closed = array_diff(array_keys($values), $preparer->correctable($locked, $target));
            if ($closed !== []) {
                throw ValidationException::withMessages(['values.'.reset($closed) => 'Diese Angabe lässt sich hier nicht ändern.']);
            }
            $errors = $preparer->correct($locked, $target, $values);
            if ($errors !== []) {
                throw ValidationException::withMessages(array_combine(array_map(fn (string $field): string => 'values.'.$field, array_keys($errors)), array_values($errors)));
            }
            SecurityLog::record('imports.row_corrected', $locked->organization_id, [
                'import_run_id' => $locked->id, 'line' => $target->line_number, 'fields' => array_keys($values),
            ], actor: new Actor('user', (string) $request->user()?->getAuthIdentifier()));
        });

        return redirect()->route($this->route('preview'), $run);
    }

    /** Entscheid zu Zeilen mit Klärungsbedarf (#627): auslassen, als eigenes Kind importieren oder zurücknehmen. */
    public function decide(Request $request, ImportRun $run): RedirectResponse
    {
        $this->authorizeRun($request, $run);
        $data = $request->validate([
            // ohne Zeile: alle offenen auslassen
            'row' => ['nullable', 'uuid', 'required_unless:resolution,skip'],
            'resolution' => ['nullable', Rule::in(['skip', 'include'])],
        ]);
        DB::transaction(function () use ($run, $data): void {
            $locked = $this->lockPreview($run);
            $resolution = $data['resolution'] ?? null;
            $rows = isset($data['row']) ? collect([$this->findRow($locked, (string) $data['row'])])
                : $locked->rows()->whereNull('resolution')->get()->filter(fn (ImportRow $row): bool => $row->needsDecision());
            foreach ($rows as $target) {
                if (! $target->needsDecision() || ($resolution === 'include' && $target->duplicate_kind !== 'in_file')) {
                    throw ValidationException::withMessages(['row' => 'Dieser Entscheid ist für diese Zeile nicht möglich.']);
                }
                $target->forceFill(['resolution' => $resolution])->save();
            }
        });

        return redirect()->route($this->route('preview'), $run);
    }

    private function lockPreview(ImportRun $run): ImportRun
    {
        $locked = ImportRun::query()->whereKey($run->id)->lockForUpdate()->firstOrFail();
        if ($locked->status !== ImportStatus::Preview) {
            throw ValidationException::withMessages(['run' => 'Dieser Import ist schon abgeschlossen.']);
        }

        return $locked;
    }

    private function findRow(ImportRun $run, string $row): ImportRow
    {
        return $run->rows()->whereKey($row)->firstOrFail();
    }

    /** Ergebnis nach dem Import (#626): nur Zahlen, Protokoll und nächster Schritt. */
    public function result(Request $request, ImportRun $run): Response|RedirectResponse
    {
        $this->authorizeFinished($request, $run);
        if ($run->status !== ImportStatus::Applied) {
            return $this->continueRun($run);
        }

        return Inertia::render('verwaltung/import/result', [
            'run' => [...$this->runProps($run), ...$this->historyProps($run), 'unassigned_count' => $run->unassigned_count, 'bista_incomplete_count' => $run->bista_incomplete_count],
            'layout' => $this->layout(),
            'urls' => ['next' => $this->nextUrl($request, $run), 'again' => $this->startUrl($run)],
        ]);
    }

    /** Sagen Meldung und Protokoll, ob bei schon erfassten Kindern etwas ergänzt wurde (Auflage 2266)? */
    protected function tellsCompleted(): bool
    {
        return true;
    }

    /** Importprotokoll als CSV (#627, Auflage 1682): ohne Namen und Werte. */
    public function report(Request $request, ImportRun $run): StreamedResponse
    {
        $this->authorizeFinished($request, $run);
        abort_if($run->report === null, 404);

        return CsvDownload::stream('importprotokoll-'.$run->applied_at?->timezone('Europe/Zurich')->format('Y-m-d').'.csv', ImportReport::csv($run, $this->tellsCompleted()));
    }

    /** Fehlerliste als CSV für die Gemeinde: Zeile, Code, Text – ohne Namen und Werte (Auflage 23). */
    public function errors(Request $request, ImportRun $run): SymfonyResponse
    {
        $this->authorizeRun($request, $run);
        $lines = [];
        foreach ($run->rows()->orderBy('line_number')->get() as $row) {
            foreach ($row->error_codes ?? [] as $code) {
                $lines[] = [(string) $row->line_number, $code, ImportErrors::message($code)];
            }
        }

        return Download::table('csv', ['Zeile', 'Fehlercode', 'Beschreibung'], $lines, 'import-fehlerliste');
    }

    /** Erneut in der Transaktion, unter Sperre: Ein gleichzeitiger Abschluss lässt keine Übernahme mehr zu (#510). */
    protected function lockRound(ImportRun $run): void
    {
        RoundLock::assertWritable(TransitionRound::query()->whereKey($run->transition_round_id)->sharedLock()->firstOrFail(), 'run');
    }

    public function apply(Request $request, ImportRun $run, ImportApplier $applier, ImportPreparer $preparer): RedirectResponse
    {
        $this->authorizeRun($request, $run);
        if ($run->status !== ImportStatus::Preview) {
            return $this->continueRun($run);
        }
        if ($run->round->status === RoundStatus::Closed) {
            throw ValidationException::withMessages(['run' => 'Die Einschulung ist abgeschlossen. Ein Import ist nicht mehr möglich.']);
        }
        $data = $request->validate([
            'accept_suggestions' => ['nullable', 'array', 'max:2000'],
            'accept_suggestions.*' => ['string', 'max:200'],
        ]);
        $accepted = array_values(array_filter((array) ($data['accept_suggestions'] ?? []), is_string(...)));
        $this->authorizeWrite($request, $run);
        // Übernahme und Eintrag gemeinsam oder gar nicht (Auflage 1430): wer welche Feldgruppe geschrieben hat, ohne Werte
        $counts = DB::transaction(function () use ($applier, $preparer, $run, $accepted, $request): array|int {
            $this->lockRound($run);
            // zwei Importe derselben Schulgemeinde nacheinander, damit der zweite die Kinder des ersten sieht (#630)
            SendingMunicipality::lockForNewStudents($run->sending_municipality_id);
            // unter derselben Sperre wie Korrektur und Entscheid (#627)
            $locked = $this->lockPreview($run);
            $recorded = $preparer->recheck($locked);
            if ($recorded !== null) {
                return $recorded;   // nichts übernehmen, aber den neuen Befund speichern
            }
            $counts = $applier->apply($locked, $accepted);
            SecurityLog::record('imports.applied', $run->organization_id, [
                'import_run_id' => $run->id, 'students' => $counts['students'] ?? 0,
                'written_groups' => ImportGroups::mapped($run), 'denied_groups' => $run->denied_groups ?? [],
            ], actor: new Actor('user', (string) $request->user()?->getAuthIdentifier()));
            // Stand der Lieferung unter derselben Sperre wie die Bestätigung zum Wiederöffnen (#950)
            $run->refresh();
            $this->afterApply($request, $run);

            return $counts;
        });
        if (is_int($counts)) {
            return redirect()->route($this->route('preview'), $run)->withErrors(['recheck' => self::recheckMessage($counts)]);
        }
        $completed = $this->tellsCompleted() ? ($counts['completed'] ?? 0) : 0;
        $left = ($counts['skipped'] ?? 0) - $completed;

        return redirect()->route($this->route('result'), $run)->with('status', sprintf(
            'Import übernommen: %s (davon %d ohne Klasse, %d mit BISTA-Lücken), %d Erziehungsberechtigte; neu erfasst: Schulhäuser %d, Klassen %d, Lehrpersonen %d; %s%s nicht übernommen.',
            Quantity::of($counts['students'] ?? 0, 'Kind', 'Kinder'), $counts['unassigned'] ?? 0, $counts['bista_incomplete'] ?? 0, $counts['guardians'] ?? 0,
            $counts['schools'] ?? 0, $counts['classes'] ?? 0, $counts['teachers'] ?? 0,
            $completed > 0 ? 'bei '.($completed === 1 ? '1 schon erfassten Kind' : $completed.' schon erfassten Kindern').' fehlende Angaben ergänzt; ' : '',
            Quantity::of($left, 'Zeile', 'Zeilen'),
        ));
    }

    /** Warum der Assistent zu «Daten prüfen» zurückführt (#630), ohne Namen. */
    private static function recheckMessage(int $recorded): string
    {
        $reason = match ($recorded) {
            0 => 'Die erfassten Angaben dieser Schulgemeinde haben sich seit der Prüfung geändert.',
            1 => '1 Kind dieser Liste ist inzwischen schon erfasst, zum Beispiel durch einen anderen Import.',
            default => $recorded.' Zeilen dieser Liste betreffen Kinder, die inzwischen schon erfasst sind, zum Beispiel durch einen anderen Import.',
        };

        return 'Noch nichts importiert. '.$reason.' Bitte die Zeilen nochmals prüfen und danach importieren.';
    }

    public function discard(Request $request, ImportRun $run, ImportApplier $applier): RedirectResponse
    {
        $this->authorizeDiscard($request, $run);
        if ($run->status->isOpen()) {
            $applier->discard($run);
            $this->afterDiscard($request, $run);
        }

        // «Zurück» aus Schritt 2 oder 3: Nicht zugeordnete Spalten sind schon verworfen, darum neu mit der Datei beginnen (Auflage 51)
        return ($request->boolean('restart') ? redirect($this->startUrl($run)) : $this->finished($run))
            ->with('status', 'Import verworfen. Es wurde nichts übernommen.');
    }

    /*
    | Erweiterungspunkte für den Upload der Primar-Verwaltung (#111, Primar\DeliveryImportController): Routen-Namen,
    | Prüfung je Lauf (Auflage 250), Ziel nach Abschluss, Layout und Folgeschritte nach dem Übernehmen.
    */

    /**
     * Prüfung je Lauf; die Verwaltung Sek darf jeden Lauf ihrer Organisation (Recht imports.write an der Route), aber keinen
     * weiterführen, der Angaben ohne eigenes Schreibrecht enthalten kann (RS8, Auflage 1420).
     */
    protected function authorizeRun(Request $request, ImportRun $run): void
    {
        $user = $request->user();
        abort_unless($user instanceof User && ImportGroups::mayContinue($user, $run), 403, 'Dieser Import kann Angaben enthalten, die du nicht erfassen darfst. Bitte die Liste selbst neu hochladen oder den Import von einer Person mit diesem Recht abschliessen lassen.');
    }

    /** Ergebnis und Protokoll enthalten keine Angaben der Kinder: Das Recht imports.write an der Route genügt. */
    protected function authorizeFinished(Request $request, ImportRun $run): void {}

    /** Öffnet die Übernahme eine abgeschlossene Lieferung der Person wieder (#903)? */
    protected function reopens(Request $request, ImportRun $run): bool
    {
        return false;
    }

    /** Verwerfen löscht nur und bleibt darum möglich. */
    protected function authorizeDiscard(Request $request, ImportRun $run): void {}

    /** Ohne Ansicht der besonderen Angaben? Die liefernde Stelle sieht ihre eigene Datei. */
    protected function blind(Request $request): bool
    {
        $user = $request->user();

        return ! $user instanceof User || ImportGroups::blind($user);
    }

    /** @return list<string> Feldgruppen, die beim Einlesen verworfen werden */
    protected function deniedGroups(Request $request): array
    {
        $user = $request->user();

        return $user instanceof User ? ImportGroups::denied($user) : ImportGroups::keys();
    }

    protected function authorizeWrite(Request $request, ImportRun $run): void
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        ImportGroups::authorizeWrite($user, $run);
    }

    /** Import der Sek: ein Abschluss der Lieferung der Gemeinde gilt nicht mehr (#159 Teil B, Entscheid 3). */
    protected function afterApply(Request $request, ImportRun $run): void
    {
        $user = $request->user();
        if ($user instanceof User) {
            MunicipalityDeliveries::reopenAfterImport($run, $user);
        }
    }

    protected function afterDiscard(Request $request, ImportRun $run): void {}

    protected function route(string $name): string
    {
        return 'verwaltung.import.'.$name;
    }

    protected function layout(): string
    {
        return 'admin';
    }

    protected function finished(ImportRun $run): RedirectResponse
    {
        return redirect()->route('verwaltung.import.create', $run->transition_round_id);
    }

    /** Schritt 1 mit derselben Schulgemeinde. */
    protected function startUrl(ImportRun $run): string
    {
        return route('verwaltung.import.create', ['round' => $run->transition_round_id, 'schulgemeinde' => $run->sending_municipality_id], false);
    }

    /** Nächster Schritt nach dem Import, null ohne das Recht dazu. */
    protected function nextUrl(Request $request, ImportRun $run): ?string
    {
        return $request->user()?->can('placement_decisions.read') === true ? '/verwaltung/zuteilung/klassen' : null;
    }

    /** @return array<string, string> Adressen der Import-Seiten (die Seiten setzen keine Pfade selbst zusammen) */
    protected function urls(ImportRun $run): array
    {
        return [
            'mapping' => route($this->route('mapping.save'), $run, false),
            'preview' => route($this->route('preview'), $run, false),
            'errors' => route($this->route('errors'), $run, false),
            'apply' => route($this->route('apply'), $run, false),
            'discard' => route($this->route('discard'), $run, false),
            'rows' => route($this->route('preview'), $run, false).'/zeilen',
            'decide' => route($this->route('decide'), $run, false),
        ];
    }

    /** Lauf an der passenden Stelle fortsetzen (z. B. Zurück im Browser nach dem Übernehmen). */
    protected function continueRun(ImportRun $run): RedirectResponse
    {
        return match ($run->status) {
            ImportStatus::Mapping => redirect()->route($this->route('mapping'), $run),
            ImportStatus::Preview => redirect()->route($this->route('preview'), $run),
            ImportStatus::Applied => redirect()->route($this->route('result'), $run),
            ImportStatus::Discarded => $this->finished($run)->with('status', 'Dieser Import ist schon abgeschlossen.'),
        };
    }

    /** @return array<string, mixed> */
    protected function runProps(ImportRun $run): array
    {
        return [
            'id' => $run->id,
            'round' => ['id' => $run->round->id, 'name' => $run->round->name],
            'municipality' => $run->municipality->name,
            'row_count' => $run->row_count,
            'file_encoding' => $run->file_encoding,
            // abgewiesene Feldgruppen mit Namen (RS8)
            'denied_groups' => ImportGroups::labels(array_values(array_diff($run->denied_groups ?? [], SocialSecurityNumbers::enabled() ? [] : ['social_security_number']))),
            // die Schule hat die Verwendung nicht bestätigt (#1081, Auflage 2748): gilt für jede Rolle
            'number_off' => ! SocialSecurityNumbers::enabled() && in_array('social_security_number', $run->denied_groups ?? [], true),
        ];
    }

    /**
     * Zeile für die Vorschau in der Verwaltung (nicht für die Fehlerliste): Grunddaten (K1) und Anzahl
     * Erziehungsberechtigte; keine AHV-Nummer und keine weiteren Personalien (Auflage 39, Datensparsamkeit).
     *
     * @param  string|null  $known  Kennung des Vorschlags zum Schulhaus, in dem es die Klasse schon gibt (#951)
     * @return array<string, mixed>
     */
    private function rowProps(ImportRow $row, bool $blind, ?string $known = null): array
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
            'teacher' => self::teacherText($v),
            // Abgleich (Paket I2): nur Art je Feld (bestehend, neu, ähnlich …), keine Namen aus dem Bestand
            'matches' => [
                'school' => $row->matches['school']['kind'] ?? null,
                'class' => $row->hasErrors() ? null : (self::withClass($row) ? ($row->matches['class']['kind'] ?? null) : 'none'),
                'teacher' => $row->matches['teacher']['kind'] ?? null,
            ],
            'class_known_with' => $known,
            'errors' => array_map(fn (string $code): array => ['code' => $code, 'message' => ImportErrors::message($code)], $row->error_codes ?? []),
            'duplicate' => $row->duplicate_kind,
            'needs_decision' => $row->needsDecision(),
            'resolution' => $row->resolution,
            'corrected' => ($row->corrected_fields ?? []) !== [],
            'differences' => array_map(fn (string $code): string => ImportErrors::message($code), $row->difference_codes ?? []),
            'warnings' => array_map(fn (string $code): string => ImportErrors::message($code), $row->warning_codes ?? []),
            'bista_missing' => array_map(ImportFields::label(...), array_values(array_diff(ImportPreparer::bistaMissing($v), $blind ? ImportGroups::fields(['special_details']) : []))),
        ];
    }

    /** Klasse wird zugeordnet (bestehend, neu oder ähnlich mit Schulhaus); sonst kommt das Kind unter «ohne Klasse». */
    private static function withClass(ImportRow $row): bool
    {
        return in_array($row->matches['class']['kind'] ?? null, ['existing', 'new', 'similar'], true);
    }

    /** @param  array<int|string, string|int|null>  $v */
    private static function teacherText(array $v): string
    {
        $name = trim(($v['teacher_given_name'] ?? '').' '.($v['teacher_family_name'] ?? ''));

        return $name !== '' ? $name : trim((string) ($v['teacher_text'] ?? ''));
    }

    /**
     * Zeilen, deren Klasse es im vorgeschlagenen Schulhaus schon gibt (#951): Nach dem Bestätigen entsteht sie nicht neu
     * ({@see ImportApplier} sucht sie dort mit demselben Namen).
     *
     * @param  Collection<int, ImportRow>  $rows
     * @return array<string, string> Zeile → Kennung des Vorschlags
     */
    private static function knownClasses(ImportRun $run, Collection $rows): array
    {
        /** @var array<string, array{school: string, token: string, class: string}> $wanted */
        $wanted = [];
        foreach ($rows as $row) {
            $school = $row->matches['school'] ?? [];
            if (($school['kind'] ?? null) === 'similar' && isset($school['suggestion'], $school['token'], $row->values['class'])) {
                $wanted[$row->id] = ['school' => $school['suggestion'], 'token' => $school['token'], 'class' => NameKey::normalize((string) $row->values['class'])];
            }
        }
        if ($wanted === []) {
            return [];
        }
        $classes = [];
        foreach (TransitionClass::query()->where('transition_round_id', $run->transition_round_id)->whereIn('sending_school_id', array_values(array_unique(array_column($wanted, 'school'))))->get(['id', 'sending_school_id', 'name_key']) as $class) {
            $classes[$class->sending_school_id.'|'.$class->name_key] = true;
        }
        $known = [];
        foreach ($wanted as $id => $row) {
            if (isset($classes[$row['school'].'|'.$row['class']])) {
                $known[$id] = $row['token'];
            }
        }

        return $known;
    }

    /**
     * Ähnliche Namen mit Vorschlag aus dem Bestand der Gemeinde (Paket I2), je Kennung einmal: Art, Wert der Datei,
     * Vorschlag und Anzahl Zeilen. Nur Schulhaus, Klasse und Lehrperson – keine Angaben zu Kindern.
     *
     * @param  Collection<int, ImportRow>  $rows
     * @return list<array{token: string, type: string, value: string, suggestion: string, rows: int}>
     */
    private function suggestions(ImportRun $run, Collection $rows): array
    {
        $matcher = null;
        $result = [];
        foreach ($rows as $row) {
            foreach (['school', 'class', 'teacher'] as $type) {
                $match = $row->matches[$type] ?? null;
                if (($match['kind'] ?? null) !== 'similar' || ! isset($match['token'], $match['suggestion'])) {
                    continue;
                }
                if (isset($result[$match['token']])) {
                    $result[$match['token']]['rows']++;

                    continue;
                }
                $matcher ??= new ImportMatcher($run->transition_round_id, $run->sending_municipality_id);
                $suggestion = $matcher->name($type, $match['suggestion']);
                if ($suggestion === null) {
                    continue;
                }
                $result[$match['token']] = [
                    'token' => $match['token'],
                    'type' => $type,
                    'value' => $type === 'teacher' ? self::teacherText($row->values) : (string) ($row->values[$type] ?? ''),
                    'suggestion' => $suggestion,
                    'rows' => 1,
                ];
            }
        }

        return array_values($result);
    }
}
