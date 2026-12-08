<?php

namespace App\Transition\Form;

use App\Http\Controllers\Verwaltung\TransitionClassController;
use App\Models\TransitionForm;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Support\Organization;
use App\Transition\ReopenReason;
use App\Transition\RoundLock;
use EduKSX\Core\Eloquent\StaleModel;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Validation\ValidationException;

/**
 * Prüfstand der Sek-Verwaltung je Formular (#113, Plan P1 E3, E4): «geprüft» setzen und zurücknehmen nur bei
 * abgeschlossenem Formular; «Rückfrage» = Wiederöffnen mit Grund aus fester Auswahl über {@see FormReopener} mit allen
 * Sperren (Auflage 241). Keine Mail an die Klassenlehrperson (Auflage 240); Sicherheitsprotokoll nur mit IDs, ohne
 * Grund (Auflage 243).
 */
final class FormReviewService
{
    public function __construct(private readonly FormReopener $reopener) {}

    public function review(TransitionStudent $student, User $user): void
    {
        $form = $this->submittedForm($student);
        try {
            $form->forceFill(['reviewed_at' => now(), 'reviewed_by_id' => $user->id])->save();
        } catch (StaleModel) {
            throw ValidationException::withMessages(['review' => 'Das Formular wurde gerade geändert. Bitte die Seite neu laden.']);
        }
        SecurityLog::record('form.reviewed', Organization::id(), ['student_id' => $student->id]);
    }

    public function withdraw(TransitionStudent $student): void
    {
        $form = $this->submittedForm($student);
        if ($form->reviewed_at === null) {
            return;
        }
        try {
            $form->forceFill(['reviewed_at' => null, 'reviewed_by_id' => null])->save();
        } catch (StaleModel) {
            throw ValidationException::withMessages(['review' => 'Das Formular wurde gerade geändert. Bitte die Seite neu laden.']);
        }
        SecurityLog::record('form.review_withdrawn', Organization::id(), ['student_id' => $student->id]);
    }

    /**
     * Rückfrage: öffnet das Formular für die Klassenlehrperson (wie «Wieder öffnen», Protokoll form.reopened) und hält
     * zusätzlich form.query_opened fest (ohne Grund).
     *
     * @return array{superseded: int, transferred: int}
     */
    public function query(TransitionStudent $student, ReopenReason $reason, User $user): array
    {
        $result = $this->reopener->reopen($student, $reason, $user, 'reason');
        SecurityLog::record('form.query_opened', Organization::id(), ['student_id' => $student->id]);

        return $result;
    }

    private function submittedForm(TransitionStudent $student): TransitionForm
    {
        RoundLock::assertWritable($student->transitionClass->round, 'review');
        if ($student->not_entering_at !== null) {
            throw ValidationException::withMessages(['review' => TransitionClassController::NOT_ENTERING]);
        }
        $form = $student->form;
        if ($form === null || $form->submitted_at === null) {
            throw ValidationException::withMessages(['review' => 'Geprüft werden nur abgeschlossene Formulare.']);
        }

        return $form;
    }
}
