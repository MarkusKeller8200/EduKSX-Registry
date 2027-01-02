<?php

namespace App\Transition\Parents\Slots;

use App\Jobs\SendParentMail;
use App\Models\ConversationAppointment;
use App\Models\ConversationSlot;
use App\Models\ConversationSlotBooking;
use App\Models\TransitionClass;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Support\Organization;
use App\Transition\Deadline;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\ContactProtection;
use App\Transition\Parents\Invitations\ParentInvitations;
use App\Transition\Process\ConversationAppointments;
use App\Transition\RoundLock;
use EduKSX\Core\Data\DataChanges;
use EduKSX\Core\Eloquent\StaleModel;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Gesprächsfenster der Klassenlehrperson für die Eltern (#227, Paket E4, Auflage 748):
 *
 * - Fenster anlegen (Zeitpunkte, Dauer, Ort ≤ 200 Zeichen), freigeben, einzeln oder als ganze Serie (#680) ändern oder
 *   löschen – gebuchte Fenster nur über den Termin (die KLP löscht bzw. ändert den Termin unter «Gespräche planen»).
 * - Jedes Schreiben prüft zuerst unter Sperre, ob die Einschulung noch offen ist (Auflagen 1506, 1852).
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

    public const STALE = 'Das Fenster wurde inzwischen geändert. Bitte die Seite neu laden.';

    public const SERIES_STALE = 'Die Serie wurde inzwischen geändert oder gebucht. Bitte die Seite neu laden.';

    /** Höchstzahl Fenster in einem Schritt */
    public const MAX_STARTS = 60;

    /** Längstes Fenster in Minuten (CHECK in der Datenbank) */
    private const MAX_MINUTES = 240;

    /**
     * Fenster anlegen, alle oder keines; mehrere am selben Tag bilden eine Serie (#680). Freigegeben wird nur auf Wunsch und
     * nur, was hier entsteht (Auflage 1851).
     *
     * @param  list<Carbon>  $starts
     *
     * @throws ValidationException Vergangenheit, Überschneidung oder Frist abgelaufen
     */
    public function create(TransitionClass $class, array $starts, int $duration, ?string $place, bool $release = false): int
    {
        self::assertWritable($class);
        usort($starts, fn (Carbon $a, Carbon $b): int => $a <=> $b);
        self::assertFuture($starts[0]);
        $perDay = array_count_values(array_map(self::day(...), $starts));
        $series = array_map(fn (int $count): ?string => $count > 1 ? (string) Str::uuid() : null, $perDay);
        try {
            DB::transaction(function () use ($class, $starts, $duration, $place, $release, $series): void {
                RoundLock::assertAccessible($class->transition_round_id, 'slot');
                self::lockClass($class->id);
                self::assertNoOverlap($class->id, array_map(fn (Carbon $at): array => [$at, $duration], $starts), []);
                foreach ($starts as $at) {
                    $slot = new ConversationSlot;
                    $slot->forceFill([
                        'transition_class_id' => $class->id,
                        'starts_at' => $at,
                        'duration_minutes' => $duration,
                        'place' => $place,
                        'released_at' => $release ? now() : null,
                        'series_id' => $series[self::day($at)],
                    ])->save();
                }
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['date' => self::DUPLICATE]);
        }
        $count = count($starts);
        SecurityLog::record('conversation_slot.created', Organization::id(), ['class_id' => $class->id, 'count' => $count]);
        if ($release) {
            SecurityLog::record('conversation_slot.released', Organization::id(), ['class_id' => $class->id, 'count' => $count]);
        }

        return $count;
    }

    /**
     * Genannte freie Fenster der Klasse freigeben; Anzahl der neu freigegebenen. Ein unbekanntes oder fremdes Fenster: 404, nichts
     * wird freigegeben (Auflage 1851).
     *
     * @param  non-empty-list<string>  $ids
     *
     * @throws ValidationException Frist abgelaufen
     */
    public function release(TransitionClass $class, array $ids): int
    {
        self::assertWritable($class);
        $count = DB::transaction(function () use ($class, $ids): int {
            RoundLock::assertAccessible($class->transition_round_id, 'slot');
            $slots = ConversationSlot::query()->where('transition_class_id', $class->id)->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
            abort_if($slots->count() !== count(array_unique($ids)), 404);
            // Ein belegtes Fenster bleibt verborgen: Sonst wäre es nach dem Löschen des Termins sofort buchbar (Auflage 1856)
            $booked = ConversationSlotBooking::query()->whereIn('conversation_slot_id', $slots->modelKeys())->pluck('conversation_slot_id');
            $hidden = $slots->whereNull('released_at')->whereNotIn('id', $booked);
            foreach ($hidden as $slot) {
                $slot->forceFill(['released_at' => now()])->save();
            }

            return $hidden->count();
        });
        SecurityLog::record('conversation_slot.released', Organization::id(), ['class_id' => $class->id, 'count' => $count]);

        return $count;
    }

    /**
     * Freie Fenster einer Serie gemeinsam verschieben: Das erste beginnt neu zu $first, die übrigen behalten ihren Abstand in
     * Ortszeit. Gebuchte Fenster bleiben, wo sie sind (#680).
     *
     * @param  array<string, int>  $versions  angezeigte freie Fenster der Serie: ID => lock_version
     *
     * @throws ValidationException veraltet, Überschneidung, Vergangenheit oder Frist abgelaufen
     */
    public function moveSeries(TransitionClass $class, string $series, Carbon $first, array $versions): int
    {
        self::assertWritable($class);
        self::assertFuture($first);
        try {
            return DB::transaction(function () use ($class, $series, $first, $versions): int {
                RoundLock::assertAccessible($class->transition_round_id, 'slot');
                self::lockClass($class->id);
                $slots = self::freeOfSeries($class, $series, $versions);
                $old = $slots->firstOrFail()->starts_at->copy();
                // in Ortszeit gerechnet: über die Zeitumstellung hinweg bleibt es bei derselben Uhrzeit
                $minutes = self::wallClock($first) - self::wallClock($old);
                $moves = $slots->map(fn (ConversationSlot $slot): array => [
                    Carbon::createFromFormat('!Y-m-d H:i', $slot->starts_at->copy()->setTimezone('Europe/Zurich')->format('Y-m-d H:i'), 'UTC')
                        ->addMinutes($minutes)->shiftTimezone('Europe/Zurich'),
                    $slot->duration_minutes,
                ]);
                self::assertNoOverlap($class->id, array_values($moves->all()), $slots->modelKeys());
                // nach hinten verschoben zuerst das letzte: So trifft kein Zwischenstand auf ein Fenster derselben Serie
                foreach ($minutes > 0 ? $slots->reverse() : $slots as $i => $slot) {
                    $slot->forceFill(['starts_at' => $moves[$i][0]])->save();
                }

                return $slots->count();
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['slot' => self::DUPLICATE]);
        }
    }

    /**
     * Freie Fenster einer Serie löschen; gebuchte bleiben (#680).
     *
     * @param  array<string, int>  $versions  angezeigte freie Fenster der Serie: ID => lock_version
     *
     * @throws ValidationException veraltet oder Frist abgelaufen
     */
    public function deleteSeries(TransitionClass $class, string $series, array $versions): int
    {
        self::assertWritable($class);
        $count = DB::transaction(function () use ($class, $series, $versions): int {
            RoundLock::assertAccessible($class->transition_round_id, 'slot');

            return self::freeOfSeries($class, $series, $versions)->each(fn (ConversationSlot $slot) => $slot->delete())->count();
        });
        SecurityLog::record('conversation_slot.deleted', Organization::id(), ['series_id' => $series, 'class_id' => $class->id, 'count' => $count]);

        return $count;
    }

    /**
     * Freie Fenster einer Serie unter Sperre, nach Beginn; fremde oder unbekannte Serie: 404. Weichen sie von den angezeigten ab
     * (gebucht, geändert, gelöscht), geschieht nichts.
     *
     * @param  array<string, int>  $versions
     * @return Collection<int, ConversationSlot>
     *
     * @throws ValidationException
     */
    private static function freeOfSeries(TransitionClass $class, string $series, array $versions): Collection
    {
        $all = ConversationSlot::query()->where('transition_class_id', $class->id)->where('series_id', $series)
            ->orderBy('starts_at')->lockForUpdate()->get();
        abort_if($all->isEmpty(), 404);
        $booked = ConversationSlotBooking::query()->whereIn('conversation_slot_id', $all->modelKeys())->pluck('conversation_slot_id');
        $free = $all->whereNotIn('id', $booked)->values();
        $current = $free->pluck('lock_version', 'id')->all();
        ksort($current);
        ksort($versions);
        if ($current !== $versions) {
            throw ValidationException::withMessages(['slot' => self::SERIES_STALE]);
        }

        return $free;
    }

    /** Gleichzeitiges Anlegen und Verschieben in einer Klasse nacheinander, sonst sähe keines die Überschneidung mit dem anderen. */
    private static function lockClass(string $classId): void
    {
        TransitionClass::query()->whereKey($classId)->lockForUpdate()->firstOrFail();
    }

    /** Minuten seit 1970 in Ortszeit der Schule, ohne Sommerzeit */
    private static function wallClock(Carbon $at): int
    {
        return intdiv($at->copy()->setTimezone('Europe/Zurich')->shiftTimezone('UTC')->getTimestamp(), 60);
    }

    private static function day(Carbon $at): string
    {
        return $at->copy()->setTimezone('Europe/Zurich')->toDateString();
    }

    /** @throws ValidationException */
    private static function assertFuture(Carbon $at): void
    {
        if ($at->isPast()) {
            throw ValidationException::withMessages(['date' => self::PAST]);
        }
    }

    /**
     * Freies Fenster ändern (Beginn, Dauer, Ort).
     *
     * @throws ValidationException gebucht, veraltet, doppelt oder Frist abgelaufen
     */
    public function update(ConversationSlot $slot, Carbon $startsAt, int $duration, ?string $place, int $version): void
    {
        self::assertWritable($slot->transitionClass);
        self::assertFuture($startsAt);
        try {
            DB::transaction(function () use ($slot, $startsAt, $duration, $place, $version): void {
                RoundLock::assertAccessible($slot->transitionClass->transition_round_id, 'slot');
                self::lockClass($slot->transition_class_id);
                $fresh = ConversationSlot::query()->whereKey($slot->id)->lockForUpdate()->firstOrFail();
                $fresh->assertLockVersion($version);
                self::assertFree($fresh);
                self::assertNoOverlap($fresh->transition_class_id, [[$startsAt, $duration]], [$fresh->id]);
                // eine Serie liegt an einem Tag: An einem anderen Tag steht das Fenster für sich
                $series = self::day($startsAt) === self::day($fresh->starts_at) ? $fresh->series_id : null;
                $fresh->forceFill(['starts_at' => $startsAt, 'duration_minutes' => $duration, 'place' => $place, 'series_id' => $series])->save();
            });
        } catch (StaleModel) {
            throw ValidationException::withMessages(['slot' => self::STALE]);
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
            RoundLock::assertAccessible($slot->transitionClass->transition_round_id, 'slot');
            $fresh = ConversationSlot::query()->whereKey($slot->id)->lockForUpdate()->firstOrFail();
            self::assertFree($fresh);
            $fresh->delete();
        });
        SecurityLog::record('conversation_slot.deleted', Organization::id(), ['slot_id' => $slot->id, 'class_id' => $slot->transition_class_id]);
    }

    /**
     * Keine Überschneidung untereinander und mit anderen Fenstern der Klasse (#289); Fenster dürfen aneinander grenzen.
     *
     * @param  list<array{Carbon, int}>  $spans  Beginn und Dauer in Minuten, nach Beginn geordnet
     * @param  array<int, string>  $except  Fenster, die gerade verschoben werden
     *
     * @throws ValidationException
     */
    private static function assertNoOverlap(string $classId, array $spans, array $except): void
    {
        if ($spans === []) {
            return;
        }
        $last = $spans[array_key_last($spans)];
        $others = ConversationSlot::query()->where('transition_class_id', $classId)->whereKeyNot($except)
            ->where('starts_at', '<', $last[0]->copy()->addMinutes($last[1]))
            ->where('starts_at', '>', $spans[0][0]->copy()->subMinutes(self::MAX_MINUTES))
            ->lockForUpdate()->get()
            ->map(fn (ConversationSlot $slot): array => [$slot->starts_at, $slot->duration_minutes])->all();
        $until = null;
        $all = [...$spans, ...$others];
        usort($all, fn (array $a, array $b): int => $a[0] <=> $b[0]);
        foreach ($all as [$at, $minutes]) {
            if ($until !== null && $until->greaterThan($at)) {
                throw ValidationException::withMessages(['date' => self::OVERLAP]);
            }
            $until = $at->copy()->addMinutes($minutes);
        }
    }

    /**
     * Fenster der Klasse für die KLP: mit Name des Kindes bei gebuchten (nur eigene Klasse).
     *
     * @return list<array{id: string, date: string, time: string, duration: int, place: string|null, released: bool, booked_by: string|null, series: string|null, lock_version: int}>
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
                    'series' => $slot->series_id,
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
        $protected = ContactProtection::applies($student);

        return array_values(self::free($student->transition_class_id)->orderBy('starts_at')->get()
            ->map(function (ConversationSlot $slot) use ($protected): array {
                $at = $slot->starts_at->copy()->setTimezone('Europe/Zurich');

                return [
                    'id' => $slot->id,
                    'date' => $at->toDateString(),
                    'time' => $at->format('H:i'),
                    'duration' => $slot->duration_minutes,
                    'place' => $protected ? null : $slot->place,
                ];
            })->all());
    }

    /** Zeit eines Fensters, wie die Eltern sie sehen und mit der Buchung bestätigen (#688): «2027-01-18 14:00 20» */
    public static function shownAs(ConversationSlot $slot): string
    {
        return $slot->starts_at->copy()->setTimezone('Europe/Zurich')->format('Y-m-d H:i').' '.$slot->duration_minutes;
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
     * Bestätigung der Buchung bzw. Absage an die bestätigten Personen des Kindes (Mail `parent_booking`); Anzahl. Die
     * Buchung gilt als Terminbestätigung (#723): «Bestätigung an alle» sendet sie nicht noch einmal. Mit der Absage
     * verfällt sie. Nur wer den Termin sehen darf (#1074); `$cancelled`: der eben gelöschte Termin.
     */
    public static function notifyParents(TransitionStudent $student, string $variant, ?ConversationAppointment $cancelled = null): int
    {
        $count = 0;
        $student->loadMissing('guardians');
        $appointment = $cancelled ?? $student->conversationAppointment;
        foreach ($student->guardians as $guardian) {
            $access = ParentAccessService::find($guardian);
            if ($access === null || ! $guardian->parental() || ! ParentInvitations::mailable($access, $guardian)
                || ($appointment !== null && ! AppointmentSight::sees($appointment, $guardian, $student))) {
                continue;
            }
            AppointmentConfirmations::mark($access, $variant === SendParentMail::BOOKED ? $student->conversationAppointment : null);
            $dispatch = ParentAccessService::dispatchRecord($student, (string) $guardian->email, SendParentMail::BOOKING);
            SendParentMail::dispatch($dispatch->id, $dispatch->organization_id, $access->id, SendParentMail::BOOKING, '', $variant, $appointment?->booked_by_guardian_id === $guardian->id)->afterCommit();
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
