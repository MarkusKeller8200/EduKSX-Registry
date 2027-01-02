<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\HouseScope;
use App\Http\Controllers\Controller;
use App\Models\Learner;
use App\Models\PaperScan;
use App\Models\RoleRequest;
use App\Models\SignedDocument;
use App\Models\SignedOriginal;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Support\MemoryZip;
use App\Support\Organization;
use App\Transition\Parents\ContactProtection;
use App\Transition\Parents\Slots\AppointmentSight;
use App\Transition\Scan\PaperScans;
use App\Transition\StudentView;
use App\Transition\SubjectAccess\SubjectAccessHandovers;
use App\Transition\SubjectAccess\SubjectAccessPdf;
use App\Transition\SubjectAccess\SubjectAccessReport;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * Auskunft nach § 20 IDG (#23, Entscheide U60–U63, Auflagen 930–955): Seite mit Auswahl und Download als JSON oder PDF.
 * Recht subject_access.export (Zusatzrolle «Auskunft», Auflage 949), frischer zweiter Faktor und throttle an der Route.
 * Pflicht: Geschäftsnummer (Muster wie Rollenanträge und mindestens eine Ziffer, keine Namen), Bestätigung «Gesuch schriftlich, Identität geprüft»
 * und beim Kind «Vertretungsbefugnis bzw. Urteilsfähigkeit geprüft» (Auflagen 935, 950). Freitexte im Klartext nur mit
 * eigener Bestätigung (Auflage 951). Datei direkt in der Antwort, nie auf dem Server (Auflagen 933, 953), Dateiname mit
 * bereinigter Geschäftsnummer und Datum, ohne Namen und UUID (Auflage 954). Protokoll nur mit IDs (Auflage 934).
 *
 * Kopien (#259, Auflagen 942, 1005–1011): nur bei der Auskunft über das Kind und nur mit der Option «Kopien beilegen»
 * (Vorgabe aus) und eigener Bestätigung; dann ZIP mit der Auskunft im gewählten Format und dem Ordner «Kopien»
 * (Scans, signierte PDF; Rückseite nur mit K4). Das ZIP entsteht im Arbeitsspeicher (MemoryZip), die Kopien werden
 * einzeln entschlüsselt; Grenze `registry.subject_access.copies_max_mb` vor dem Entschlüsseln. Protokoll mit der
 * Anzahl Dateien, ohne Dateinamen.
 *
 * Personen nur aus der Schullaufbahn (#267, Entscheid U64, Auflagen 1012–1019): `showLearner`/`exportLearner` am
 * Learner, gleiche Route-Gruppe (Recht, frischer zweiter Faktor, throttle). Gesuchstellende Person: die lernende Person
 * selbst oder die gesetzliche Vertretung (in der Registry nicht erfasst, keine Namen); Vertretungsbefugnis bzw.
 * Urteilsfähigkeit ausserhalb geprüft (Pflicht-Bestätigung). Ohne Kopien; verknüpfte Übertrittsdaten nur als Hinweis.
 *
 * Vorschau (#1022) und bestätigte Übergabe (#1023) für beide Seiten, Auflagen 2590–2593.
 */
class SubjectAccessController extends Controller
{
    public const FORMATS = ['json', 'pdf'];

    private const HEADERS = [
        'Cache-Control' => 'no-store, private',
        'X-Content-Type-Options' => 'nosniff',
        'X-Robots-Tag' => 'noindex, nofollow',
    ];

    /** Geschäftsnummer der Auskunft enthält mindestens eine Ziffer (kein Name als Nummer); Rollenanträge unverändert. */
    public const REFERENCE_DIGIT = '/[0-9]/';

    public function show(Request $request, TransitionStudent $student): Response
    {
        $user = $this->user($request);
        self::denyProtected($user, $student);
        $personal = HouseScope::granted($user, $student, 'transition_students.read_personal');
        $people = $student->guardians()->orderBy('position')->get();
        $overview = ['student' => SubjectAccessReport::overview($user, $student)];
        foreach ($people as $guardian) {
            $overview['guardian_'.$guardian->position] = SubjectAccessReport::overview($user, $student, $guardian);
        }
        $guardians = $people->map(fn (TransitionGuardian $g): array => [
            'position' => $g->position,
            // Beziehung ist K2: ohne Recht nur die Position
            'label' => 'Erziehungsberechtigte Person '.$g->position.($personal ? ' ('.$g->relationship_type->label().')' : ''),
        ])->values()->all();

        return Inertia::render('verwaltung/kinder/auskunft', [
            'student' => [
                'id' => $student->id,
                'name' => $student->given_name.' '.$student->family_name,
                'class' => $student->className(),
                'class_id' => $student->transition_class_id,
                'not_entering' => $student->not_entering_at !== null,
                // nur für die bearbeitende Person, nie in der Datei (#841, Auflage 2214)
                'contact_protected' => ContactProtection::applies($student),
                'appointment_restricted' => AppointmentSight::perPerson($student) || ($student->form->preliminary_talk_restricted ?? false),
            ],
            'guardians' => $guardians,
            'omitted' => SubjectAccessReport::omittedFor($user, $student),
            // Kategorien mit Anzahl je betroffene Person, ohne Werte (#1022)
            'overview' => $overview,
            'handovers' => SubjectAccessHandovers::for('student_id', $student->id),
            'today' => SubjectAccessHandovers::today(),
            'not_included' => SubjectAccessReport::NOT_INCLUDED,
            'handling' => SubjectAccessReport::HANDLING,
            'copies' => [
                'special_omitted' => ! HouseScope::has($user, $student, 'transition_students.read_special_needs'),
                'old_form_omitted' => PaperScans::oldFormWithheld($user, $student),
                'max_mb' => self::copiesMaxMb(),
                'notice' => SubjectAccessReport::COPIES_NOTICE,
            ],
            'csrf_token' => csrf_token(),
            'old' => self::oldInput($request),
        ]);
    }

    public function export(Request $request, TransitionStudent $student, SubjectAccessPdf $pdf): HttpResponse
    {
        $user = $this->user($request);
        self::denyProtected($user, $student);
        ['report' => $report, 'details' => $details, 'format' => $format, 'position' => $position, 'copies' => $withCopies] = self::studentReport($request, $user, $student);
        $reference = $details['reference'];

        // Zuerst die Datei bauen, erst danach Lese- und Sicherheitsprotokoll (kein Protokoll ohne Datei)
        $reads = $report;
        /** @var list<array{type: 'scan'|'signed'|'original', id: string, path: string}> $copies */
        $copies = is_array($report['_copies'] ?? null) ? $report['_copies'] : [];
        unset($report['_reads'], $report['_copies']);
        if ($withCopies) {
            self::checkCopiesSize($copies);
        }
        $name = self::fileName($position, $reference, $format);
        $body = $format === 'pdf'
            ? $pdf->bytes($report)
            : (string) json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $contentType = $format === 'pdf' ? 'application/pdf' : 'application/json; charset=UTF-8';
        if ($withCopies) {
            $body = self::zip($name, $body, $copies);
            $name = self::fileName($position, $reference, 'zip');
            $contentType = 'application/zip';
        }

        SubjectAccessReport::logReads($reads, $student);
        SecurityLog::record(SubjectAccessHandovers::EXPORTED, Organization::id(), $details + ['format' => $format]);

        return response($body, 200, [
            'Content-Type' => $contentType,
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            ...self::HEADERS,
        ]);
    }

    /**
     * Vorschau (#1022): genau der Inhalt der Datei mit denselben Pflichtangaben, als JSON für die Seite. Jeder Abruf steht wie der
     * Download in den Leseprotokollen und als `subject_access.previewed` im Sicherheitsprotokoll. Kopien erscheinen nur mit Namen.
     */
    public function preview(Request $request, TransitionStudent $student): JsonResponse
    {
        $user = $this->user($request);
        self::denyProtected($user, $student);
        ['report' => $report, 'details' => $details] = self::studentReport($request, $user, $student);

        return self::previewResponse($report, $details, $student);
    }

    /** Übergabe einer erstellten Auskunft bestätigen (#1023). */
    public function handOver(Request $request, TransitionStudent $student): RedirectResponse
    {
        self::denyProtected($this->user($request), $student);

        return self::confirmHandover($request, 'student_id', $student->id);
    }

    /**
     * Angaben prüfen und Auskunft zusammenstellen, für Datei und Vorschau.
     *
     * @return array{report: array<string, mixed>, details: array<string, mixed>, format: string, position: int|null, copies: bool}
     */
    private static function studentReport(Request $request, User $user, TransitionStudent $student): array
    {
        $positions = $student->guardians()->pluck('position')->map(fn (mixed $p): string => 'guardian_'.$p)->all();
        $data = $request->validate([
            'subject' => ['required', Rule::in(['student', ...$positions])],
            'requester' => ['required_if:subject,student', 'nullable', Rule::in(['student', ...$positions])],
            'format' => ['required', Rule::in(self::FORMATS)],
            'reference' => ['required', 'string', 'min:3', 'max:50', 'regex:'.RoleRequest::REFERENCE_PATTERN, 'regex:'.self::REFERENCE_DIGIT],
            'confirmed' => ['accepted'],
            'authority_confirmed' => ['exclude_unless:subject,student', 'accepted'],
            'free_text' => ['nullable', 'boolean'],
            'copies' => ['exclude_unless:subject,student', 'nullable', 'boolean'],
            'copies_confirmed' => ['exclude_unless:subject,student', 'exclude_unless:copies,1', 'accepted'],
        ], [
            'subject.in' => 'Bitte wählen, über wen die Auskunft erteilt wird.',
            'requester.required_if' => 'Bitte die gesuchstellende Person wählen.',
            'requester.in' => 'Bitte die gesuchstellende Person wählen.',
            'reference.required' => 'Bitte die Geschäftsnummer des Gesuchs angeben.',
            'reference.min' => 'Bitte die Geschäftsnummer des Gesuchs angeben.',
            'reference.regex' => 'Nur Geschäftsnummer mit mindestens einer Ziffer: Buchstaben, Ziffern, Leerzeichen, Punkt, Schrägstrich und Bindestrich, keine Namen.',
            'confirmed.accepted' => 'Bitte bestätigen, dass das Gesuch schriftlich vorliegt und die Identität geprüft ist.',
            'authority_confirmed.accepted' => 'Bitte bestätigen, dass die Vertretungsbefugnis bzw. die Urteilsfähigkeit geprüft ist.',
            'copies_confirmed.accepted' => 'Bitte bestätigen, dass die Kopien vor der Übergabe auf Angaben Dritter geprüft werden.',
        ]);
        $reference = trim((string) $data['reference']);
        $format = (string) $data['format'];
        $freeText = (bool) ($data['free_text'] ?? false);
        $withCopies = $data['subject'] === 'student' && (bool) ($data['copies'] ?? false);

        if ($data['subject'] === 'student') {
            $requester = (string) $data['requester'];
            $report = SubjectAccessReport::forStudent($user, $student, $requester, $reference, $freeText, $withCopies);
            $position = null;
        } else {
            $position = (int) substr((string) $data['subject'], -1);
            $guardian = $student->guardians()->where('position', $position)->first();
            if ($guardian === null) {
                throw ValidationException::withMessages(['subject' => 'Diese erziehungsberechtigte Person ist nicht erfasst.']);
            }
            $requester = 'guardian_'.$position;
            $report = SubjectAccessReport::forGuardian($user, $student, $guardian, $reference);
        }

        return [
            'report' => $report,
            'details' => [
                'subject' => $position === null ? 'student' : 'guardian',
                'student_id' => $student->id,
                'guardian_position' => $position,
                'requester' => $requester,
                'free_text' => $data['subject'] === 'student' ? $freeText : false,
                ...self::categoryKeys($report),
                'reference' => $reference,
                // Anzahl beigelegter Kopien, ohne Dateinamen und Inhalte (Auflage 1011)
                'copies_requested' => $withCopies,
                'copies' => count((array) ($report['_copies'] ?? [])),
            ],
            'format' => $format,
            'position' => $position,
            'copies' => $withCopies,
        ];
    }

    /**
     * Die Auskunft enthält die Kontaktangaben und ist nur vollständig richtig (§ 20 IDG): Bei Schutz erstellt sie, wer sie sieht,
     * auch mit der Zusatzrolle «Auskunft» (#999, Auflage 2522).
     */
    private static function denyProtected(User $user, TransitionStudent $student): void
    {
        StudentView::denyHiddenContacts($user, $student, 'subject_access', 'Die Auskunft erstellt die Schulverwaltung.');
    }

    /** Auskunft über eine Person nur aus der Schullaufbahn (#267): Seite mit Auswahl, ohne Daten und ohne Protokoll. */
    public function showLearner(Request $request, Learner $learner): Response
    {
        $user = $this->user($request);
        // Übertrittsdaten nur als Hinweis mit Link, ohne Daten (Auflage 1018)
        // Bei mehreren verknüpften Kindern das zuletzt erfasste, deterministisch
        $studentId = HouseScope::sight($user, 'placement_decisions.read')->students(TransitionStudent::query())->where('learner_id', $learner->id)
            ->orderByDesc('created_at')->orderByDesc('id')->value('id');

        return Inertia::render('verwaltung/schullaufbahn/auskunft', [
            'learner' => [
                'id' => $learner->id,
                'name' => $learner->given_name.' '.$learner->family_name,
            ],
            'transition_student_id' => is_string($studentId) ? $studentId : null,
            'transition_notice' => ['title' => SubjectAccessReport::LEARNER_TRANSITION_TITLE, 'text' => SubjectAccessReport::LEARNER_TRANSITION_TEXT],
            'requesters' => array_map(fn (string $key): array => ['value' => $key, 'label' => SubjectAccessReport::REQUESTERS[$key]], SubjectAccessReport::LEARNER_REQUESTERS),
            'omitted' => SubjectAccessReport::omittedForLearner($user, $learner),
            'overview' => SubjectAccessReport::overviewForLearner($user, $learner),
            'handovers' => SubjectAccessHandovers::for('learner_id', $learner->id),
            'today' => SubjectAccessHandovers::today(),
            'not_included' => SubjectAccessReport::LEARNER_NOT_INCLUDED,
            'part_notice' => SubjectAccessReport::LEARNER_PART_NOTICE,
            'handling' => SubjectAccessReport::HANDLING,
            'csrf_token' => csrf_token(),
            'old' => self::oldInput($request),
        ]);
    }

    /** Datei der Auskunft aus der Schullaufbahn (#267, Auflagen 1012–1019). */
    public function exportLearner(Request $request, Learner $learner, SubjectAccessPdf $pdf): HttpResponse
    {
        ['report' => $report, 'details' => $details, 'format' => $format] = self::learnerReport($request, $this->user($request), $learner);
        // Zuerst die Datei bauen, erst danach Lese- und Sicherheitsprotokoll (kein Protokoll ohne Datei)
        $reads = $report;
        unset($report['_reads'], $report['_copies']);
        $body = $format === 'pdf'
            ? $pdf->bytes($report)
            : (string) json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        SubjectAccessReport::logReads($reads, null);
        SecurityLog::record(SubjectAccessHandovers::EXPORTED, Organization::id(), $details + ['format' => $format]);

        return response($body, 200, [
            'Content-Type' => $format === 'pdf' ? 'application/pdf' : 'application/json; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.self::learnerFileName($details['reference'], $format).'"',
            ...self::HEADERS,
        ]);
    }

    /** Vorschau der Auskunft aus der Schullaufbahn (#1022), wie {@see preview()}. */
    public function previewLearner(Request $request, Learner $learner): JsonResponse
    {
        ['report' => $report, 'details' => $details] = self::learnerReport($request, $this->user($request), $learner);

        return self::previewResponse($report, $details, null);
    }

    /** Übergabe einer Auskunft aus der Schullaufbahn bestätigen (#1023). */
    public function handOverLearner(Request $request, Learner $learner): RedirectResponse
    {
        return self::confirmHandover($request, 'learner_id', $learner->id);
    }

    /** @return array{report: array<string, mixed>, details: array<string, mixed>, format: string} */
    private static function learnerReport(Request $request, User $user, Learner $learner): array
    {
        $data = $request->validate([
            'requester' => ['required', Rule::in(SubjectAccessReport::LEARNER_REQUESTERS)],
            'format' => ['required', Rule::in(self::FORMATS)],
            'reference' => ['required', 'string', 'min:3', 'max:50', 'regex:'.RoleRequest::REFERENCE_PATTERN, 'regex:'.self::REFERENCE_DIGIT],
            'confirmed' => ['accepted'],
            'authority_confirmed' => ['accepted'],
            'free_text' => ['nullable', 'boolean'],
        ], [
            'requester.required' => 'Bitte die gesuchstellende Person wählen.',
            'requester.in' => 'Bitte die gesuchstellende Person wählen.',
            'reference.required' => 'Bitte die Geschäftsnummer des Gesuchs angeben.',
            'reference.min' => 'Bitte die Geschäftsnummer des Gesuchs angeben.',
            'reference.regex' => 'Nur Geschäftsnummer mit mindestens einer Ziffer: Buchstaben, Ziffern, Leerzeichen, Punkt, Schrägstrich und Bindestrich, keine Namen.',
            'confirmed.accepted' => 'Bitte bestätigen, dass das Gesuch schriftlich vorliegt und die Identität geprüft ist.',
            'authority_confirmed.accepted' => 'Bitte bestätigen, dass die Vertretungsbefugnis bzw. die Urteilsfähigkeit ausserhalb der Registry geprüft ist.',
        ]);
        $reference = trim((string) $data['reference']);
        $format = (string) $data['format'];
        $freeText = (bool) ($data['free_text'] ?? false);
        $requester = (string) $data['requester'];

        $report = SubjectAccessReport::forLearner($user, $learner, $requester, $reference, $freeText);

        return [
            'report' => $report,
            // Nur IDs und Art der gesuchstellenden Person, keine Namen (Auflage 1017)
            'details' => [
                'subject' => 'learner',
                'learner_id' => $learner->id,
                'requester' => $requester,
                'free_text' => $freeText,
                ...self::categoryKeys($report),
                'reference' => $reference,
            ],
            'format' => $format,
        ];
    }

    /**
     * Enthaltene und fehlende Kategorien fürs Protokoll.
     *
     * @param  array<string, mixed>  $report
     * @return array{categories: list<string>, omitted: list<string>}
     */
    private static function categoryKeys(array $report): array
    {
        $keys = ['categories' => [], 'omitted' => []];
        foreach (is_array($report['categories'] ?? null) ? $report['categories'] : [] as $category) {
            $keys[$category['status'] === 'omitted' ? 'omitted' : 'categories'][] = (string) $category['key'];
        }

        return $keys;
    }

    /**
     * @param  array<string, mixed>  $report
     * @param  array<string, mixed>  $details
     */
    private static function previewResponse(array $report, array $details, ?TransitionStudent $student): JsonResponse
    {
        SubjectAccessReport::logReads($report, $student);
        SecurityLog::record('subject_access.previewed', Organization::id(), $details);

        return response()->json(array_intersect_key($report, array_flip(['notices', 'categories', 'recipients', 'not_included'])), 200, self::HEADERS);
    }

    /** @param  'student_id'|'learner_id'  $key */
    private static function confirmHandover(Request $request, string $key, string $id): RedirectResponse
    {
        $data = $request->validate([
            'export' => ['required', 'uuid'],
            'handed_over_on' => ['required', 'date_format:Y-m-d'],
            'method' => ['required', Rule::in(array_keys(SubjectAccessHandovers::METHODS))],
        ], [
            'handed_over_on.required' => 'Bitte das Datum der Übergabe angeben.',
            'handed_over_on.date_format' => 'Bitte ein gültiges Datum angeben.',
            'method.required' => 'Bitte die Art der Übergabe wählen.',
            'method.in' => 'Bitte die Art der Übergabe wählen.',
        ]);
        SubjectAccessHandovers::confirm($key, $id, (string) $data['export'], (string) $data['handed_over_on'], (string) $data['method']);

        return back()->with('status', 'Übergabe festgehalten. Bitte die Datei jetzt vom Computer löschen.');
    }

    /** Dateiname der Auskunft aus der Schullaufbahn (#267), z. B. «auskunft-schullaufbahn-DS-2027-4-2026-12-13.pdf». */
    public static function learnerFileName(string $reference, string $format): string
    {
        return 'auskunft-schullaufbahn-'.self::cleanReference($reference).'-'.now()->format('Y-m-d').'.'.$format;
    }

    /** Geschäftsnummer für den Dateinamen: nur Buchstaben, Ziffern und Bindestriche, höchstens 50 Zeichen. */
    private static function cleanReference(string $reference): string
    {
        $clean = trim((string) preg_replace('/-+/', '-', (string) preg_replace('/[^A-Za-z0-9]+/', '-', $reference)), '-');

        return substr($clean !== '' ? $clean : 'ohne-nummer', 0, 50);
    }

    /**
     * Dateiname mit bereinigter Geschäftsnummer und Datum, ohne Namen und UUID (Auflage 954), z. B.
     * «auskunft-kind-DS-2026-17-2026-12-12.json».
     */
    public static function fileName(?int $guardianPosition, string $reference, string $format): string
    {
        $clean = self::cleanReference($reference);
        $subject = $guardianPosition === null ? 'kind' : 'erziehungsberechtigte-'.$guardianPosition;

        return 'auskunft-'.$subject.'-'.$clean.'-'.now()->format('Y-m-d').'.'.$format;
    }

    /** Grösste Summe der Kopien in MB (Speicher: ZIP im Arbeitsspeicher, Auflage 1009). */
    public static function copiesMaxMb(): int
    {
        return max(1, (int) config('registry.subject_access.copies_max_mb', 50));
    }

    /**
     * Grösse der Kopien vor dem Entschlüsseln prüfen (aus size_bytes, ohne Inhalt zu laden); darüber kein Download und
     * kein Protokoll (Auflage 1009).
     *
     * @param  list<array{type: 'scan'|'signed'|'original', id: string, path: string}>  $copies
     */
    private static function checkCopiesSize(array $copies): void
    {
        $ids = ['scan' => [], 'signed' => [], 'original' => []];
        foreach ($copies as $copy) {
            $ids[$copy['type']][] = $copy['id'];
        }
        $total = (int) PaperScan::query()->whereIn('id', $ids['scan'])->sum('size_bytes')
            + (int) SignedDocument::query()->whereIn('id', $ids['signed'])->sum('size_bytes')
            + (int) SignedOriginal::query()->whereIn('id', $ids['original'])->sum('size_bytes');
        if ($total > self::copiesMaxMb() * 1024 * 1024) {
            throw ValidationException::withMessages(['copies' => 'Die Kopien sind zusammen grösser als '.self::copiesMaxMb().' MB. Bitte die Auskunft ohne Kopien erstellen und die Dateien einzeln über die Seite des Kindes herunterladen.']);
        }
    }

    /**
     * ZIP im Arbeitsspeicher: Auskunft und Ordner «Kopien»; jede Kopie einzeln geladen, entschlüsselt (mit Prüfsumme)
     * und gleich wieder freigegeben, nie als Datei (Auflage 1008). Das Archiv liegt nur einmal im Speicher
     * (`MemoryZip::bytes` übergibt die Daten ohne zweite Vollkopie).
     *
     * Wurde eine Kopie zwischen Bericht und ZIP gelöscht oder stimmt ihre Prüfsumme nicht, gibt es eine Meldung statt
     * eines Fehlers 404/500 – ohne Datei und ohne Protokoll, weil beides erst nach dem ZIP entsteht.
     *
     * @param  list<array{type: 'scan'|'signed'|'original', id: string, path: string}>  $copies
     */
    private static function zip(string $reportName, string $report, array $copies): string
    {
        $zip = new MemoryZip;
        $zip->add($reportName, $report);
        foreach ($copies as $copy) {
            $model = match ($copy['type']) {
                'scan' => PaperScan::query()->whereKey($copy['id'])->first(),
                'signed' => SignedDocument::query()->whereKey($copy['id'])->first(),
                'original' => SignedOriginal::query()->whereKey($copy['id'])->first(),
            };
            if ($model === null) {
                throw ValidationException::withMessages(['copies' => 'Eine Kopie wurde während der Erstellung gelöscht. Bitte die Auskunft neu erstellen.']);
            }
            try {
                $bytes = $model->pdf();
            } catch (InvalidArgumentException|DecryptException) {
                throw ValidationException::withMessages(['copies' => 'Eine Kopie lässt sich nicht lesen (Prüfsumme oder Verschlüsselung stimmt nicht). Bitte die Auskunft ohne Kopien erstellen und die beschädigte Datei melden.']);
            }
            unset($model);
            $zip->add($copy['path'], $bytes);
            unset($bytes);
        }

        return $zip->bytes();
    }

    /**
     * Eingaben nach einem Prüffehler zurückgeben (#262, WCAG 3.3.1): nur die Felder dieses Formulars, als Text.
     *
     * @return array<string, string>
     */
    public static function oldInput(Request $request): array
    {
        $old = [];
        foreach (['subject', 'requester', 'format', 'reference', 'confirmed', 'authority_confirmed', 'free_text', 'copies', 'copies_confirmed'] as $key) {
            $value = $request->old($key);
            if (is_string($value) && $value !== '') {
                $old[$key] = mb_substr($value, 0, 50);
            }
        }

        return $old;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(401);
        }

        return $user;
    }
}
