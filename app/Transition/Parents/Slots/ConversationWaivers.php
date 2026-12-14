<?php

namespace App\Transition\Parents\Slots;

use App\Models\ConversationAppointment;
use App\Models\ConversationWaiver;
use App\Models\ParentAccess;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Support\Organization;
use App\Transition\Process\ConversationAppointments;
use EduKSX\Core\Data\DataChanges;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Verzicht der Eltern auf einen Gesprächstermin (#294, Paket L8, Auflage 1132). Nur ohne Termin und solange der Termin
 * änderbar ist (Frist, Einschulung offen); zurücknehmen jederzeit bis dahin. Gespeichert wird nur der Zeitpunkt; das
 * Sicherheitsprotokoll nennt nur den Zugang. Die KLP sieht «Eltern verzichten» und kann trotzdem einen Termin setzen;
 * eine Buchung der Eltern hebt den Verzicht auf.
 */
final class ConversationWaivers
{
    public static function waivedAt(TransitionStudent $student): ?string
    {
        $at = ConversationWaiver::query()->where('transition_student_id', $student->id)->value('waived_at');

        return $at !== null ? (string) $at : null;
    }

    public static function waived(TransitionStudent $student): bool
    {
        return ConversationWaiver::query()->where('transition_student_id', $student->id)->exists();
    }

    /** @throws ValidationException */
    public function waive(TransitionStudent $student, ParentAccess $access): void
    {
        if (! ConversationAppointments::writable($student)) {
            throw ValidationException::withMessages(['waiver' => 'Die Frist ist abgelaufen. Bitte wenden Sie sich an die Klassenlehrperson.']);
        }
        DB::transaction(function () use ($student): void {
            if (ConversationAppointment::query()->where('transition_student_id', $student->id)->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['waiver' => 'Es ist bereits ein Termin geplant. Bitte sagen Sie zuerst den Termin ab oder wenden Sie sich an die Klassenlehrperson.']);
            }
            if (! ConversationWaiver::query()->where('transition_student_id', $student->id)->exists()) {
                $waiver = new ConversationWaiver;
                try {
                    $waiver->forceFill(['transition_round_id' => $student->transition_round_id, 'transition_student_id' => $student->id, 'waived_at' => now()])->save();
                } catch (UniqueConstraintViolationException) {
                    // gleichzeitig von der anderen Person erfasst: Verzicht besteht bereits
                }
            }
        });
        SecurityLog::record('conversation.waived', Organization::id(), ['parent_access_id' => $access->id]);
    }

    /** Verzicht zurücknehmen (Eltern) bzw. aufheben (Buchung); true, wenn einer bestand. */
    public static function withdraw(TransitionStudent $student, ?ParentAccess $access = null): bool
    {
        $waiver = ConversationWaiver::query()->where('transition_student_id', $student->id)->first();
        if ($waiver === null) {
            return false;
        }
        $waiver->delete();
        if ($access !== null) {
            SecurityLog::record('conversation.waiver_withdrawn', Organization::id(), ['parent_access_id' => $access->id]);
        }

        return true;
    }

    /** Verzicht eines Kindes löschen (nicht eintretend, Lösch-Job). */
    public static function forgetStudent(TransitionStudent $student): void
    {
        ConversationWaiver::query()->where('transition_student_id', $student->id)->get()->each->delete();
    }

    /** Verzichte einer Einschulung löschen (Abschluss); Anzahl. */
    public static function forgetRound(TransitionRound $round): int
    {
        return DB::transaction(function () use ($round): int {
            $deleted = ConversationWaiver::query()->where('transition_round_id', $round->id)->delete();
            if ($deleted > 0) {
                DataChanges::write('conversation_waivers', $round->id, 'deleted', ['round_closed' => $deleted], $round->organization_id);
            }

            return $deleted;
        });
    }
}
