<?php

namespace App\Transition\Form;

use App\Http\Controllers\Verwaltung\TransitionClassController;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Support\Organization;
use App\Transition\ReopenReason;
use App\Transition\RoundLock;
use EduKSX\Core\Eloquent\StaleModel;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Facades\DB;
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

    private const STALE = 'Das Formular wurde gerade geändert. Bitte die Seite neu laden.';

    /** @param  string|null  $version  angezeigter Stand ({@see version()}); weicht er ab, wird nichts bestätigt */
    public function review(TransitionStudent $student, User $user, ?string $version = null): void
    {
        $this->submittedForm($student);
        DB::transaction(function () use ($student, $user, $version): void {
            // Sperre wie outdated(): Eine gleichzeitige Änderung wartet und verlangt danach die erneute Prüfung
            TransitionForm::query()->where('transition_student_id', $student->id)->lockForUpdate()->firstOrFail();
            $fresh = TransitionStudent::query()->with(['form', 'round'])->findOrFail($student->id);
            if ($version !== null && ! hash_equals(self::version($fresh), $version)) {
                throw ValidationException::withMessages(['review' => self::STALE]);
            }
            $this->submittedForm($fresh)->forceFill(['reviewed_at' => now(), 'reviewed_by_id' => $user->id, 'review_cause' => null])->save();
        });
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
            throw ValidationException::withMessages(['review' => self::STALE]);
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
        $result = $this->reopener->reopen($student, $reason, $user, 'reason', ReviewCause::Query);
        SecurityLog::record('form.query_opened', Organization::id(), ['student_id' => $student->id]);

        return $result;
    }

    /** Stand von Formular, Kind und Erziehungsberechtigten: «geprüft» gilt nur für die angezeigten Angaben (Auflage 1904). */
    public static function version(TransitionStudent $student): string
    {
        return hash('sha256', (string) json_encode([
            $student->form?->lock_version,
            $student->lock_version,
            TransitionGuardian::query()->where('transition_student_id', $student->id)->orderBy('position')->get(['id', 'lock_version'])
                ->map(fn (TransitionGuardian $g): array => [$g->id, $g->lock_version])->all(),
        ]));
    }

    /**
     * Personalien haben sich geändert (#691, Auflage 1905): Ein geprüftes Formular ist erneut zu prüfen. Nur in der
     * Transaktion der Änderung aufrufen und nur bei geänderten Angaben, die auf dem Formular stehen. Das Protokoll nennt
     * weder Anlass noch Quelle.
     */
    public static function outdated(string $studentId): void
    {
        $form = TransitionForm::query()->where('transition_student_id', $studentId)->lockForUpdate()->first();
        if ($form === null || $form->submitted_at === null || $form->reviewed_at === null) {
            return;
        }
        $form->forceFill(['reviewed_at' => null, 'reviewed_by_id' => null, 'review_cause' => ReviewCause::Change])->save();
        SecurityLog::record('form.review_outdated', Organization::id(), ['student_id' => $studentId]);
    }

    private function submittedForm(TransitionStudent $student): TransitionForm
    {
        RoundLock::assertWritable($student->round, 'review');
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
