<?php

namespace App\Transition\Parents\Slots;

use App\Jobs\SendParentMail;
use App\Models\ConversationSlot;
use App\Models\ConversationSlotBooking;
use App\Models\TransitionClass;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Support\Organization;
use App\Transition\Deadline;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\Invitations\ParentInvitations;
use App\Transition\Process\ConversationAppointments;
use App\Transition\RoundLock;
use EduKSX\Core\Data\DataChanges;
use EduKSX\Core\Eloquent\StaleModel;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Gesprächsfenster der Klassenlehrperson für die Eltern (#227, Paket E4, Auflage 748):
 *
 * - Serie anlegen (Datum, erste Zeit, Dauer, Anzahl, Ort ≤ 200 Zeichen), freigeben, einzeln ändern oder löschen –
 *   gebuchte Fenster nur über den Termin (die KLP löscht bzw. ändert den Termin auf derselben Seite).
 * - Eltern sehen nur freie, freigegebene Fenster ihrer Klasse, die mehr als 48 Stunden in der Zukunft liegen; nie,
 *   welches Kind ein anderes Fenster gebucht hat. Gebucht wird über ConversationAppointments::book.
 * - Bestätigung der Buchung bzw. Absage per Mail (`parent_booking`) an die bestätigten Personen des Kindes, ohne Kind,
 *   Klasse und Ort.
 * - Nach Ablauf der Frist der Klasse bzw. in einer abgeschlossenen Einschulung nur lesen; beim Abschluss gelöscht.
 */
final class ConversationSlots
{
    public const DUPLICATE = 'Zu dieser Zeit gibt es in der Klasse schon ein Fenster.';

    public const PAST = 'Bitte einen Zeitpunkt in der Zukunft wählen.';

    public const OVERLAP = 'Das Fenster überschneidet sich mit einem anderen Fenster der Klasse.';

    /** Höchstzahl Fenster je Serie */
    public const MAX_SERIES = 30;

    /**
     * Serie anlegen; Anzahl angelegter Fenster.
     *
     * @throws ValidationException
     */
    public function createSeries(TransitionClass $class, Carbon $first, int $duration, int $count, ?string $place): int
    {
        self::assertWritable($class);
        if ($first->isPast()) {
            throw ValidationException::withMessages(['date' => self::PAST]);
        }
        try {
            DB::transaction(function () use ($class, $first, $duration, $count, $place): void {
                RoundLock::assertAccessible($class->transition_round_id, 'slot');
                // Kalender mit Drag & Drop (#289): keine Überschneidung mit bestehenden Fenstern der Klasse
                self::assertNoOverlap($class->id, $first, $first->copy()->addMinutes($duration * $count), null);
                for ($i = 0; $i < $count; $i++) {
                    $slot = new ConversationSlot;
                    $slot->forceFill([
                        'transition_class_id' => $class->id,
                        'starts_at' => $first->copy()->addMinutes($i * $duration),
                        'duration_minutes' => $duration,
                        'place' => $place,
                    ])->save();
                }
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['date' => self::DUPLICATE]);
        }
        SecurityLog::record('conversation_slot.created', Organization::id(), ['class_id' => $class->id, 'count' => $count]);

        return $count;
    }

    /** Alle noch nicht freigegebenen Fenster der Klasse freigeben; Anzahl. */
    public function release(TransitionClass $class): int
    {
        self::assertWritable($class);
        $count = 0;
        foreach (ConversationSlot::query()->where('transition_class_id', $class->id)->whereNull('released_at')->get() as $slot) {
            $slot->forceFill(['released_at' => now()])->save();
            $count++;
        }
        SecurityLog::record('conversation_slot.released', Organization::id(), ['class_id' => $class->id, 'count' => $count]);

        return $count;
    }

    /**
     * Freies Fenster ändern (Beginn, Dauer, Ort).
     *
     * @throws ValidationException gebucht, veraltet, doppelt oder Frist abgelaufen
     */
    public function update(ConversationSlot $slot, Carbon $startsAt, int $duration, ?string $place, int $version): void
    {
        self::assertWritable($slot->transitionClass);
        if ($startsAt->isPast()) {
            throw ValidationException::withMessages(['date' => self::PAST]);
        }
        try {
            DB::transaction(function () use ($slot, $startsAt, $duration, $place, $version): void {
                $fresh = ConversationSlot::query()->whereKey($slot->id)->lockForUpdate()->firstOrFail();
                $fresh->assertLockVersion($version);
                self::assertFree($fresh);
                self::assertNoOverlap($fresh->transition_class_id, $startsAt, $startsAt->copy()->addMinutes($duration), $fresh->id);
                $fresh->forceFill(['starts_at' => $startsAt, 'duration_minutes' => $duration, 'place' => $place])->save();
            });
        } catch (StaleModel) {
            throw ValidationException::withMessages(['slot' => 'Das Fenster wurde inzwischen geändert. Bitte die Seite neu laden.']);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['slot' => self::DUPLICATE]);
        }
    }

    /**
     * Freies Fenster löschen.
     *
     * @throws ValidationException gebucht oder Frist abgelaufen
     */
    public function delete(ConversationSlot $slot): void
    {
        self::assertWritable($slot->transitionClass);
        DB::transaction(function () use ($slot): void {
            $fresh = ConversationSlot::query()->whereKey($slot->id)->lockForUpdate()->firstOrFail();
            self::assertFree($fresh);
            $fresh->delete();
        });
        SecurityLog::record('conversation_slot.deleted', Organization::id(), ['slot_id' => $slot->id, 'class_id' => $slot->transition_class_id]);
    }

    /**
     * Keine Überschneidung mit anderen Fenstern der Klasse (#289); Fenster grenzen aneinander, ohne sich zu überschneiden.
     *
     * @throws ValidationException
     */
    private static function assertNoOverlap(string $classId, Carbon $from, Carbon $until, ?string $except): void
    {
        $candidates = ConversationSlot::query()->where('transition_class_id', $classId)
            ->when($except !== null, fn (Builder $q) => $q->whereKeyNot($except))
            ->where('starts_at', '<', $until)
            ->where('starts_at', '>', $from->copy()->subMinutes(240))
            ->lockForUpdate()->get();
        foreach ($candidates as $slot) {
            if ($slot->starts_at->copy()->addMinutes($slot->duration_minutes)->greaterThan($from)) {
                throw ValidationException::withMessages(['date' => self::OVERLAP]);
            }
        }
    }

    /**
     * Fenster der Klasse für die KLP: mit Name des Kindes bei gebuchten (nur eigene Klasse).
     *
     * @return list<array{id: string, date: string, time: string, duration: int, place: string|null, released: bool, booked_by: string|null, lock_version: int}>
     */
    public static function forClass(TransitionClass $class): array
    {
        return array_values(ConversationSlot::query()->where('transition_class_id', $class->id)
            ->with('booking.appointment.student')->orderBy('starts_at')->get()
            ->map(function (ConversationSlot $slot): array {
                $at = $slot->starts_at->copy()->setTimezone('Europe/Zurich');
                $student = $slot->booking?->appointment->student;

                return [
                    'id' => $slot->id,
                    'date' => $at->toDateString(),
                    'time' => $at->format('H:i'),
                    'duration' => $slot->duration_minutes,
                    'place' => $slot->place,
                    'released' => $slot->released_at !== null,
                    'booked_by' => $student !== null ? trim($student->given_name.' '.$student->family_name) : null,
                    'lock_version' => $slot->lock_version,
                ];
            })->all());
    }

    /**
     * Freie Fenster für die Eltern eines Kindes: nur eigene Klasse, freigegeben, nicht gebucht, mehr als 48 Stunden in
     * der Zukunft. Ohne Bezug zu anderen Kindern (Auflage 748).
     *
     * @return list<array{id: string, date: string, time: string, duration: int, place: string|null}>
     */
    public static function freeFor(TransitionStudent $student): array
    {
        return array_values(self::free($student->transition_class_id)->orderBy('starts_at')->get()
            ->map(function (ConversationSlot $slot): array {
                $at = $slot->starts_at->copy()->setTimezone('Europe/Zurich');

                return [
                    'id' => $slot->id,
                    'date' => $at->toDateString(),
                    'time' => $at->format('H:i'),
                    'duration' => $slot->duration_minutes,
                    'place' => $slot->place,
                ];
            })->all());
    }

    /**
     * Anzahl freier Fenster der Klasse für die Eltern (Seite «Eltern» der KLP, Einladung). Mit $organizationId ausserhalb
     * einer Anfrage (Mail-Job): ausdrücklich diese Schule statt der aktuellen.
     */
    public static function freeCount(TransitionClass|string $class, ?string $organizationId = null): int
    {
        $query = self::free($class instanceof TransitionClass ? $class->id : $class);
        if ($organizationId !== null) {
            $query->inOrganization($organizationId);
        }

        return $query->count();
    }

    /**
     * Freie Fenster einer Klasse: freigegeben, nicht gebucht, mehr als 48 Stunden in der Zukunft.
     *
     * @return Builder<ConversationSlot>
     */
    private static function free(string $classId): Builder
    {
        return ConversationSlot::query()->where('transition_class_id', $classId)
            ->whereNotNull('released_at')
            ->where('starts_at', '>', now()->addHours(ConversationAppointments::changeHours()))
            ->whereDoesntHave('booking');
    }

    /** Von den Eltern online gebuchtes Fenster des Kindes; null auch, wenn die Klassenlehrperson das Fenster gewählt hat (#684). */
    public static function bookingOf(TransitionStudent $student): ?ConversationSlotBooking
    {
        $appointment = $student->conversationAppointment;

        return $appointment !== null
            ? ConversationSlotBooking::query()->where('conversation_appointment_id', $appointment->id)->where('by_teacher', false)->with('slot')->first()
            : null;
    }

    /**
     * Bestätigung der Buchung bzw. Absage an die bestätigten Personen des Kindes (Mail `parent_booking`); Anzahl.
     */
    public static function notifyParents(TransitionStudent $student, string $variant): int
    {
        $count = 0;
        $student->loadMissing('guardians');
        foreach ($student->guardians as $guardian) {
            $access = ParentAccessService::find($guardian);
            if ($access === null || ! ParentInvitations::mailable($access, $guardian)) {
                continue;
            }
            $dispatch = ParentAccessService::dispatchRecord($student, (string) $guardian->email, SendParentMail::BOOKING);
            SendParentMail::dispatch($dispatch->id, $dispatch->organization_id, $access->id, SendParentMail::BOOKING, '', $variant)->afterCommit();
            $count++;
        }

        return $count;
    }

    /** Fenster der Klassen einer Einschulung löschen (Abschluss); Anzahl. */
    public static function forgetRound(TransitionRound $round): int
    {
        $classes = TransitionClass::query()->where('transition_round_id', $round->id)->select('id');

        return DB::transaction(function () use ($classes, $round): int {
            $deleted = ConversationSlot::query()->whereIn('transition_class_id', $classes)->delete();
            if ($deleted > 0) {
                // am Modell vorbei gelöscht: Sammeleintrag in der Historie (nur Anzahl)
                DataChanges::write('conversation_slots', $round->id, 'deleted', ['round_closed' => $deleted], $round->organization_id);
            }

            return $deleted;
        });
    }

    /** @throws ValidationException */
    private static function assertWritable(TransitionClass $class): void
    {
        RoundLock::assertWritable($class->round, 'slot');
        $deadline = Deadline::forClass($class);
        if (Deadline::passed($deadline)) {
            throw ValidationException::withMessages(['slot' => Deadline::lockedMessage($deadline)]);
        }
    }

    /** @throws ValidationException */
    private static function assertFree(ConversationSlot $slot): void
    {
        if (ConversationSlotBooking::query()->where('conversation_slot_id', $slot->id)->exists()) {
            throw ValidationException::withMessages(['slot' => 'Dieses Fenster ist gebucht. Ändern oder löschen Sie zuerst den Termin des Kindes.']);
        }
    }
}
