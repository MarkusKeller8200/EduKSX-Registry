<?php

namespace App\Signature;

use App\Http\Controllers\Verwaltung\SignatureController;
use App\Http\Controllers\Verwaltung\TransitionClassController;
use App\Models\SignatureRequest;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Support\Organization;
use App\Transition\RoundLock;
use App\Transition\SchoolModel;
use EduKSX\Core\Eloquent\StaleModel;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Papier-Rückfall der Rückseite (#16, Auflage 153): «Unterschrift der Eltern auf Papier liegt vor». Gemeinsam für die
 * Seite des Kindes (TransitionClassController::confirmPaper) und «Papier zuordnen» per Dokumentcode (#199). Zieht eine
 * laufende digitale Unterschrift der Rückseite zurück, setzt transition_forms.paper_signature_confirmed_at und schreibt
 * das Sicherheitsprotokoll signatures.paper_confirmed (nur IDs; nie der Dokumentcode, Auflage 616).
 */
final class PaperConfirmation
{
    public const DONE = 'Unterschrift der Eltern auf Papier bestätigt.';

    public const ALREADY = 'Die Unterschrift auf Papier ist bereits bestätigt.';

    public function __construct(private readonly SignatureWorkflow $workflow) {}

    /**
     * @param  string  $via  page (Seite des Kindes) oder code (Papier zuordnen)
     * @return string Meldung für die Oberfläche
     *
     * @throws ValidationException mit Meldung unter «form»
     * @throws NotFoundHttpException ohne Rückseite in der Einschulung (Auflage 332)
     */
    public function confirm(TransitionStudent $student, User $user, string $via = 'page'): string
    {
        // ohne Rückseite in der Einschulung (#124, M6, Entscheid B) nichts zu bestätigen; 404 ohne Hinweis (Auflage 332)
        if (! SchoolModel::specialNeedsPageFor($student)) {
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
        $running = SignatureRequest::query()->where('transition_student_id', $student->id)
            ->where('document_kind', SignatureRequest::KIND_SPECIAL_NEEDS)->whereIn('status', SignatureRequest::WITHDRAWABLE)->first();
        if ($running !== null) {
            try {
                $this->workflow->withdraw($running, $user, 'paper');
            } catch (SignatureException|InvalidArgumentException) {
                throw ValidationException::withMessages(['form' => 'Die laufende digitale Unterschrift liess sich nicht zurückziehen. Bitte später erneut versuchen.']);
            } catch (StaleModel) {
                throw ValidationException::withMessages(['form' => SignatureController::STALE]);
            }
        }
        $form->forceFill(['paper_signature_confirmed_at' => now()])->save();
        SecurityLog::record('signatures.paper_confirmed', Organization::id(), [
            'student_id' => $student->id,
            'round_id' => $student->transition_round_id,
            'kind' => SignatureRequest::KIND_SPECIAL_NEEDS,
        ] + ($via === 'code' ? ['via' => 'code'] : []));

        return self::DONE;
    }
}
