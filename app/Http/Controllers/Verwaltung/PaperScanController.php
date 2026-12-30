<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\AccountRights;
use App\Access\HouseScope;
use App\Http\Controllers\Controller;
use App\Models\DocumentCode;
use App\Models\PaperScan;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Signature\IntakeState;
use App\Signature\PaperCodeState;
use App\Signature\PaperConfirmation;
use App\Support\Organization;
use App\Transition\Form\DocumentCode as Code;
use App\Transition\Form\DocumentCodes;
use App\Transition\Form\DocumentPath;
use App\Transition\Form\FormPdf;
use App\Transition\Form\FormsV8;
use App\Transition\ReadLog;
use App\Transition\Scan\PaperScans;
use App\Transition\Scan\ScanPdf;
use App\Transition\SchoolModel;
use App\Transition\StudentView;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Dokumenteneingang › Scan einlesen (#707, #231, Paket P, Entscheid Markus 11.12.2026 «verschlüsselt speichern mit Löschfrist»,
 * Auflagen 770–779). Der Browser liest die Dokumentcodes (#199) aus dem Stapel-Scan (pdf.js und jsQR, gebündelt, kein
 * externer Dienst) und schickt nur Seitennummer und Code. Der Server prüft jeden Code wie «Papier zuordnen»
 * (PaperCodeController) und legt das Ergebnis in die Sitzung (nur IDs der Code-Zeilen und Seiten, nie der Code). Für
 * jeden bereiten Eintrag schickt der Browser danach die Seiten als JPEG: «Papier liegt vor» (via scan) und Scan
 * verschlüsselt ablegen (PaperScans).
 *
 * - Recht signature_requests.write (Route), ZE2 nur mit placement_decisions.read_sensitive (Auflage 600, 604).
 * - Rate-Limits paper-scan (Prüfen) und paper-scan-store (Ablegen); zusätzlich höchstens 1000 Codes je Tag und Konto,
 *   und ein Stapel mit mehr als 20 unbekannten Codes bricht ab (Auflage 772).
 * - Unbekannt und Tippfehler ergeben dasselbe (kein Hinweis auf die Existenz, Auflage 773).
 */
class PaperScanController extends Controller
{
    public const MAX_PAGES = 300;

    public const MAX_CODES_PER_DAY = 1000;

    public const MAX_UNKNOWN = 20;

    public const TOO_MANY_UNKNOWN = 'Zu viele unbekannte Codes in diesem Stapel. Bitte prüfen, ob es Blätter aus der Registry sind, und den Stapel aufteilen.';

    public const DAILY_LIMIT = 'Für heute sind genug Codes geprüft. Bitte morgen weiterfahren.';

    public const NOT_READY = 'Dieser Eintrag lässt sich nicht mehr ablegen. Bitte den Stapel erneut prüfen.';

    public const PAGE_MISMATCH = 'Die Seiten passen nicht zum Eintrag. Bitte den Stapel erneut prüfen.';

    public const BAD_PAGES = 'Die Seiten des Scans liessen sich nicht lesen. Bitte erneut versuchen.';

    public const OTHER_BATCH = 'Dieser Eintrag gehört zu einem anderen Stapel (z. B. in einem zweiten Fenster geprüft). Bitte den Stapel erneut einlesen.';

    /** Ergebnis des letzten Stapels: [batch (zufällige ID), entries: Liste von [row (ID|null), pages, status]] */
    private const SESSION = 'zuteilung_scan';

    /** HMAC der in dieser Sitzung bereits gezählten Codes (Tagesgrenze, Auflage 772), nie der Code selbst */
    private const SESSION_COUNTED = 'zuteilung_scan_gezaehlt';

    private const STATUSES = ['ready', 'confirmed', 'scan_missing', 'paper_only', 'stale', 'not_confirmable', 'incomplete', 'no_right', 'unknown'];

    public function __construct(private readonly PaperCodeState $state) {}

    /**
     * Ergebnis des letzten Stapels für den Dokumenteneingang.
     *
     * @return array{entries: list<array<string, mixed>>, batch: string|null}
     */
    public function stack(Request $request): array
    {
        $list = $this->entries($request);
        // alle Code-Zeilen mit einer Abfrage (kein N+1 bei bis zu 300 Einträgen)
        $rows = DocumentCode::query()->with('student.transitionClass.school', 'student.round')
            ->whereIn('id', array_values(array_filter(array_column($list, 'row'))))->get()->keyBy('id');
        $entries = [];
        foreach ($list as $index => $entry) {
            // ZE2 nur mit dem Recht, auch beim erneuten Öffnen (Auflage 1354)
            if ($entry['row'] !== null && ($row = $rows->get($entry['row']))?->document === DocumentCodes::SECOND_DECISION && ! $this->mayReadDecisions($request, $row)) {
                $entry = ['row' => null, 'status' => 'no_right'] + $entry;
            }
            $entries[] = $this->describe($index, $entry, $entry['row'] !== null ? $rows->get($entry['row']) : null);
        }

        $batch = $request->session()->get(self::SESSION.'.batch');

        return ['entries' => $entries, 'batch' => is_string($batch) ? $batch : null];
    }

    /** Erkannte Codes des Stapels prüfen (ohne etwas zu ändern). */
    public function check(Request $request): RedirectResponse
    {
        // ein neuer Stapel ersetzt das Ergebnis, auch wenn er keinen Code enthält (Auflage 776)
        $request->session()->forget(self::SESSION);
        $request->validate([
            'pages' => ['required', 'array', 'min:1', 'max:'.self::MAX_PAGES],
            'pages.*.page' => ['required', 'integer', 'min:1', 'max:'.self::MAX_PAGES, 'distinct'],
            'pages.*.code' => ['required', 'string', 'max:64'],
        ], ['pages.required' => 'Im Scan wurde kein Dokumentcode gefunden.']);

        /** @var array<string, list<int>> $groups normalisierter Code bzw. «?n» → Seiten des Stapels */
        $groups = [];
        /** @var array<int, int|null> $parts Seite des Stapels → Seite des Blatts laut QR-Code (V8, Auflage 2200) */
        $parts = [];
        foreach ((array) $request->input('pages') as $i => $item) {
            $page = (int) $item['page'];
            $code = Code::normalize((string) $item['code']);
            $groups[$code ?? '?'.$i][] = $page;
            $parts[$page] = Code::page((string) $item['code']);
        }
        $this->countCodes($request, array_keys($groups));

        $entries = [];
        $unknown = 0;
        $counts = array_fill_keys(self::STATUSES, 0);
        foreach ($groups as $key => $pages) {
            sort($pages);
            $row = str_starts_with($key, '?') ? null : DocumentCodes::find($key);
            $status = $row === null ? 'unknown' : $this->status($request, $row);
            if ($row !== null && in_array($status, ['ready', 'scan_missing'], true) && SchoolModel::v8For($row->student)) {
                $ordered = self::inOrder($pages, $parts);
                $status = $ordered === null ? 'incomplete' : $status;
                $pages = $ordered ?? $pages;
            }
            // «kein Recht» zählt wie «unbekannt» für den Abbruch (Auflage 772)
            if (in_array($status, ['unknown', 'no_right'], true)) {
                $unknown++;
            }
            $counts[$status]++;
            if ($row !== null && $status !== 'no_right') {
                SecurityLog::record('paper_codes.lookup', Organization::id(), [
                    'step' => 'scan',
                    'result' => $status === 'stale' ? 'stale' : 'current',
                    'student_id' => $row->transition_student_id,
                    'round_id' => $row->student->transition_round_id,
                    'document' => $row->document,
                ]);
            }
            $entries[] = ['row' => $row !== null && $status !== 'no_right' ? $row->id : null, 'pages' => $pages, 'status' => $status];
        }
        if ($unknown > self::MAX_UNKNOWN) {
            SecurityLog::record('paper_codes.batch', Organization::id(), ['result' => 'aborted', 'pages' => count((array) $request->input('pages')), 'unknown' => $unknown]);
            throw ValidationException::withMessages(['pages' => self::TOO_MANY_UNKNOWN]);
        }
        SecurityLog::record('paper_codes.batch', Organization::id(), ['result' => 'checked', 'pages' => count((array) $request->input('pages'))] + array_filter($counts));
        $request->session()->put(self::SESSION, ['batch' => Str::random(32), 'entries' => $entries]);

        return $this->back();
    }

    /** «Neuer Stapel»: Ergebnis aus der Sitzung entfernen. */
    public function clear(Request $request): RedirectResponse
    {
        $request->session()->forget(self::SESSION);

        return $this->back();
    }

    private function back(): RedirectResponse
    {
        return redirect()->route('verwaltung.zuteilung.eingang', ['reiter' => 'scan']);
    }

    /** «Papier liegt vor» für einen Eintrag und den Scan dazu ablegen; antwortet nur mit diesem Eintrag. */
    public function store(Request $request, int $index, PaperConfirmation $paper, PaperScans $scans): JsonResponse
    {
        $entries = $this->entries($request);
        $entry = $entries[$index] ?? null;
        $request->validate(['confirm' => ['accepted']], ['confirm.accepted' => 'Bitte bestätigen, dass die Unterschriften auf dem Papier geprüft sind.']);
        // Stapel und Seiten müssen zum Eintrag passen: ein in einem anderen Fenster geprüfter Stapel ersetzt die Sitzung,
        // und der Index zeigte sonst auf ein anderes Kind (Fehlzuordnung)
        $request->validate(['batch' => ['required', 'string', 'max:64'], 'page_numbers' => ['required', 'array', 'max:'.ScanPdf::MAX_PAGES], 'page_numbers.*' => ['integer']]);
        $batch = $request->session()->get(self::SESSION.'.batch');
        $numbers = array_map('intval', (array) $request->input('page_numbers'));
        if (! is_string($batch) || ! hash_equals($batch, (string) $request->input('batch')) || ($entry !== null && $numbers !== $entry['pages'])) {
            throw ValidationException::withMessages(['scan' => self::OTHER_BATCH]);
        }
        $row = $entry !== null && $entry['row'] !== null
            ? DocumentCode::query()->with('student.form', 'student.round')->find($entry['row'])
            : null;
        // unvollständiges Blatt V8: Der Stand des Codes allein genügt nicht (Auflage 2200)
        if ($entry === null || $row === null || $entry['status'] === 'incomplete') {
            throw ValidationException::withMessages(['scan' => self::NOT_READY]);
        }
        $status = $this->status($request, $row);
        if (! in_array($status, ['ready', 'scan_missing'], true)) {
            $this->update($request, $index, $status);
            throw ValidationException::withMessages(['scan' => self::NOT_READY]);
        }
        // Blatt, auf dem die AHV-Nummer stehen kann: Das Papier zählt, der Scan wird weder verlangt noch gespeichert (#520, Auflage 1530)
        $jpegs = $row->may_show_social_security_number ? null : $this->pages($request, $entry['pages']);
        $user = $request->user();
        if (! $user instanceof User) {
            abort(401);
        }
        $student = $row->student;
        try {
            if ($status === 'ready') {
                $row->document === DocumentCodes::SPECIAL_NEEDS
                    ? $paper->confirm($student, $user, 'scan', $row)
                    : $paper->confirmDocument($student, $user, $row->document, 'scan', $row);
            }
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(['scan' => $e->validator->errors()->first() ?: self::NOT_READY]);
        } catch (HttpExceptionInterface) {
            throw ValidationException::withMessages(['scan' => self::NOT_READY]);
        }
        if ($jpegs === null) {

            return $this->processed($request, $index, $row, 'paper_only');
        }
        // Bestätigung und Ablage sind getrennt: scheitert die Ablage, bleibt der Eintrag «Papier bestätigt, Scan fehlt»
        try {
            $stored = $scans->store($student->refresh(), $row, $jpegs, $user);
        } catch (UniqueConstraintViolationException) {
            $stored = null;
        }
        if ($stored === null) {
            // gleichzeitig in einem zweiten Fenster abgelegt
            throw ValidationException::withMessages(['scan' => self::NOT_READY]);
        }

        return $this->processed($request, $index, $row, 'confirmed');
    }

    private function processed(Request $request, int $index, DocumentCode $row, string $status): JsonResponse
    {
        $this->update($request, $index, $status, processed: true);
        $row->load('student.transitionClass.school');

        return response()->json($this->describe($index, $this->entries($request)[$index], $row))->header('Cache-Control', 'no-store, private');
    }

    /** Gespeicherten Scan ansehen (Seite des Kindes), mit Recht je Dokument und Leseprotokoll. */
    public function view(Request $request, TransitionStudent $student, string $document): HttpResponse
    {
        $document = DocumentPath::document($document);
        $user = $request->user();
        if (! $user instanceof User || ! PaperScans::mayView($user, $student, $document)) {
            abort(404);
        }
        $scan = PaperScan::query()->where('transition_student_id', $student->id)->where('document', $document)->first();
        if ($scan === null) {
            abort(404);
        }
        // zeigt die Kontaktangaben (#999, Auflage 2521)
        abort_if(StudentView::sheetHidden($user, $student, $document), 403);
        // altes Formular: dieselbe Regel wie für die AHV-Nummer selbst (#446, Auflage 1350); zuerst, damit eine Ablehnung nicht als Zugriff zählt
        $socialSecurityNumber = $scan->mayShowSocialSecurityNumber();
        if ($socialSecurityNumber) {
            AccountRights::authorizeStudent($user, PaperScans::SOCIAL_SECURITY_NUMBER, $student->id);
        }
        if ($document === DocumentCodes::FORM) {
            AccountRights::authorizeSignedForm($user, $student->id);
        }
        if ($socialSecurityNumber) {
            ReadLog::socialSecurityNumbers('pdf', [$student->id], $student->transition_round_id);
        }
        $document === DocumentCodes::SPECIAL_NEEDS
            ? ReadLog::specialNeeds('pdf', [$student->id], $student->transition_round_id)
            : ReadLog::placementDecisions('pdf', [$student->id], $student->transition_round_id);
        SecurityLog::record('paper_scans.read', Organization::id(), ['student_id' => $student->id, 'round_id' => $student->transition_round_id, 'document' => $document]);

        return FormPdf::download($scan->pdf(), FormPdf::fileName('scan-'.$document, $student));
    }

    /**
     * Geprüfte Seiten des Eintrags als JPEG.
     *
     * @param  list<int>  $expected  Seiten des Eintrags
     * @return list<string>
     */
    private function pages(Request $request, array $expected): array
    {
        $request->validate([
            'pages' => ['required', 'array', 'min:1', 'max:'.ScanPdf::MAX_PAGES],
            'pages.*' => ['required', 'file', 'mimetypes:image/jpeg', 'max:'.(ScanPdf::MAX_PAGE_BYTES / 1024)],
        ], ['pages.required' => self::BAD_PAGES]);
        /** @var list<UploadedFile> $files */
        $files = array_values((array) $request->file('pages'));
        if (count($files) !== count($expected)) {
            throw ValidationException::withMessages(['scan' => self::PAGE_MISMATCH]);
        }
        $jpegs = array_map(fn (UploadedFile $file): string => (string) $file->get(), $files);
        try {
            foreach ($jpegs as $jpeg) {
                ScanPdf::inspect($jpeg);
            }
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['scan' => self::BAD_PAGES]);
        }

        return $jpegs;
    }

    /** Recht für ZE2, je Anfrage einmal gefragt: Ein Stapel zählt im Zugriffsprotokoll als ein Zugriff. Dazu das Schulhaus je Kind (#439). */
    private function mayReadDecisions(Request $request, DocumentCode $row): bool
    {
        $allowed = $request->attributes->get(self::SESSION.'.ze2');
        if (! is_bool($allowed)) {
            $allowed = $request->user()?->can('placement_decisions.read_sensitive') ?? false;
            $request->attributes->set(self::SESSION.'.ze2', $allowed);
        }

        $user = $request->user();

        return $allowed && $user instanceof User && HouseScope::has($user, $row->student, 'placement_decisions.read_sensitive');
    }

    /**
     * Seiten eines Blatts V8 in seiner Reihenfolge; null, wenn eine Seite fehlt oder doppelt ist (Auflage 2200). Ohne Seitenzahl
     * (Code von Hand eingegeben) zählt die Reihenfolge im Stapel.
     *
     * @param  list<int>  $pages
     * @param  array<int, int|null>  $parts
     * @return list<int>|null
     */
    private static function inOrder(array $pages, array $parts): ?array
    {
        if (count($pages) !== FormsV8::PAGES) {
            return null;
        }
        $free = array_values(array_diff(range(1, FormsV8::PAGES), array_map(fn (int $page): ?int => $parts[$page], $pages)));
        $ordered = [];
        foreach ($pages as $page) {
            $ordered[$parts[$page] ?? array_shift($free)] = $page;
        }
        ksort($ordered);

        return array_keys($ordered) === range(1, FormsV8::PAGES) ? array_values($ordered) : null;
    }

    /** Stand eines Codes für den Stapel. */
    private function status(Request $request, DocumentCode $row): string
    {
        if ($row->document === DocumentCodes::SECOND_DECISION && ! $this->mayReadDecisions($request, $row)) {
            return 'no_right';
        }
        if (! $this->state->isCurrent($row)) {
            return 'stale';
        }
        if (! PaperCodeState::confirmable($row)) {
            return 'not_confirmable';
        }
        if (PaperConfirmation::confirmedOn($row->student, $row->document) === null) {
            return 'ready';
        }
        if ($row->may_show_social_security_number) {
            return 'paper_only';
        }

        return PaperScans::exists($row->transition_student_id, $row->document) ? 'confirmed' : 'scan_missing';
    }

    /**
     * Höchstens 1000 Codes je Tag und Konto (Auflage 772), zusätzlich zum Rate-Limit je Anfrage. Gezählt werden nur Codes,
     * die in dieser Sitzung noch nicht geprüft wurden (erneutes Prüfen nach einer Korrektur in der Prüfliste zählt nicht
     * doppelt); in der Sitzung steht nur der HMAC des Codes.
     *
     * @param  list<string>  $keys  normalisierte Codes bzw. «?n» für ungültige Eingaben
     */
    private function countCodes(Request $request, array $keys): void
    {
        $counted = (array) $request->session()->get(self::SESSION_COUNTED, []);
        $new = [];
        foreach ($keys as $key) {
            $hash = str_starts_with($key, '?') ? null : Code::hash($key);
            if ($hash === null || ! in_array($hash, $counted, true)) {
                $new[] = $hash;
            }
        }
        $key = 'paper-scan-codes:'.($request->user()?->getAuthIdentifier() ?? $request->ip());
        if (RateLimiter::attempts($key) + count($new) > self::MAX_CODES_PER_DAY) {
            SecurityLog::record('paper_codes.batch', Organization::id(), ['result' => 'daily_limit', 'codes' => count($new)]);
            throw ValidationException::withMessages(['pages' => self::DAILY_LIMIT]);
        }
        if ($new !== []) {
            RateLimiter::increment($key, 86400, count($new));
        }
        $request->session()->put(self::SESSION_COUNTED, array_slice(array_values(array_unique([...$counted, ...array_filter($new)])), -self::MAX_CODES_PER_DAY));
    }

    /** @return list<array{row: string|null, pages: list<int>, status: string, processed?: bool}> */
    private function entries(Request $request): array
    {
        $entries = $request->session()->get(self::SESSION.'.entries');

        return is_array($entries) ? array_values($entries) : [];
    }

    private function update(Request $request, int $index, string $status, bool $processed = false): void
    {
        $entries = $this->entries($request);
        if (isset($entries[$index])) {
            $entries[$index] = ['status' => $status, 'processed' => $processed] + $entries[$index];
            $request->session()->put(self::SESSION.'.entries', $entries);
        }
    }

    /**
     * Eintrag für die Oberfläche: Seiten, Stand, Kind und Dokument (ohne Kind und Dokument bei «unbekannt» und «kein
     * Recht», Auflage 773). Der Stand wird beim Anzeigen nicht neu berechnet; Ablegen prüft erneut.
     *
     * @param  array{row: string|null, pages: list<int>, status: string, processed?: bool}  $entry
     * @return array<string, mixed>
     */
    private function describe(int $index, array $entry, ?DocumentCode $row): array
    {
        $status = $entry['status'];
        if ($row === null && ! in_array($status, ['unknown', 'no_right'], true)) {
            $status = 'unknown';
        }
        $student = $row?->student;
        $storesScan = $row?->may_show_social_security_number !== true;

        return [
            'index' => $index,
            'pages' => $entry['pages'],
            'status' => $status,
            'state' => match (true) {
                $entry['processed'] ?? false => IntakeState::Processed,
                in_array($status, ['ready', 'scan_missing'], true) => $storesScan ? IntakeState::Recognized : IntakeState::PaperOnly,
                in_array($status, ['confirmed', 'paper_only'], true) => IntakeState::Existing,
                $status === 'unknown' => IntakeState::Unknown,
                default => IntakeState::Invalid,
            },
            'stores_scan' => $storesScan,
            // V8: Seiten geprüft und geordnet, keine Rückfrage zu mehreren Seiten mit demselben Code
            'complete' => $student !== null && SchoolModel::v8For($student),
            'student' => $student === null ? null : [
                'id' => $student->id,
                'name' => trim($student->given_name.' '.$student->family_name),
                'class' => $student->transitionClass?->name,
                'school' => $student->schoolName(),
            ],
            'document' => $row?->document,
            'document_label' => $row !== null ? (DocumentCodes::LABELS[$row->document] ?? $row->document) : null,
            'printed_on' => $row?->created_at?->toDateString(),
        ];
    }
}
