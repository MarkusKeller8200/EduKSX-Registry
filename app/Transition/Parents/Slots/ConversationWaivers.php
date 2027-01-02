<?php

namespace App\Transition\Parents\Slots;

use App\Models\ConversationAppointment;
use App\Models\ConversationWaiver;
use App\Models\ParentAccess;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Support\Organization;
use App\Transition\Parents\Pending\PendingSubmissions;
use App\Transition\Process\ConversationAppointments;
use App\Transition\RoundLock;
use EduKSX\Core\Data\DataChanges;
use EduKSX\Core\Security\SecurityLog;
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

    /** Beim Einreichen. @throws ValidationException */
    public static function assertPossible(TransitionStudent $student): void
    {
        if (! ConversationAppointments::writable($student)) {
            throw ValidationException::withMessages(['waiver' => 'Die Frist ist abgelaufen. Bitte wenden Sie sich an die Klassenlehrperson.']);
        }
        if (ConversationAppointment::query()->where('transition_student_id', $student->id)->exists()) {
            throw ValidationException::withMessages(['waiver' => 'Es ist bereits ein Termin geplant. Bitte sagen Sie zuerst den Termin ab oder wenden Sie sich an die Klassenlehrperson.']);
        }
    }

    /**
     * `$confirmed`: ohne Brief eingereicht und jetzt bestätigt (#1046). Die Frist zählte beim Eingang,
     * einen Termin prüft {@see PendingSubmissions}.
     *
     * @throws ValidationException
     */
    public function waive(TransitionStudent $student, ParentAccess $access, bool $confirmed = false): void
    {
        DB::transaction(function () use ($student, $confirmed): void {
            RoundLock::assertAccessible($student->transition_round_id, 'waiver');
            if (! $confirmed) {
                self::assertPossible($student);
            }
            if (! ConversationWaiver::query()->where('transition_student_id', $student->id)->exists()) {
                // über das Modell (Historie); gleichzeitiges Erfassen verhindert der Unique-Index
                $waiver = new ConversationWaiver;
                $waiver->forceFill(['transition_round_id' => $student->transition_round_id, 'transition_student_id' => $student->id, 'waived_at' => now()])->save();
            }
        });
        SecurityLog::record('conversation.waived', Organization::id(), ['parent_access_id' => $access->id, 'by' => $confirmed ? 'confirmation' : 'parent', 'login' => $access->login_mode]);
    }

    /** Eine Buchung im Elternzugang hebt den Verzicht des Kindes auf; das Protokoll nennt den Auslöser und die Art der Anmeldung. True, wenn einer bestand. */
    public static function liftByBooking(TransitionStudent $student, ParentAccess $access): bool
    {
        $lifted = self::withdraw($student);
        if ($lifted) {
            SecurityLog::record('conversation.waiver_withdrawn', Organization::id(), ['parent_access_id' => $access->id, 'by' => 'booking', 'login' => $access->login_mode]);
        }

        return $lifted;
    }

    /** Verzicht zurücknehmen (Eltern) bzw. aufheben (Buchung); true, wenn einer bestand. */
    public static function withdraw(TransitionStudent $student, ?ParentAccess $access = null, string $by = 'parent'): bool
    {
        $waiver = ConversationWaiver::query()->where('transition_student_id', $student->id)->first();
        if ($waiver === null) {
            return false;
        }
        $waiver->delete();
        if ($access !== null) {
            SecurityLog::record('conversation.waiver_withdrawn', Organization::id(), ['parent_access_id' => $access->id, 'by' => $by, 'login' => $access->login_mode]);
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
