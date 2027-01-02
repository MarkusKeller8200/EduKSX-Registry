<?php

namespace App\Signature;

use App\Access\HouseScope;
use App\Http\Controllers\Verwaltung\SignatureController;
use App\Http\Controllers\Verwaltung\TransitionClassController;
use App\Models\DocumentCode;
use App\Models\PlacementDecision;
use App\Models\SignatureRequest;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Support\Organization;
use App\Transition\Form\DocumentCodes;
use App\Transition\Form\FormsV8;
use App\Transition\Handover\HandoverConsent;
use App\Transition\Process\TalkWaiver;
use App\Transition\RoundLock;
use App\Transition\SchoolModel;
use EduKSX\Core\Eloquent\StaleModel;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Papier-Rückfall (#16, Auflage 153): «Unterschrift der Eltern auf Papier liegt vor».
 *
 * - Rückseite: Seite des Kindes (TransitionClassController::confirmPaper) und «Papier zuordnen» per Dokumentcode (#199);
 *   setzt transition_forms.paper_signature_confirmed_at.
 * - Formular, ZE1, ZE2 (Entscheid Markus 11.12.2026, Karte zu Z5): nur über «Papier zuordnen»; setzt
 *   transition_forms.form_paper_confirmed_at bzw. placement_decisions.signed_form_received_on der Stufe 1 oder 2.
 * - Personaldaten (#1081): nur über «Papier zuordnen» und «Scan einlesen»; setzt transition_students.personal_data_confirmed_at.
 *
 * Zieht eine laufende digitale Unterschrift desselben Dokuments zurück (Formular bzw. ZE1 = Auftrag «Formular», ZE2 =
 * eigener Auftrag, siehe SignatureWorkflow::kinds) und schreibt das Sicherheitsprotokoll signatures.paper_confirmed (nur
 * IDs und Dokumentart; nie der Dokumentcode, Auflage 616). Beim Wiederöffnen des Formulars wird alles geleert, «Personaldaten» nur bei einer falschen Person.
 */
final class PaperConfirmation
{
    public const FAILED = 'Die Bestätigung liess sich nicht speichern. Bitte später erneut versuchen.';

    public const DONE = 'Unterschrift der Eltern auf Papier bestätigt.';

    public const ALREADY = 'Die Unterschrift auf Papier ist bereits bestätigt.';

    public function __construct(private readonly SignatureWorkflow $workflow) {}

    /**
     * @param  string  $via  page (Seite des Kindes), code (Papier zuordnen) oder scan (Scan einlesen, #231)
     * @param  DocumentCode|null  $sheet  das zugeordnete Blatt; seine Fassung des Formulars wird festgehalten (#933)
     * @return string Meldung für die Oberfläche
     *
     * @throws ValidationException mit Meldung unter «form»
     * @throws NotFoundHttpException ohne Rückseite in der Einschulung (Auflage 332)
     */
    public function confirm(TransitionStudent $student, User $user, string $via = 'page', ?DocumentCode $sheet = null): string
    {
        // ohne Rückseite in der Einschulung (#124, M6, Entscheid B) nichts zu bestätigen; 404 ohne Hinweis (Auflage 332)
        // ebenso, wenn das Zusatzformular für dieses Kind nicht erforderlich ist (Z7, #202)
        if (! HandoverConsent::specialNeeds($student)) {
            throw new NotFoundHttpException;
        }
        RoundLock::assertWritable($student->round, 'form');
        if ($student->not_entering_at !== null) {
            throw ValidationException::withMessages(['form' => TransitionClassController::NOT_ENTERING]);
        }
        $form = $student->form;
        if ($form === null || $form->submitted_at === null || $form->special_needs_completed_at === null) {
            throw ValidationException::withMessages(['form' => 'Das Formular ist noch nicht abgeschlossen.']);
        }
        if ($form->paper_signature_confirmed_at !== null) {
            return self::ALREADY;
        }
        $this->withdrawRunning($student, $user, SignatureRequest::KIND_SPECIAL_NEEDS);
        self::pin($student, DocumentCodes::SPECIAL_NEEDS, $sheet);
        $form->forceFill(['paper_signature_confirmed_at' => now()])->save();
        $this->log($student, SignatureRequest::KIND_SPECIAL_NEEDS, $via);

        return self::DONE;
    }

    /**
     * «Papier liegt vor» für Formular, ZE1 oder ZE2 über «Papier zuordnen» (Dokumentcode).
     *
     * @param  string  $document  DocumentCodes::FORM, FIRST_DECISION, SECOND_DECISION oder PERSONAL_DATA
     * @param  string  $via  code (Papier zuordnen) oder scan (Scan einlesen, #231)
     * @param  DocumentCode|null  $sheet  das zugeordnete Blatt; seine Fassung des Formulars wird festgehalten (#933)
     * @return string Meldung für die Oberfläche
     *
     * @throws ValidationException mit Meldung unter «form»
     */
    public function confirmDocument(TransitionStudent $student, User $user, string $document, string $via = 'code', ?DocumentCode $sheet = null): string
    {
        RoundLock::assertWritable($student->round, 'form');
        if ($student->not_entering_at !== null) {
            throw ValidationException::withMessages(['form' => TransitionClassController::NOT_ENTERING]);
        }
        if ($document === DocumentCodes::PERSONAL_DATA) {
            return $this->confirmPersonalData($student, $via, $sheet);
        }
        $form = $student->form;
        if ($form === null || $form->submitted_at === null) {
            throw ValidationException::withMessages(['form' => 'Das Formular ist noch nicht abgeschlossen.']);
        }
        if (self::confirmedOn($student, $document) !== null) {
            return self::ALREADY;
        }
        if (TalkWaiver::digitalOnly($student, $document)) {
            throw ValidationException::withMessages(['form' => TalkWaiver::DIGITAL_ONLY]);
        }
        $decision = null;
        if ($document !== DocumentCodes::FORM) {
            $decision = self::decision($student, $document);
            if ($decision === null || $decision->submitted_at === null) {
                throw ValidationException::withMessages(['form' => 'Dieser Zuteilungsentscheid ist noch nicht abgeschlossen.']);
            }
        }
        $kind = self::kindFor($student, $document);
        if ($kind !== null) {
            $this->withdrawRunning($student, $user, $kind);
        }
        self::pin($student, $document, $sheet);
        if ($decision === null) {
            $form->forceFill(['form_paper_confirmed_at' => now()])->save();
        } else {
            $decision->forceFill(['signed_form_received_on' => now()->toDateString()])->save();
        }
        $this->log($student, $document, $via);

        return self::DONE;
    }

    /** «Personaldaten» (#1081, U192): nur das Datum am Kind, kein digitaler Auftrag und keine Fassung, weil nichts gespeichert wird. */
    private function confirmPersonalData(TransitionStudent $student, string $via, ?DocumentCode $sheet): string
    {
        if ($sheet !== null ? self::confirmed($sheet) : $student->personal_data_confirmed_at !== null) {
            return self::ALREADY;
        }
        try {
            $student->forceFill(['personal_data_confirmed_at' => now()])->save();
        } catch (StaleModel) {
            throw ValidationException::withMessages(['form' => self::FAILED]);
        }
        $this->log($student, DocumentCodes::PERSONAL_DATA, $via);

        return self::DONE;
    }

    /** Fassung des Formulars auf dem unterschriebenen Papier festhalten (#933, Auflage 2340). */
    private static function pin(TransitionStudent $student, string $document, ?DocumentCode $sheet): void
    {
        if (SchoolModel::v8For($student)) {
            (new FormsV8)->pinPaper($student, $document, $sheet);
        }
    }

    /**
     * Ist dieses Blatt schon bestätigt? Ein Blatt «Personaldaten», das erst nach der Bestätigung entstand (korrigierte Angaben), lässt sich
     * erneut bestätigen; das Datum wird dabei erneuert (Auflage 2766).
     */
    public static function confirmed(DocumentCode $sheet): bool
    {
        if ($sheet->document !== DocumentCodes::PERSONAL_DATA) {
            return self::confirmedOn($sheet->student, $sheet->document) !== null;
        }
        $on = $sheet->student->personal_data_confirmed_at;

        return $on !== null && ($sheet->created_at === null || $sheet->created_at->lessThanOrEqualTo($on));
    }

    /** Zeitpunkt bzw. Datum der Bestätigung «Papier liegt vor» je Dokument, sonst null. */
    public static function confirmedOn(TransitionStudent $student, string $document): ?string
    {
        return match ($document) {
            DocumentCodes::PERSONAL_DATA => $student->personal_data_confirmed_at?->toDateString(),
            DocumentCodes::SPECIAL_NEEDS => $student->form?->paper_signature_confirmed_at?->toDateString(),
            DocumentCodes::FORM => $student->form?->form_paper_confirmed_at?->toDateString(),
            DocumentCodes::FIRST_DECISION, DocumentCodes::SECOND_DECISION => self::decision($student, $document)?->signed_form_received_on?->toDateString(),
            default => null,
        };
    }

    /**
     * Digitaler Auftrag, den das Papier ersetzt: Formular der Sekundarschule bzw. sonst ZE1 = «Formular»; ZE2 nur als
     * eigenes Dokument (SignatureWorkflow::kinds). Sonst null (Papier ohne Deepsign-Gegenstück).
     */
    public static function kindFor(TransitionStudent $student, string $document): ?string
    {
        $schoolForm = SchoolModel::schoolFormFor($student);

        return match ($document) {
            DocumentCodes::FORM => $schoolForm ? SignatureRequest::KIND_FORM : null,
            DocumentCodes::FIRST_DECISION => $schoolForm ? null : SignatureRequest::KIND_FORM,
            DocumentCodes::SECOND_DECISION => SignatureWorkflow::separateSecondDecision($student) ? SignatureRequest::KIND_SECOND_DECISION : null,
            DocumentCodes::SPECIAL_NEEDS => SignatureRequest::KIND_SPECIAL_NEEDS,
            default => null,
        };
    }

    /** Liegt für den digitalen Auftrag dieser Art das entsprechende Papier vor? */
    public static function confirmedForKind(TransitionStudent $student, string $kind): bool
    {
        $document = match ($kind) {
            SignatureRequest::KIND_SPECIAL_NEEDS => DocumentCodes::SPECIAL_NEEDS,
            SignatureRequest::KIND_SECOND_DECISION => DocumentCodes::SECOND_DECISION,
            default => SchoolModel::schoolFormFor($student) ? DocumentCodes::FORM : DocumentCodes::FIRST_DECISION,
        };

        return self::confirmedOn($student, $document) !== null;
    }

    private static function decision(TransitionStudent $student, string $document): ?PlacementDecision
    {
        $stage = $document === DocumentCodes::SECOND_DECISION ? 2 : 1;
        if ($student->relationLoaded('placementDecisions')) {
            return $student->placementDecisions->firstWhere('stage', $stage);
        }

        return PlacementDecision::query()->where('transition_student_id', $student->id)->where('stage', $stage)->first();
    }

    private function withdrawRunning(TransitionStudent $student, User $user, string $kind): void
    {
        $running = SignatureRequest::query()->where('transition_student_id', $student->id)
            ->where('document_kind', $kind)->whereIn('status', SignatureRequest::WITHDRAWABLE)->first();
        if ($running === null) {
            return;
        }
        try {
            $this->workflow->withdraw($running, $user, 'paper');
        } catch (SignatureException|InvalidArgumentException|StaleModel $e) {
            // ohne Recht für die Rückseite verrät die Meldung nicht, dass eine Unterschrift läuft (Auflagen 632, 1948)
            if ($kind === SignatureRequest::KIND_SPECIAL_NEEDS && ! HouseScope::has($user, $student, 'transition_students.read_special_needs')) {
                throw ValidationException::withMessages(['form' => self::FAILED]);
            }
            if ($e instanceof StaleModel) {
                throw ValidationException::withMessages(['form' => SignatureController::STALE]);
            }
            if ($e instanceof SignedMeanwhile) {
                throw ValidationException::withMessages(['form' => $e->getMessage()]);
            }
            throw ValidationException::withMessages(['form' => 'Die laufende digitale Unterschrift liess sich nicht zurückziehen. Bitte später erneut versuchen.']);
        }
    }

    /** Sicherheitsprotokoll nur mit IDs und Art; «kind» bleibt für die Rückseite wie bisher (#16). */
    private function log(TransitionStudent $student, string $kind, string $via): void
    {
        SecurityLog::record('signatures.paper_confirmed', Organization::id(), [
            'student_id' => $student->id,
            'round_id' => $student->transition_round_id,
            'kind' => $kind,
        ] + ($via !== 'page' ? ['via' => $via] : []));
    }
}
