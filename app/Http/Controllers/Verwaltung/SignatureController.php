<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\AccountRights;
use App\Access\HouseScope;
use App\Http\Controllers\Controller;
use App\Models\SignatureRequest;
use App\Models\SignedDocument;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Signature\SignatureException;
use App\Signature\SignatureWorkflow;
use App\Signature\SignedMeanwhile;
use App\Transition\Form\DocumentCodes;
use App\Transition\Form\DocumentPath;
use App\Transition\Form\FormPdf;
use App\Transition\Handover\HandoverConsent;
use App\Transition\Process\TalkWaiver;
use App\Transition\ReadLog;
use App\Transition\RoundLock;
use App\Transition\SchoolModel;
use App\Transition\StudentView;
use EduKSX\Core\Eloquent\StaleModel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Verwaltung Sek, digitale Unterschrift (#16, Entscheid E2): zurückziehen und erneut senden (signature_requests.write,
 * für die Rückseite auch signature_requests.write_special_needs mit dem Recht für die Rückseite, Z7, #202),
 * signierte PDFs herunterladen – Formular bzw. Zuteilungsentscheide mit placement_decisions.read_sensitive, Rückseite mit
 * transition_students.read_special_needs (admin nie, U15, Auflage 152) – mit Leseprotokoll, no-store und neutralem
 * Dateinamen.
 */
class SignatureController extends Controller
{
    /** Pfadteil → Dokumentart */
    public const KINDS = [
        'formular' => SignatureRequest::KIND_FORM,
        DocumentPath::SECOND => SignatureRequest::KIND_SECOND_DECISION,
        'rueckseite' => SignatureRequest::KIND_SPECIAL_NEEDS,
    ];

    /** Auftrag gleichzeitig geändert (Versand, Abgleich oder andere Person): nichts überschrieben. */
    public const STALE = 'Der Stand der Unterschrift hat sich gerade geändert. Bitte die Seite neu laden und erneut versuchen.';

    public function withdraw(Request $request, TransitionStudent $student, string $kind, SignatureWorkflow $workflow): RedirectResponse
    {
        $documentKind = self::kind($kind, $request, $student);
        $signatureRequest = SignatureRequest::query()->where('transition_student_id', $student->id)
            ->where('document_kind', $documentKind)->whereIn('status', SignatureRequest::WITHDRAWABLE)->first();
        if ($signatureRequest === null) {
            throw ValidationException::withMessages(['signature' => 'Für dieses Dokument läuft keine Unterschrift.']);
        }
        try {
            $workflow->withdraw($signatureRequest, $this->user($request));
        } catch (SignedMeanwhile $e) {
            throw ValidationException::withMessages(['signature' => $e->getMessage()]);
        } catch (SignatureException|InvalidArgumentException) {
            throw ValidationException::withMessages(['signature' => 'Zurückziehen ist im Moment nicht möglich. Bitte später erneut versuchen.']);
        } catch (StaleModel) {
            throw ValidationException::withMessages(['signature' => self::STALE]);
        }

        return back()->with('status', SignatureWorkflow::kindLabel($documentKind, SchoolModel::schoolFormFor($student)).': Unterschrift zurückgezogen.');
    }

    public function resend(Request $request, TransitionStudent $student, string $kind, SignatureWorkflow $workflow): RedirectResponse
    {
        $documentKind = self::kind($kind, $request, $student);
        // abgeschlossene Einschulung: nur noch lesen (H2, #21); Zurückziehen bleibt möglich
        RoundLock::assertWritable($student->round, 'signature');
        if ($student->form?->submitted_at === null) {
            throw ValidationException::withMessages(['signature' => 'Das Formular ist noch nicht abgeschlossen.']);
        }
        try {
            $result = $workflow->resend($student, $documentKind, $this->user($request));
        } catch (SignatureException) {
            throw ValidationException::withMessages(['signature' => 'Der laufende Auftrag liess sich nicht zurückziehen. Bitte später erneut versuchen.']);
        } catch (StaleModel) {
            throw ValidationException::withMessages(['signature' => self::STALE]);
        }
        if ($result['created'] === []) {
            $problems = $result['problems'][$documentKind] ?? [];
            if (! HouseScope::has($this->user($request), $student, 'placement_decisions.read_sensitive')) {
                $problems = str_replace([SignatureWorkflow::GUARDIAN_UNREACHABLE, TalkWaiver::REOPEN], SignatureWorkflow::GUARDIAN_UNREACHABLE_NEUTRAL, $problems);
            }
            throw ValidationException::withMessages(['signature' => SignatureWorkflow::kindLabel($documentKind, SchoolModel::schoolFormFor($student)).': '.implode(' ', $problems)]);
        }

        return back()->with('status', SignatureWorkflow::kindLabel($documentKind, SchoolModel::schoolFormFor($student)).': erneut zur Unterschrift gesendet.');
    }

    public function form(Request $request, TransitionStudent $student): Response
    {
        $document = $this->storedDocument($student, SignatureRequest::KIND_FORM);
        // zeigt die Kontaktangaben (#999, Auflage 2521)
        StudentView::denyHiddenSheet($this->user($request), $student, DocumentCodes::FORM);
        AccountRights::authorizeSignedForm($this->user($request), $student->id);
        ReadLog::placementDecisions('pdf', [$student->id], $student->transition_round_id);

        return FormPdf::download($document->pdf(), FormPdf::fileName('uebertritt-formular-signiert', $student));
    }

    /** Zuteilungsentscheid 2 als eigenes Dokument (ohne Formular der Sekundarschule, bei Nichteinigung, #124). */
    public function secondDecision(Request $request, TransitionStudent $student): Response
    {
        $document = $this->storedDocument($student, SignatureRequest::KIND_SECOND_DECISION);
        StudentView::denyHiddenSheet($this->user($request), $student, DocumentCodes::SECOND_DECISION);
        ReadLog::placementDecisions('pdf', [$student->id], $student->transition_round_id);

        return FormPdf::download($document->pdf(), FormPdf::fileName('uebertritt-zuteilungsentscheid-2-signiert', $student));
    }

    public function specialNeeds(TransitionStudent $student): Response
    {
        abort_unless(HandoverConsent::allows($student), 404);
        $document = $this->storedDocument($student, SignatureRequest::KIND_SPECIAL_NEEDS);
        ReadLog::specialNeeds('pdf', [$student->id], $student->transition_round_id);

        return FormPdf::download($document->pdf(), FormPdf::fileName('uebertritt-rueckseite-signiert', $student));
    }

    private function storedDocument(TransitionStudent $student, string $kind): SignedDocument
    {
        $signatureRequest = SignatureRequest::query()->where('transition_student_id', $student->id)
            ->where('document_kind', $kind)->where('status', 'stored')->first();
        $document = $signatureRequest !== null ? SignedDocument::query()->where('signature_request_id', $signatureRequest->id)->first() : null;
        if ($document === null) {
            abort(404);
        }

        return $document;
    }

    /**
     * Dokumentart aus dem Pfad und Recht dafür. Rückseite nur mit transition_students.read_special_needs (Z7, #202,
     * Auflage 632): schon ob es sie für ein Kind gibt, ist K4; sonst 404 ohne Hinweis. Steuern (zurückziehen, erneut
     * senden) dann mit signature_requests.write_special_needs oder signature_requests.write (Auflage 650); alle anderen
     * Dokumente unverändert mit signature_requests.write.
     */
    private static function kind(string $kind, Request $request, TransitionStudent $student): string
    {
        $documentKind = self::KINDS[$kind] ?? abort(404);
        $user = $request->user();
        if ($documentKind === SignatureRequest::KIND_SPECIAL_NEEDS && ! ($user instanceof User && HouseScope::granted($user, $student, 'transition_students.read_special_needs') && HandoverConsent::allows($student))) {
            abort(404);
        }
        abort_unless($user instanceof User && self::mayControl($user, $documentKind), 403);

        return $documentKind;
    }

    /**
     * Darf die Person die Unterschrift dieses Dokuments steuern (zurückziehen, erneut senden, Papier bestätigen)?
     * Rückseite: transition_students.read_special_needs und (signature_requests.write_special_needs oder
     * signature_requests.write); sonst signature_requests.write (Z7, #202, Auflage 650).
     */
    public static function mayControl(User $user, string $documentKind): bool
    {
        if ($documentKind === SignatureRequest::KIND_SPECIAL_NEEDS) {
            return $user->can('transition_students.read_special_needs')
                && ($user->can('signature_requests.write_special_needs') || $user->can('signature_requests.write'));
        }

        return $user->can('signature_requests.write');
    }

    /** Wie mayControl, nur für die Anzeige der Schaltflächen: ohne Eintrag im Protokoll (Plan 322 M6). */
    public static function showsControl(User $user, string $documentKind): bool
    {
        if ($documentKind === SignatureRequest::KIND_SPECIAL_NEEDS) {
            return AccountRights::has($user, 'transition_students.read_special_needs')
                && (AccountRights::has($user, 'signature_requests.write_special_needs') || AccountRights::has($user, 'signature_requests.write'));
        }

        return AccountRights::has($user, 'signature_requests.write');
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
