<?php

namespace App\Signature;

use App\Access\AccountRights;
use App\Access\HouseScope;
use App\Models\OnsiteSignature;
use App\Models\PaperScan;
use App\Models\SignatureRequest;
use App\Models\SignedDocument;
use App\Models\SignedOriginal;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Support\Organization;
use App\Transition\Form\DocumentCodes;
use App\Transition\Form\FormPdf;
use App\Transition\Form\FormsV8;
use App\Transition\Form\Templates\FormTemplateIncomplete;
use App\Transition\Form\Templates\FormTemplateWithdrawn;
use App\Transition\Form\TransitionFormService;
use App\Transition\Parents\ContactProtection;
use App\Transition\Scan\PaperScans;
use App\Transition\SchoolModel;
use App\Transition\StudentView;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Unterschriebene Blätter im Original aufbewahren (#833, U157, Entscheide 30.12.2026, Auflagen 2434–2442).
 *
 * - Vor Ort: Nach der letzten nötigen Unterschrift entsteht das Blatt einmal und bleibt so. Später geänderte Personalien,
 *   Logos oder Rechtsgrundlagen verändern es nicht mehr.
 * - Korrektur (Wiederöffnen): Das unterschriebene Blatt gilt nicht mehr und bleibt als «Ersetzt» bis zu seiner bisherigen
 *   Löschfrist, nie länger. Die Beilage «Fördermassnahmen» wird stattdessen sofort gelöscht.
 * - Ersetzte Blätter liegen nur hier. Alles, was nach geltenden Unterschriften fragt (Export, Escola, Zähler, Lehrpersonen,
 *   Eltern), sieht sie darum nicht.
 */
final class SignedOriginals
{
    public const ONSITE = 'onsite';

    public const SCAN = 'scan';

    public const DEEPSIGN = 'deepsign';

    public const SOURCES = [
        self::ONSITE => 'Vor Ort unterschrieben',
        self::SCAN => 'Scan des unterschriebenen Blatts',
        self::DEEPSIGN => 'Digital unterschrieben (Deepsign)',
    ];

    public function __construct(
        private readonly FormPdf $pdf,
        private readonly DocumentCodes $codes,
    ) {}

    /**
     * Vor Ort fertig unterschriebenes Blatt ablegen; in der Transaktion aufrufen, die das Kind sperrt. Ohne Eintrag im
     * Sicherheitsprotokoll: Daraus liesse sich ableiten, wer am Gespräch fehlte (Auflage 2244).
     */
    public function storeOnsite(TransitionStudent $student, string $document): void
    {
        $signedAt = OnsiteSignatures::completedAt($student, $document);
        // vor dem Update unterschrieben: Zugesagt war das Löschen beim Wiederöffnen (Auflage 2435)
        if ($signedAt === null || collect(OnsiteSignatures::of($student)[$document] ?? [])->contains(fn ($row): bool => ! $row->keep_sheet)) {
            return;
        }
        $deleteAfter = PaperScans::deleteAfter($student, $document);
        if ($deleteAfter->isPast()) {
            return;
        }
        $bytes = match ($document) {
            DocumentCodes::FORM => $this->pdf->formBytes($student, withOrigin: TransitionFormService::originOpen($student)),
            DocumentCodes::FIRST_DECISION => $this->pdf->placementDecisionBytes($student, 1),
            DocumentCodes::SECOND_DECISION => $this->pdf->placementDecisionBytes($student, 2),
            default => $this->pdf->specialNeedsBytes($student),
        };
        // V8: das Blatt, das beim Unterschreiben festgehalten wurde (FormsV8::pin)
        $sheet = $document !== DocumentCodes::FORM && SchoolModel::v8For($student) ? FormsV8::signedSheet($student, $document) : null;
        $sheet ??= $this->codes->rowFor($student, $document, $this->pdf->documentValues($student, $document));
        self::supersede($student->id, $document);
        $original = new SignedOriginal([
            'transition_student_id' => $student->id,
            'document' => $document,
            'source' => self::ONSITE,
            'version' => self::nextVersion($student->id, $document),
            'document_code_id' => $sheet->id,
            'signed_at' => $signedAt,
            'delete_after' => $deleteAfter,
        ]);
        $original->setPdf($bytes);
        $original->save();
    }

    /**
     * Nach einer Änderung der erfassten Personen: Ist ein Dokument dadurch vollständig unterschrieben (die fehlende Person muss nicht
     * mehr unterschreiben), entsteht das Blatt jetzt; fehlt neu eine Unterschrift, gilt das bisherige nicht mehr.
     */
    public static function settle(string $studentId): void
    {
        $documents = OnsiteSignature::query()->where('transition_student_id', $studentId)->distinct()->pluck('document')->all();
        if ($documents === []) {
            return;
        }
        DB::transaction(function () use ($studentId, $documents): void {
            $student = TransitionStudent::query()->whereKey($studentId)->lockForUpdate()->first();
            if ($student === null || $student->not_entering_at !== null || $student->form?->submitted_at === null) {
                return;
            }
            foreach (OnsiteSignatures::documents($student) as $document => $kind) {
                if (! in_array($document, $documents, true)) {
                    continue;
                }
                $complete = OnsiteSignatures::completedAt($student, $document) !== null;
                $current = self::current($studentId, $document) !== null;
                if ($complete && ! $current && ! OnsiteSignatures::signedElsewhere($student, $document, $kind)) {
                    try {
                        app(self::class)->storeOnsite($student, $document);
                    } catch (FormTemplateWithdrawn|FormTemplateIncomplete) {
                        // Fassung des Formulars gelöscht: Dieses Blatt lässt sich nicht mehr erzeugen, es gab es auch nie
                        continue;
                    }
                } elseif (! $complete && $current) {
                    self::supersede($studentId, $document);
                }
            }
        });
    }

    /** {@see settle()} nach dem Commit; ein Fehler beim Erzeugen hält die Änderung nicht auf, das Wiederöffnen holt es nach. */
    public static function settleAfterCommit(string $studentId): void
    {
        DB::afterCommit(function () use ($studentId): void {
            try {
                self::settle($studentId);
            } catch (Throwable $e) {
                report($e);
            }
        });
    }

    /** Geltendes Blatt, vor Ort unterschrieben, ohne Inhalt. */
    public static function current(string $studentId, string $document): ?SignedOriginal
    {
        return SignedOriginal::query()->withoutContent()->where('transition_student_id', $studentId)->where('document', $document)->whereNull('superseded_at')->first();
    }

    /**
     * Gespeichertes Blatt statt eines neu berechneten für die üblichen Ausgaben. Sind Kontaktangaben geschützt, bleibt es beim
     * berechneten Blatt ohne sie: Das gespeicherte zeigt vielleicht die Adresse von vorher (Auflage 2439).
     */
    public static function deliverable(TransitionStudent $student, string $document): ?SignedOriginal
    {
        if ($student->form?->submitted_at === null || ContactProtection::applies($student) || OnsiteSignatures::completedAt($student, $document) === null) {
            return null;
        }

        return SignedOriginal::query()->where('transition_student_id', $student->id)->where('document', $document)->whereNull('superseded_at')->first();
    }

    /** Das vor Ort unterschriebene Blatt gilt nicht mehr: als «Ersetzt» behalten, die Beilage «Fördermassnahmen» löschen. */
    public static function supersede(string $studentId, ?string $document = null): void
    {
        $rows = SignedOriginal::query()->withoutContent()->where('transition_student_id', $studentId)->whereNull('superseded_at')
            ->when($document !== null, fn ($q) => $q->where('document', $document))->get();
        foreach ($rows as $row) {
            if ($row->document === DocumentCodes::SPECIAL_NEEDS) {
                $row->delete();
                self::logDeleted(1, 'corrected', $row->document);

                continue;
            }
            $row->forceFill(['superseded_at' => now()])->save();
            self::logReplaced($row);
        }
    }

    /** Geltende Blätter löschen statt behalten, weil sie eine falsche Person zeigen (Auflage 2438). */
    public static function discardCurrent(TransitionStudent $student): void
    {
        SignedOriginal::query()->withoutContent()->where('transition_student_id', $student->id)->whereNull('superseded_at')->get()
            ->each(fn (SignedOriginal $row) => self::discard($row, $student));
    }

    /** Scan behalten, bevor er gelöscht wird. Nicht bei der Beilage, bei alten Formularen mit AHV-Nummer und bei Scans von vor #833. */
    public static function keepScan(PaperScan $scan): void
    {
        if ($scan->document === DocumentCodes::SPECIAL_NEEDS || ! $scan->keep_replaced || $scan->mayShowSocialSecurityNumber() || $scan->delete_after->isPast()) {
            return;
        }
        self::keep($scan->transition_student_id, $scan->document, self::SCAN, PaperScan::query()->findOrFail($scan->id), [
            'document_code_id' => $scan->document_code_id,
            'signed_at' => $scan->created_at,
            'delete_after' => $scan->delete_after,
        ]);
    }

    /** Dokument von Deepsign behalten, bevor es gelöscht wird; nicht bei der Beilage. */
    public static function keepSigned(SignatureRequest $request, SignedDocument $signed): void
    {
        if ($request->document_kind === SignatureRequest::KIND_SPECIAL_NEEDS || $signed->delete_after->isPast()) {
            return;
        }
        self::keep($request->transition_student_id, OnsiteSignatures::documentFor($request->student, $request->document_kind), self::DEEPSIGN, $signed, [
            'signed_at' => $signed->signed_at,
            'transferred_at' => $signed->transferred_at,
            'delete_after' => $signed->delete_after,
        ]);
    }

    /** Alle Fassungen löschen, geltende und ersetzte; mit $document nur dieses Dokument. Anzahl. */
    public static function forget(TransitionStudent $student, ?string $document = null): int
    {
        return SignedOriginal::query()->where('transition_student_id', $student->id)
            ->when($document !== null, fn ($q) => $q->where('document', $document))->delete();
    }

    /** Löschen ohne Kind im Protokoll, nur als Anzahl mit Anlass (Auflage 2437). */
    public static function logDeleted(int $count, string $cause, ?string $document = null): void
    {
        if ($count > 0) {
            SecurityLog::record('signed_originals.deleted', Organization::id(), array_filter(['document' => $document, 'count' => $count, 'cause' => $cause]));
        }
    }

    /** Eine einzelne ersetzte Fassung löschen, zum Beispiel ein Blatt mit einer falschen Person (Auflage 2438). */
    public static function discard(SignedOriginal $original, TransitionStudent $student): void
    {
        $original->delete();
        SecurityLog::record('signed_originals.deleted', Organization::id(), [
            'student_id' => $student->id,
            'round_id' => $student->transition_round_id,
            'document' => $original->document,
            'version' => $original->version,
        ]);
    }

    /**
     * Unterschriebene Blätter eines Kindes, die hier liegen und die die Person ansehen darf (Seite des Kindes).
     *
     * @return list<array{id: string, document: string, label: string, source_label: string, version: int, code: string|null, signed_on: string, superseded_on: string|null, delete_after: string, url: string|null}>
     */
    public static function forStudent(User $user, TransitionStudent $student): array
    {
        $out = [];
        $rows = SignedOriginal::query()->withoutContent()->with('documentCode:id,organization_id,code')->where('transition_student_id', $student->id)
            ->orderBy('document')->orderByDesc('version')->get();
        foreach ($rows as $row) {
            // schon dass es ein Blatt gibt, ist eine Angabe: ohne Recht still
            if (! PaperScans::mayView($user, $student, $row->document)) {
                continue;
            }
            $out[] = [
                'id' => $row->id,
                'document' => $row->document,
                'label' => DocumentCodes::LABELS[$row->document] ?? $row->document,
                'source_label' => self::SOURCES[$row->source],
                'version' => $row->version,
                'code' => $row->documentCode?->code,
                'signed_on' => $row->signed_at->toDateString(),
                'superseded_on' => $row->superseded_at?->toDateString(),
                'delete_after' => $row->delete_after->toDateString(),
                'url' => self::readable($user, $student, $row->document) ? '/verwaltung/kinder/'.$student->id.'/unterschriebene-blaetter/'.$row->id.'.pdf' : null,
            ];
        }

        return $out;
    }

    /** Personalien stehen auf jedem Blatt, auf dem Formular auch Nationalität und Erstsprache (Auflagen 1357, 2439). */
    public static function readable(User $user, TransitionStudent $student, string $document): bool
    {
        // das Original zeigt die Kontaktangaben: bei Schutz nur für die Rollen, die sie sehen (#999, Auflage 2521)
        return HouseScope::has($user, $student, 'transition_students.read_personal')
            && ! StudentView::sheetHidden($user, $student, $document)
            && ($document !== DocumentCodes::FORM || AccountRights::has($user, AccountRights::PROTECTED));
    }

    /** @param  array<string, mixed>  $values */
    private static function keep(string $studentId, string $document, string $source, PaperScan|SignedDocument $file, array $values): void
    {
        DB::transaction(function () use ($studentId, $document, $source, $file, $values): void {
            $original = new SignedOriginal($values + [
                'transition_student_id' => $studentId,
                'document' => $document,
                'source' => $source,
                'version' => self::nextVersion($studentId, $document),
                'superseded_at' => now(),
            ]);
            $original->takeOver($file);
            $original->save();
            self::logReplaced($original);
        });
    }

    private static function nextVersion(string $studentId, string $document): int
    {
        return 1 + (int) SignedOriginal::query()->where('transition_student_id', $studentId)->where('document', $document)->max('version');
    }

    /** Ohne Art der Unterschrift: Mit den Rollen im Protokoll liesse sich ableiten, wer am Gespräch fehlte (Auflage 2244). */
    private static function logReplaced(SignedOriginal $original): void
    {
        SecurityLog::record('signed_originals.replaced', $original->organization_id, [
            'student_id' => $original->transition_student_id,
            'document' => $original->document,
            'version' => $original->version,
        ]);
    }
}
