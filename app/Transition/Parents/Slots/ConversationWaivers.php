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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Verzicht der Eltern auf einen Gesprächstermin (#294, Paket L8, Auflage 1132). Nur ohne Termin und solange der Termin
 * änderbar ist (Frist, Einschulung offen); zurücknehmen jederzeit bis dahin. Gespeichert werden Zeitpunkt und Person; das
 * Sicherheitsprotokoll nennt nur den Zugang. Die KLP sieht «Eltern verzichten» und kann trotzdem einen Termin setzen;
 * eine Buchung der Eltern hebt den Verzicht auf.
 *
 * Bei geschützten Kontaktangaben (#1074, {@see AppointmentSight}) gilt der Verzicht je Person: Jede sieht und ändert nur ihren eigenen, und
 * von einem Termin oder Verzicht der anderen erfährt sie nichts. Überholt ihn eine Buchung, klärt ihn die Klassenlehrperson.
 */
final class ConversationWaivers
{
    /** Gilt für diese Person ein Verzicht? Ohne Schutz jeder des Kindes, sonst nur ihr eigener. */
    public static function shownTo(ParentAccess $access, TransitionStudent $student): bool
    {
        return self::ofPerson($access, $student)->exists();
    }

    /**
     * Beim Einreichen. Von einem Termin, den die Person nicht sieht, erfährt sie auch hier nichts: Ihr Verzicht wird angenommen.
     *
     * @throws ValidationException
     */
    public static function assertPossible(TransitionStudent $student, ParentAccess $access): void
    {
        if (! ConversationAppointments::writable($student)) {
            throw ValidationException::withMessages(['waiver' => 'Die Frist ist abgelaufen. Bitte wenden Sie sich an die Klassenlehrperson.']);
        }
        $appointment = ConversationAppointment::query()->where('transition_student_id', $student->id)->first();
        if ($appointment !== null && AppointmentSight::sees($appointment, $access->guardian, $student)) {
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
        DB::transaction(function () use ($student, $access, $confirmed): void {
            RoundLock::assertAccessible($student->transition_round_id, 'waiver');
            AppointmentSight::lockStudent($student->id);
            if (! $confirmed) {
                self::assertPossible($student, $access);
            }
            if (! self::ofPerson($access, $student)->exists()) {
                // über das Modell (Historie); gleichzeitiges Erfassen verhindert der Unique-Index
                $waiver = new ConversationWaiver;
                $waiver->forceFill(['transition_round_id' => $student->transition_round_id, 'transition_student_id' => $student->id,
                    'transition_guardian_id' => $access->transition_guardian_id, 'restricted' => AppointmentSight::perPerson($student), 'waived_at' => now()])->save();
            }
        });
        SecurityLog::record('conversation.waived', Organization::id(), ['parent_access_id' => $access->id, 'by' => $confirmed ? 'confirmation' : 'parent', 'login' => $access->login_mode]);
    }

    /**
     * Eine Buchung im Elternzugang hebt den Verzicht des Kindes auf, auch einen unbestätigten (#1046); das Protokoll nennt den Auslöser und die
     * Art der Anmeldung. Bei geschützten Kontaktangaben bleibt jener der anderen Person für sie stehen (RO21 d). True, wenn einer bestand.
     */
    public static function liftByBooking(TransitionStudent $student, ParentAccess $access): bool
    {
        if (! AppointmentSight::perPerson($student)) {
            // unbestätigte zuerst: Ein eben bestätigter Verzicht bliebe sonst neben dem Termin bestehen
            PendingSubmissions::forgetWaivers($student);
            $lifted = self::delete(ConversationWaiver::query()->where('transition_student_id', $student->id));
        } else {
            PendingSubmissions::forgetWaivers($student, $access);
            $lifted = self::delete(self::ofPerson($access, $student));
            foreach (ConversationWaiver::query()->where('transition_student_id', $student->id)->whereNull('lifted_at')->get() as $other) {
                $other->forceFill(['lifted_at' => now()])->save();
                $lifted = true;
            }
        }
        if ($lifted) {
            SecurityLog::record('conversation.waiver_withdrawn', Organization::id(), ['parent_access_id' => $access->id, 'by' => 'booking', 'login' => $access->login_mode]);
        }

        return $lifted;
    }

    /** Verzicht zurücknehmen (Eltern); true, wenn einer bestand. */
    public static function withdraw(TransitionStudent $student, ParentAccess $access, string $by = 'parent'): bool
    {
        if (! self::delete(self::ofPerson($access, $student))) {
            return false;
        }
        SecurityLog::record('conversation.waiver_withdrawn', Organization::id(), ['parent_access_id' => $access->id, 'by' => $by, 'login' => $access->login_mode]);

        return true;
    }

    /**
     * Was die Klassenlehrperson sieht: «waived» (Eltern verzichten) oder die Namen jener, deren Verzicht neben einem Termin steht oder von
     * einer Buchung überholt ist und den sie klärt (RO21 d).
     *
     * @param  Collection<int, ConversationWaiver>  $waivers  des Kindes
     * @return array{waived: bool, waiver_open: list<string>}
     */
    public static function forTeacher(Collection $waivers, ?ConversationAppointment $appointment): array
    {
        $open = $waivers->filter(fn (ConversationWaiver $w): bool => $w->lifted_at !== null || ($w->restricted && $appointment !== null));

        return [
            'waived' => $waivers->count() > $open->count(),
            'waiver_open' => array_values($open->map(fn (ConversationWaiver $w): string => trim($w->guardian?->first_name.' '.$w->guardian?->last_name) ?: 'Eine erziehungsberechtigte Person')->all()),
        ];
    }

    /** @return Builder<ConversationWaiver> */
    private static function ofPerson(ParentAccess $access, TransitionStudent $student): Builder
    {
        return ConversationWaiver::query()->where('transition_student_id', $student->id)
            ->when(AppointmentSight::perPerson($student), fn (Builder $q) => $q->where('transition_guardian_id', $access->transition_guardian_id));
    }

    /** @param  Builder<ConversationWaiver>  $waivers */
    private static function delete(Builder $waivers): bool
    {
        return $waivers->get()->each->delete()->isNotEmpty();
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
