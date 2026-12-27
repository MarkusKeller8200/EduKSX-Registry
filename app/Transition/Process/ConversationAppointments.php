<?php

namespace App\Transition\Process;

use App\Models\ConversationAppointment;
use App\Models\ConversationSlot;
use App\Models\ConversationSlotBooking;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Support\Organization;
use App\Transition\Deadline;
use App\Transition\RoundLock;
use EduKSX\Core\Eloquent\StaleModel;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Gespräche planen (#198, Paket Z3 aus #189; Entscheid D1: die KLP führt ZE1/ZE2): Termin des Zuteilungsgesprächs
 * (ZE1) je Kind der eigenen Klasse, nur Datum, Zeit, Dauer und Ort. Die Prüfung «eigene Klasse» macht der Aufrufer (BOLA wie
 * Uebertritt\StudentController::authorizeStudent). Kein Versand an Eltern (Auflage 605, erst mit Z6). Die
 * ZE2-Planung der Sekundarschule (SecondTalkPlanning) bleibt getrennt (Auflage 604).
 *
 * - Gleichzeitige Bearbeitung über lock_version (0 = noch kein Termin).
 * - Nach Ablauf der Frist der Klasse und in einer abgeschlossenen Einschulung nur lesen.
 * - Protokoll nur mit IDs (kein Termin, kein Ort).
 * - Gesprächsfenster (#227, E4): `book` legt bzw. ändert den Termin aus einem Fenster in derselben Transaktion wie die
 *   Buchung (UNIQUE je Fenster: «Dieses Zeitfenster ist inzwischen vergeben»), `cancelBooking` gibt das Fenster frei;
 *   Eltern ändern nur bis 48 Stunden vor dem Termin (O11). Ändert die KLP die Zeit eines gebuchten Termins, gilt die
 *   Buchung nicht mehr (Fenster frei); löscht sie den Termin, löscht die Datenbank die Buchung mit.
 */
final class ConversationAppointments
{
    public const STALE = 'Der Termin wurde inzwischen geändert. Bitte die Seite neu laden und erneut speichern.';

    public const TAKEN = 'Dieses Zeitfenster ist inzwischen vergeben. Bitte wählen Sie ein anderes.';

    public const APPOINTMENT_TAKEN = 'Inzwischen ist für Ihr Kind ein Termin eingetragen. Bitte laden Sie die Seite neu.';

    /**
     * Termin speichern (anlegen oder ändern); ohne $minutes bleibt die Dauer.
     *
     * @throws ValidationException Frist abgelaufen, Einschulung abgeschlossen oder veralteter Stand
     */
    public function save(TransitionStudent $student, Carbon $scheduledAt, ?string $place, int $version, ?int $minutes = null): ConversationAppointment
    {
        self::assertWritable($student);
        try {
            $appointment = DB::transaction(function () use ($student, $scheduledAt, $place, $version, $minutes): ConversationAppointment {
                $appointment = ConversationAppointment::query()->where('transition_student_id', $student->id)->lockForUpdate()->first();
                if ($appointment === null) {
                    if ($version !== 0) {
                        throw ValidationException::withMessages(['lock_version' => self::STALE]);
                    }
                    $appointment = new ConversationAppointment;
                    // Stand 1 beim Anlegen: 0 heisst «noch kein Termin», ein zweites Fenster mit 0 verliert
                    $appointment->forceFill(['transition_student_id' => $student->id, 'lock_version' => 1]);
                } else {
                    $appointment->assertLockVersion($version);
                }
                // gebuchtes Fenster (#227): andere Zeit → Buchung gilt nicht mehr, das Fenster ist wieder frei
                $slot = $appointment->booking?->slot;
                $released = $slot !== null && ! $slot->starts_at->equalTo($scheduledAt);
                // unveränderte Dauer nicht eintragen: Sonst gälte eine gesendete Bestätigung als veraltet
                if ($minutes === null || $minutes === $appointment->minutes()) {
                    $minutes = $appointment->duration_minutes ?? ($released ? $slot->duration_minutes : null);
                }
                $appointment->forceFill(['scheduled_at' => $scheduledAt, 'duration_minutes' => $minutes, 'place' => $place])->save();
                if ($released) {
                    $appointment->booking?->delete();
                    $appointment->unsetRelation('booking');
                }

                return $appointment;
            });
        } catch (StaleModel|UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['lock_version' => self::STALE]);
        }
        SecurityLog::record('conversation_appointment.saved', Organization::id(), [
            'appointment_id' => $appointment->id,
            'student_id' => $student->id,
            'round_id' => $student->transition_round_id,
        ]);

        return $appointment;
    }

    /**
     * Termin löschen; ohne Termin geschieht nichts.
     *
     * @throws ValidationException Frist abgelaufen, Einschulung abgeschlossen oder veralteter Stand
     */
    public function delete(TransitionStudent $student, int $version): void
    {
        self::assertWritable($student);
        try {
            $deleted = DB::transaction(function () use ($student, $version): ?string {
                $appointment = ConversationAppointment::query()->where('transition_student_id', $student->id)->lockForUpdate()->first();
                if ($appointment === null) {
                    return null;
                }
                $appointment->assertLockVersion($version);
                $appointment->delete();

                return $appointment->id;
            });
        } catch (StaleModel) {
            throw ValidationException::withMessages(['lock_version' => self::STALE]);
        }
        if ($deleted !== null) {
            SecurityLog::record('conversation_appointment.deleted', Organization::id(), [
                'appointment_id' => $deleted,
                'student_id' => $student->id,
                'round_id' => $student->transition_round_id,
            ]);
        }
    }

    /**
     * Gesprächsfenster buchen bzw. umbuchen (Eltern, #227 E4): Termin aus dem Fenster anlegen oder ändern und die
     * Buchung speichern, alles in einer Transaktion. Ein fremdes Fenster (andere Klasse) ergibt 404.
     *
     * @throws ValidationException vergeben, nicht freigegeben, zu kurzfristig, Termin durch die KLP festgelegt
     */
    public function book(TransitionStudent $student, ConversationSlot $slot): ConversationAppointment
    {
        if ($slot->transition_class_id !== $student->transition_class_id) {
            abort(404);
        }
        self::assertWritable($student);
        try {
            $appointment = DB::transaction(function () use ($student, $slot): ConversationAppointment {
                RoundLock::assertAccessible($student->transition_round_id, 'slot');
                /** @var ConversationSlot|null $fresh */
                $fresh = ConversationSlot::query()->whereKey($slot->id)->lockForUpdate()->first();
                if ($fresh === null || $fresh->released_at === null || ! self::beforeChangeLimit($fresh->starts_at)) {
                    throw ValidationException::withMessages(['slot' => 'Dieses Zeitfenster ist nicht mehr verfügbar. Bitte wählen Sie ein anderes.']);
                }
                if (ConversationSlotBooking::query()->where('conversation_slot_id', $fresh->id)->exists()) {
                    throw ValidationException::withMessages(['slot' => self::TAKEN]);
                }
                $appointment = ConversationAppointment::query()->where('transition_student_id', $student->id)->lockForUpdate()->first();
                $existing = $appointment !== null
                    ? ConversationSlotBooking::query()->where('conversation_appointment_id', $appointment->id)->with('slot')->first()
                    : null;
                if ($appointment !== null && $existing === null) {
                    throw ValidationException::withMessages(['slot' => 'Der Termin ist bereits festgelegt. Für eine Änderung wenden Sie sich bitte an die Klassenlehrperson.']);
                }
                if ($existing !== null) {
                    if (! self::beforeChangeLimit($existing->slot->starts_at)) {
                        throw ValidationException::withMessages(['slot' => self::limitMessage()]);
                    }
                    $existing->delete();
                }
                if ($appointment === null) {
                    $appointment = new ConversationAppointment;
                    $appointment->forceFill(['transition_student_id' => $student->id, 'lock_version' => 1]);
                }
                $appointment->forceFill(['scheduled_at' => $fresh->starts_at, 'duration_minutes' => $fresh->duration_minutes, 'place' => $fresh->place])->save();
                $booking = new ConversationSlotBooking;
                $booking->forceFill(['conversation_slot_id' => $fresh->id, 'conversation_appointment_id' => $appointment->id])->save();

                return $appointment;
            });
        } catch (UniqueConstraintViolationException $e) {
            // gleichzeitig hat jemand für dasselbe Kind einen Termin angelegt (andere Person, KLP) – nicht das Fenster
            if (str_contains($e->getMessage(), 'conversation_appointments')) {
                throw ValidationException::withMessages(['slot' => self::APPOINTMENT_TAKEN]);
            }
            throw ValidationException::withMessages(['slot' => self::TAKEN]);
        }
        SecurityLog::record('conversation_slot.booked', Organization::id(), [
            'slot_id' => $slot->id,
            'appointment_id' => $appointment->id,
            'student_id' => $student->id,
        ]);

        return $appointment;
    }

    /**
     * Online gebuchten Termin absagen (Eltern, #227 E4): Termin und Buchung löschen, das Fenster ist wieder frei.
     *
     * @throws ValidationException kein online gebuchter Termin oder zu kurzfristig
     */
    public function cancelBooking(TransitionStudent $student): void
    {
        self::assertWritable($student);
        $deleted = DB::transaction(function () use ($student): string {
            $appointment = ConversationAppointment::query()->where('transition_student_id', $student->id)->lockForUpdate()->first();
            $booking = $appointment !== null
                ? ConversationSlotBooking::query()->where('conversation_appointment_id', $appointment->id)->with('slot')->first()
                : null;
            if ($appointment === null || $booking === null) {
                throw ValidationException::withMessages(['slot' => 'Es gibt keinen online gebuchten Termin. Für Änderungen wenden Sie sich bitte an die Klassenlehrperson.']);
            }
            if (! self::beforeChangeLimit($booking->slot->starts_at)) {
                throw ValidationException::withMessages(['slot' => self::limitMessage()]);
            }
            $booking->delete();
            $appointment->delete();

            return $appointment->id;
        });
        SecurityLog::record('conversation_slot.cancelled', Organization::id(), [
            'appointment_id' => $deleted,
            'student_id' => $student->id,
        ]);
    }

    /** Darf der Termin noch durch die Eltern geändert werden (mehr als 48 Stunden vorher, O11)? */
    public static function beforeChangeLimit(Carbon $startsAt): bool
    {
        return $startsAt->greaterThan(now()->addHours(self::changeHours()));
    }

    public static function changeHours(): int
    {
        return max(0, (int) config('registry.parents.booking_change_hours', 48));
    }

    public static function limitMessage(): string
    {
        return 'Bis '.self::changeHours().' Stunden vor dem Termin können Sie ihn online ändern. Jetzt wenden Sie sich bitte an die Klassenlehrperson.';
    }

    /** Termin des Kindes noch änderbar (Frist der Klasse bzw. des Kindes, Einschulung offen). */
    public static function writable(TransitionStudent $student): bool
    {
        return ! $student->round->isClosed() && ! Deadline::passed(Deadline::forStudent($student));
    }

    /**
     * Anzahl geplanter Gespräche einer Einschulung (Übersicht Zuteilung der Verwaltung Sek): nur die Zahl, ohne
     * Kinder «nicht eintretend» (deren Termine sind ohnehin gelöscht).
     */
    public static function plannedCount(TransitionRound $round): int
    {
        return ConversationAppointment::query()
            ->whereHas('student', fn (Builder $q) => $q->where('transition_round_id', $round->id)->whereNull('not_entering_at'))
            ->count();
    }

    private static function assertWritable(TransitionStudent $student): void
    {
        RoundLock::assertWritable($student->round, 'appointment');
        $deadline = Deadline::forStudent($student);
        if (Deadline::passed($deadline)) {
            throw ValidationException::withMessages(['appointment' => Deadline::lockedMessage($deadline)]);
        }
    }
}
