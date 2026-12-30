<?php

namespace App\Transition\Form;

use App\Access\AccountRights;
use App\Http\Controllers\Verwaltung\TransitionClassController;
use App\Models\TransitionForm;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Retention\RestrictionHold;
use App\Signature\SignatureException;
use App\Signature\SignatureWorkflow;
use App\Signature\SignedOriginals;
use App\Transition\Process\BoardDecisionService;
use App\Transition\ReopenReason;
use App\Transition\RoundLock;
use EduKSX\Core\Eloquent\StaleModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Formular wieder öffnen mit allen Sperren (D4, #19, #86): gemeinsam für «Wieder öffnen» und die Rückfrage des
 * Prüfstands (#113, Datenschutz-Auflage 241). Sperren: Einschulung abgeschlossen, «nicht eintretend» (#67), nicht
 * abgeschlossen, Schulpflege befasst (Stufe 3, #66; ohne read_sensitive mit neutraler Meldung, Auflagen 14, 26, 196).
 * Laufende digitale Unterschriften werden in derselben Transaktion ersetzt (SignatureWorkflow::supersede); ebenso
 * wird eine Prüfung der Sek-Verwaltung geleert (reviewed_at, reviewed_by_id; Prüfstand #113).
 * Fehler als ValidationException auf dem genannten Feld.
 */
final class FormReopener
{
    public const BOARD_NEUTRAL = 'Dieses Formular lässt sich nicht mehr wieder öffnen. Bitte wenden Sie sich an die Schulleitung.';

    /** Nennt den Grund der Sperre nicht, wie beim Löschen einer einzelnen Fassung */
    public const SHEETS_HELD = 'Die unterschriebenen Blätter lassen sich zurzeit nicht löschen, weil die Angaben zu diesem Kind vorerst erhalten bleiben müssen. Auch ohne diese Angabe fallen beim Wiederöffnen einzelne Blätter weg. Bitte klären Sie das Vorgehen zuerst mit der Administration.';

    public function __construct(
        private readonly TransitionFormService $forms,
        private readonly SignatureWorkflow $signatures,
    ) {}

    /**
     * @return array{superseded: int, transferred: int}
     *
     * @throws ValidationException
     */
    public function reopen(TransitionStudent $student, ReopenReason $reason, User $user, string $field = 'reason', ReviewCause $cause = ReviewCause::Change, bool $keepSheets = true): array
    {
        RoundLock::assertWritable($student->round, $field);
        // «nicht eintretend» (#67, U31): kein Formular mehr zu bearbeiten
        if ($student->not_entering_at !== null) {
            throw ValidationException::withMessages([$field => TransitionClassController::NOT_ENTERING]);
        }
        // Voraussetzung von reopen vor dem Ersetzen der Unterschriften prüfen
        if ($student->form?->submitted_at === null) {
            throw ValidationException::withMessages([$field => 'Das Formular ist nicht abgeschlossen.']);
        }
        // Stufe 3 erfasst (#66, Plan P8): nicht wieder öffnen. Ohne read_sensitive ohne Hinweis auf die Schulpflege, weil
        // er die Uneinigkeit der Eltern verriete (Auflagen 14, 26, 196)
        if (BoardDecisionService::exists($student)) {
            throw ValidationException::withMessages([$field => AccountRights::granted($user, 'placement_decisions.read_sensitive')
                ? TransitionFormService::REOPEN_BOARD
                : self::BOARD_NEUTRAL]);
        }
        try {
            // lokale Änderungen gemeinsam: scheitert das Wiederöffnen, bleiben auch die Unterschriften unverändert
            // (ein bereits bei Deepsign zurückgezogener Auftrag wird beim nächsten Abgleich als beendet erkannt)
            $superseded = DB::transaction(function () use ($student, $user, $reason, $cause, $keepSheets): array {
                // zuerst das Kind sperren, wie überall (#833): keine Unterschrift, kein Scan und kein zweites Wiederöffnen dazwischen
                TransitionStudent::query()->whereKey($student->id)->lockForUpdate()->first();
                if (! TransitionForm::query()->where('transition_student_id', $student->id)->whereNotNull('submitted_at')->exists()) {
                    throw new StaleModel($student);
                }
                // «falsche Person» löscht unterschriebene Blätter: nicht, solange sie erhalten bleiben müssen (#992, Auflage 2437)
                if (! $keepSheets && RestrictionHold::pending(RestrictionHold::STUDENTS, $student->id, now())) {
                    throw ValidationException::withMessages(['discard_sheets' => self::SHEETS_HELD]);
                }
                if ($keepSheets) {
                    SignedOriginals::settle($student->id);
                }
                $superseded = $this->signatures->supersede($student, $user, $keepSheets);
                $this->forms->reopen($student, $reason, $cause, $keepSheets);

                return $superseded;
            });
        } catch (SignatureException) {
            throw ValidationException::withMessages([$field => 'Die laufende digitale Unterschrift liess sich nicht zurückziehen. Das Formular bleibt abgeschlossen. Bitte später erneut versuchen.']);
        } catch (StaleModel) {
            throw ValidationException::withMessages([$field => 'Formular oder Unterschrift wurden gerade geändert. Das Formular bleibt abgeschlossen. Bitte die Seite neu laden und erneut versuchen.']);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }

        return $superseded;
    }
}
