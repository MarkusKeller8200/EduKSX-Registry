<?php

namespace App\Transition\Process;

use App\Access\HouseSight;
use App\Models\ConversationAppointment;
use App\Models\ConversationSlot;
use App\Models\ConversationSlotBooking;
use App\Models\ParentAccess;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Support\Organization;
use App\Transition\Deadline;
use App\Transition\Parents\ContactProtection;
use App\Transition\Parents\Slots\AppointmentSight;
use App\Transition\Parents\Slots\ConversationSlots;
use App\Transition\Parents\Slots\ConversationWaivers;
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
 * - Gleichzeitige Bearbeitung über lock_version (0 = noch kein Termin) und die Kennung des Termins: Nach Absage und neuer
 *   Buchung beginnt der Stand wieder bei 1, der Termin ist aber ein anderer (#697).
 * - Nach Ablauf der Frist der Klasse und in einer abgeschlossenen Einschulung nur lesen.
 * - Protokoll nur mit IDs (kein Termin, kein Ort).
 * - Gesprächsfenster (#227, E4): `book` legt bzw. ändert den Termin aus einem Fenster in derselben Transaktion wie die
 *   Buchung (UNIQUE je Fenster: «Dieses Zeitfenster ist inzwischen vergeben»), `cancelBooking` gibt das Fenster frei;
 *   Eltern ändern nur bis 48 Stunden vor dem Termin (O11). Ändert die KLP die Zeit eines gebuchten Termins, gilt die
 *   Buchung nicht mehr (Fenster frei); löscht sie den Termin, löscht die Datenbank die Buchung mit.
 * - `planInSlot` (#684): Die KLP wählt selbst eines ihrer Fenster. Es ist danach vergeben, die Eltern ändern diesen Termin
 *   nicht online (`by_teacher`).
 */
final class ConversationAppointments
{
    public const STALE = 'Der Termin wurde inzwischen geändert. Bitte die Seite neu laden und erneut speichern.';

    public const UNAVAILABLE = 'Dieses Zeitfenster ist nicht mehr verfügbar. Bitte wählen Sie ein anderes.';

    public const TAKEN = 'Dieses Zeitfenster ist inzwischen vergeben. Bitte wählen Sie ein anderes.';

    public const SLOT_GONE = 'Dieses Terminfenster gibt es nicht mehr oder es ist vorbei. Bitte wählen Sie ein anderes.';

    public const SLOT_TAKEN = 'Dieses Terminfenster ist inzwischen vergeben. Bitte wählen Sie ein anderes.';

    /** Fenster seit der Anzeige verschoben (#688) */
    public const MOVED = 'Dieses Zeitfenster hat inzwischen geändert. Es wurde nichts gebucht. Bitte wählen Sie aus den aktuellen Zeiten.';

    public const APPOINTMENT_TAKEN = 'Inzwischen ist für Ihr Kind ein Termin eingetragen. Bitte laden Sie die Seite neu.';

    /**
     * Termin speichern (anlegen oder ändern); ohne $minutes bleibt die Dauer. `$agreedWith`: Person, mit der er vereinbart ist (#1074),
     * null = keine Angabe, false = unverändert; bei einer Online-Buchung bleibt es die buchende.
     *
     * @throws ValidationException Frist abgelaufen, Einschulung abgeschlossen oder veralteter Stand
     */
    public function save(TransitionStudent $student, Carbon $scheduledAt, ?string $place, int $version, ?int $minutes = null, ?string $known = null, string|false|null $agreedWith = false): ConversationAppointment
    {
        self::assertWritable($student);
        try {
            $appointment = DB::transaction(function () use ($student, $scheduledAt, $place, $version, $known, $minutes, $agreedWith): ConversationAppointment {
                AppointmentSight::lockStudent($student->id);
                $appointment = ConversationAppointment::query()->where('transition_student_id', $student->id)->lockForUpdate()->first();
                if ($appointment === null) {
                    if ($version !== 0) {
                        throw ValidationException::withMessages(['lock_version' => self::STALE]);
                    }
                    $appointment = new ConversationAppointment;
                    // Stand 1 beim Anlegen: 0 heisst «noch kein Termin», ein zweites Fenster mit 0 verliert
                    $appointment->forceFill(['transition_student_id' => $student->id, 'lock_version' => 1]);
                } else {
                    self::assertCurrent($appointment, $known, $version);
                }
                // gebuchtes Fenster (#227): andere Zeit → Buchung gilt nicht mehr, das Fenster ist wieder frei
                $slot = $appointment->booking?->slot;
                $released = $slot !== null && ! $slot->starts_at->equalTo($scheduledAt);
                // unveränderte Dauer nicht eintragen: Sonst gälte eine gesendete Bestätigung als veraltet
                if ($minutes === null || $minutes === $appointment->minutes()) {
                    $minutes = $appointment->duration_minutes ?? ($released ? $slot->duration_minutes : null);
                }
                $appointment->forceFill(['scheduled_at' => $scheduledAt, 'duration_minutes' => $minutes, 'place' => $place] + self::persons($appointment, $student, $agreedWith))->save();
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
     * Termin in ein freies Gesprächsfenster der eigenen Klasse legen (KLP, #684), auch wenn es noch nicht freigegeben ist.
     * Ein bisher belegtes Fenster des Kindes wird frei. Ein Fenster einer anderen Klasse ergibt 404.
     *
     * @throws ValidationException Frist abgelaufen, veralteter Stand, Fenster vergeben oder vorbei
     */
    public function planInSlot(TransitionStudent $student, ConversationSlot $slot, ?string $place, int $version, ?string $known = null, string|false|null $agreedWith = false): ConversationAppointment
    {
        abort_if($slot->transition_class_id !== $student->transition_class_id, 404);
        self::assertWritable($student);
        try {
            $appointment = DB::transaction(function () use ($student, $slot, $place, $version, $known, $agreedWith): ConversationAppointment {
                RoundLock::assertAccessible($student->transition_round_id, 'slot');
                AppointmentSight::lockStudent($student->id);
                // Reihenfolge der Sperren wie in book(): zuerst das Fenster, dann der Termin
                /** @var ConversationSlot|null $fresh */
                $fresh = ConversationSlot::query()->whereKey($slot->id)->lockForUpdate()->first();
                if ($fresh === null || $fresh->starts_at->isPast()) {
                    throw ValidationException::withMessages(['slot' => self::SLOT_GONE]);
                }
                $appointment = ConversationAppointment::query()->where('transition_student_id', $student->id)->lockForUpdate()->first();
                if ($appointment === null) {
                    if ($version !== 0) {
                        throw ValidationException::withMessages(['lock_version' => self::STALE]);
                    }
                    $appointment = new ConversationAppointment;
                    $appointment->forceFill(['transition_student_id' => $student->id, 'lock_version' => 1]);
                } else {
                    self::assertCurrent($appointment, $known, $version);
                }
                $taken = ConversationSlotBooking::query()->where('conversation_slot_id', $fresh->id)->first();
                if ($taken !== null && $taken->conversation_appointment_id !== $appointment->id) {
                    throw ValidationException::withMessages(['slot' => self::SLOT_TAKEN]);
                }
                $appointment->forceFill(['scheduled_at' => $fresh->starts_at, 'duration_minutes' => $fresh->duration_minutes, 'place' => $place] + self::persons($appointment, $student, $agreedWith))->save();
                if ($taken === null) {
                    ConversationSlotBooking::query()->where('conversation_appointment_id', $appointment->id)->first()?->delete();
                    $booking = new ConversationSlotBooking;
                    $booking->forceFill(['conversation_slot_id' => $fresh->id, 'conversation_appointment_id' => $appointment->id, 'by_teacher' => true])->save();
                }

                return $appointment;
            });
        } catch (StaleModel) {
            throw ValidationException::withMessages(['lock_version' => self::STALE]);
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages(str_contains($e->getMessage(), 'conversation_appointments')
                ? ['lock_version' => self::STALE] : ['slot' => self::SLOT_TAKEN]);
        }
        SecurityLog::record('conversation_appointment.saved', Organization::id(), [
            'appointment_id' => $appointment->id,
            'student_id' => $student->id,
            'round_id' => $student->transition_round_id,
            'slot_id' => $slot->id,
        ]);

        return $appointment;
    }

    /**
     * Termin löschen; ohne Termin geschieht nichts.
     *
     * @throws ValidationException Frist abgelaufen, Einschulung abgeschlossen oder veralteter Stand
     */
    public function delete(TransitionStudent $student, int $version, ?string $known = null): void
    {
        self::assertWritable($student);
        try {
            $deleted = DB::transaction(function () use ($student, $version, $known): ?string {
                $appointment = ConversationAppointment::query()->where('transition_student_id', $student->id)->lockForUpdate()->first();
                if ($appointment === null) {
                    return null;
                }
                self::assertCurrent($appointment, $known, $version);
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
     * Buchung speichern, alles in einer Transaktion. Ein fremdes Fenster (andere Klasse) ergibt 404. `$access`: Zugang, der
     * bucht; die Buchung hebt dann jeden Verzicht des Kindes auf (RO21 c), und das Protokoll nennt Zugang und Anmeldeweg.
     *
     * @throws ValidationException vergeben, nicht freigegeben, zu kurzfristig, Termin durch die KLP festgelegt
     */
    public function book(TransitionStudent $student, ConversationSlot $slot, ?string $shown = null, ?ParentAccess $access = null): ConversationAppointment
    {
        if ($slot->transition_class_id !== $student->transition_class_id) {
            abort(404);
        }
        self::assertWritable($student);
        try {
            [$appointment, $lifted] = DB::transaction(function () use ($student, $slot, $shown, $access): array {
                RoundLock::assertAccessible($student->transition_round_id, 'slot');
                AppointmentSight::lockStudent($student->id);
                /** @var ConversationSlot|null $fresh */
                $fresh = ConversationSlot::query()->whereKey($slot->id)->lockForUpdate()->first();
                if ($fresh === null || $fresh->released_at === null || ! self::beforeChangeLimit($fresh->starts_at)) {
                    throw ValidationException::withMessages(['slot' => self::UNAVAILABLE]);
                }
                $appointment = ConversationAppointment::query()->where('transition_student_id', $student->id)->lockForUpdate()->first();
                // ein Termin, von dem diese Person nichts erfahren soll (#1074): dieselbe Meldung wie bei einem nicht mehr verfügbaren Fenster
                if ($appointment !== null && $access !== null && ! AppointmentSight::sees($appointment, $access->guardian, $student)) {
                    throw ValidationException::withMessages(['slot' => self::UNAVAILABLE]);
                }
                if (ConversationSlotBooking::query()->where('conversation_slot_id', $fresh->id)->exists()) {
                    throw ValidationException::withMessages(['slot' => self::TAKEN]);
                }
                // seit der Anzeige verschoben oder in der Dauer geändert (#688): nicht zu einer anderen Zeit eintragen
                if ($shown !== null && $shown !== ConversationSlots::shownAs($fresh)) {
                    throw ValidationException::withMessages(['slot' => self::MOVED]);
                }
                $existing = $appointment !== null
                    ? ConversationSlotBooking::query()->where('conversation_appointment_id', $appointment->id)->with('slot')->first()
                    : null;
                // ohne Buchung oder mit einem Fenster, das die KLP gewählt hat (#684): Der Termin steht fest
                if ($appointment !== null && ($existing === null || $existing->by_teacher)) {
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
                // zuerst der Termin: Wer gleichzeitig einen Verzicht bestätigt, findet ihn
                $appointment->forceFill(['scheduled_at' => $fresh->starts_at, 'duration_minutes' => $fresh->duration_minutes, 'place' => $fresh->place,
                    'booked_by_guardian_id' => $access?->transition_guardian_id, 'agreed_with_guardian_id' => null,
                    'restricted' => AppointmentSight::perPerson($student)])->save();
                $lifted = false;
                if ($access !== null) {
                    $lifted = ConversationWaivers::liftByBooking($student, $access);
                    if ($lifted) {
                        $appointment->forceFill(['waiver_lifted' => true])->save();
                    }
                }
                $booking = new ConversationSlotBooking;
                $booking->forceFill(['conversation_slot_id' => $fresh->id, 'conversation_appointment_id' => $appointment->id])->save();

                return [$appointment, $lifted];
            });
        } catch (UniqueConstraintViolationException $e) {
            // gleichzeitig hat jemand für dasselbe Kind einen Termin angelegt (andere Person, KLP) – nicht das Fenster
            if (str_contains($e->getMessage(), 'conversation_appointments')) {
                throw ValidationException::withMessages(['slot' => ContactProtection::applies($student) ? self::UNAVAILABLE : self::APPOINTMENT_TAKEN]);
            }
            throw ValidationException::withMessages(['slot' => self::TAKEN]);
        }
        SecurityLog::record('conversation_slot.booked', Organization::id(), [
            'slot_id' => $slot->id,
            'appointment_id' => $appointment->id,
            'student_id' => $student->id,
        ] + self::trigger($access) + ['waiver_lifted' => $lifted]);

        return $appointment;
    }

    /**
     * Online gebuchten Termin absagen (Eltern, #227 E4): Termin und Buchung löschen, das Fenster ist wieder frei. Gibt den gelöschten
     * Termin zurück, für die Nachricht an die Eltern.
     *
     * @throws ValidationException kein online gebuchter Termin oder zu kurzfristig
     */
    public function cancelBooking(TransitionStudent $student, ?ParentAccess $access = null): ConversationAppointment
    {
        self::assertWritable($student);
        $deleted = DB::transaction(function () use ($student, $access): ConversationAppointment {
            $appointment = ConversationAppointment::query()->where('transition_student_id', $student->id)->lockForUpdate()->first();
            $booking = $appointment !== null
                ? ConversationSlotBooking::query()->where('conversation_appointment_id', $appointment->id)->with('slot')->first()
                : null;
            if ($appointment === null || $booking === null || $booking->by_teacher
                || ($access !== null && ! AppointmentSight::sees($appointment, $access->guardian, $student))) {
                throw ValidationException::withMessages(['slot' => 'Es gibt keinen online gebuchten Termin. Für Änderungen wenden Sie sich bitte an die Klassenlehrperson.']);
            }
            if (! self::beforeChangeLimit($booking->slot->starts_at)) {
                throw ValidationException::withMessages(['slot' => self::limitMessage()]);
            }
            $booking->delete();
            $appointment->delete();

            return $appointment;
        });
        SecurityLog::record('conversation_slot.cancelled', Organization::id(), [
            'appointment_id' => $deleted->id,
            'student_id' => $student->id,
        ] + self::trigger($access));

        return $deleted;
    }

    /**
     * Angaben zur Person beim Speichern durch die Klassenlehrperson (#1074): Wer online gebucht hat, bleibt auch nach einer Verschiebung.
     *
     * @return array<string, mixed>
     */
    private static function persons(ConversationAppointment $appointment, TransitionStudent $student, string|false|null $agreedWith): array
    {
        // bei einer einzigen Person mit elterlicher Sorge ist klar, mit wem, auch ohne das Feld. Nur bei einem neuen Termin: Fällt
        // die vereinbarte Person weg, rückt niemand nach
        $parents = $student->guardians->filter(fn (TransitionGuardian $g): bool => $g->parental());
        if ($agreedWith === false && ! $appointment->exists && $parents->count() === 1) {
            $agreedWith = $parents->firstOrFail()->id;
        }

        return ['restricted' => AppointmentSight::perPerson($student)]
            + ($agreedWith === false || $appointment->booked_by_guardian_id !== null ? [] : ['agreed_with_guardian_id' => $agreedWith]);
    }

    /**
     * Zugang und Anmeldeweg für das Protokoll (RO21 c), ohne Namen und Adresse.
     *
     * @return array<string, string>
     */
    private static function trigger(?ParentAccess $access): array
    {
        return $access === null ? [] : ['parent_access_id' => $access->id, 'login' => $access->login_mode];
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
    public static function plannedCount(TransitionRound $round, HouseSight $sight): int
    {
        return ConversationAppointment::query()
            ->whereHas('student', fn (Builder $q) => $sight->students($q)->where('transition_students.transition_round_id', $round->id)->whereNull('not_entering_at'))
            ->count();
    }

    /**
     * Gleicher Termin und gleicher Stand wie beim Laden der Seite (#697)?
     *
     * @throws StaleModel
     * @throws ValidationException
     */
    private static function assertCurrent(ConversationAppointment $appointment, ?string $known, int $version): void
    {
        if ($appointment->id !== $known) {
            throw ValidationException::withMessages(['lock_version' => self::STALE]);
        }
        $appointment->assertLockVersion($version);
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
