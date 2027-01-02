<?php

namespace App\Transition\Overview;

use App\Models\ConversationAppointment;
use App\Models\ConversationSlot;
use App\Models\ParentAccess;
use App\Models\TransitionClass;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\Invitations\ParentInvitations;
use App\Transition\Parents\Slots\AppointmentConfirmations;
use App\Transition\Parents\Slots\AppointmentSight;
use App\Transition\Process\ConversationAppointments;
use App\Transition\Process\SecondTalkPlanning;
use App\Transition\ReadLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Gespräche und freie Gesprächsfenster der eigenen Klasse für den Terminplan der Klassenlehrperson (#676, Auflagen 1814, 1815):
 * dieselben Daten wie «Gespräche planen» und «Terminfenster», nichts wird kopiert oder zusätzlich gespeichert.
 *
 * - Zuteilungsgespräche (ZE1) mit Stand der Bestätigung; das zweite Gespräch nur, solange die Planung gilt, ohne Namen der
 *   Lehrperson der Sekundarschule. Es verrät die Uneinigkeit der Eltern: Leseprotokoll wie auf der Klassenliste.
 * - Überschneidungen sind Hinweise, sie sperren nichts. Vergangenes wird nicht mehr gemeldet.
 *
 * @phpstan-type Conversation array{key: string, student_id: string, second: bool, name: string, date: string, time: string, duration: int, place: string|null, status: string|null, in_slot: bool, locked: bool, lock_version: int, appointment_id: string|null, conflicts: list<string>}
 * @phpstan-type Slot array{key: string, date: string, time: string, duration: int, place: string|null, released: bool, conflicts: list<string>}
 */
final class TeacherCalendar
{
    private const PARALLEL = 'Gleichzeitig mit einem anderen Gespräch';

    private const SLOT = 'Gleichzeitig mit einem freien Terminfenster';

    private const CONVERSATION = 'Gleichzeitig mit einem Gespräch';

    /** @return array{conversations: list<Conversation>, slots: list<Slot>} */
    public static function for(TransitionClass $class): array
    {
        $conversations = self::conversations($class);
        $slots = ParentAccessService::enabled() ? self::slots($class) : [];
        $now = now()->setTimezone('Europe/Zurich')->format('Y-m-d H:i');
        $holidays = ScheduleView::holidays($class->round);

        foreach ($conversations as $i => $conversation) {
            if (self::end($conversation) <= $now) {
                continue;
            }
            foreach ($conversations as $j => $other) {
                if ($i !== $j && self::overlap($conversation, $other)) {
                    $conversations[$i]['conflicts'][] = self::PARALLEL;
                    break;
                }
            }
            foreach ($slots as $j => $slot) {
                if (self::overlap($conversation, $slot)) {
                    $conversations[$i]['conflicts'][] = self::SLOT;
                    $slots[$j]['conflicts'][] = self::CONVERSATION;
                }
            }
            $conversations[$i]['conflicts'] = array_values(array_unique([...$conversations[$i]['conflicts'], ...self::dayOff($conversation['date'], $holidays)]));
        }
        foreach ($slots as $j => $slot) {
            $slots[$j]['conflicts'] = array_values(array_unique($slot['conflicts']));
        }

        return ['conversations' => $conversations, 'slots' => $slots];
    }

    /**
     * Nur die belegten Zeiten ab heute, für das Kalenderabo (#677, #708, Auflage 1811): Vergangene Gespräche gibt Registry nicht mehr an
     * den Kalenderdienst weiter. Erste und zweite Gespräche ohne Unterschied, nach
     * Beginn geordnet. Kein Leseprotokoll: Der Abruf verrät kein zweites Gespräch.
     *
     * @return list<array{key: string, start: Carbon, minutes: int}>
     */
    public static function times(TransitionClass $class): array
    {
        $times = [];
        $today = Carbon::today('Europe/Zurich');
        foreach ($class->students()->entering()->with(['conversationAppointment.booking.slot', 'secondTalkPlan', 'placementDecisions'])->get() as $student) {
            $first = $student->conversationAppointment;
            if ($first !== null && $first->scheduled_at->gte($today)) {
                $times[] = ['key' => $first->id, 'start' => $first->scheduled_at, 'minutes' => $first->minutes()];
            }
            $second = $student->secondTalkPlan;
            if ($second?->scheduled_at?->gte($today) === true && SecondTalkPlanning::applies($student)) {
                $times[] = ['key' => $second->id, 'start' => $second->scheduled_at, 'minutes' => ConversationAppointment::DEFAULT_MINUTES];
            }
        }
        usort($times, fn (array $a, array $b): int => [$a['start'], $a['key']] <=> [$b['start'], $b['key']]);

        return $times;
    }

    /** @return list<Conversation> */
    private static function conversations(TransitionClass $class): array
    {
        $students = $class->students()->entering()
            ->with(['conversationAppointment.booking.slot', 'secondTalkPlan', 'placementDecisions', 'round', 'transitionClass', 'guardians', 'parentAccesses'])
            ->orderBy('family_name')->orderBy('given_name')->get();
        /** @var Collection<string, ParentAccess>|null $accesses */
        $accesses = ParentAccessService::enabled()
            ? ParentAccess::query()->whereIn('transition_student_id', $students->pluck('id'))->get()->keyBy('transition_guardian_id') : null;
        $entries = [];
        $second = [];
        foreach ($students as $student) {
            $name = trim($student->given_name.' '.$student->family_name);
            $appointment = $student->conversationAppointment;
            if ($appointment !== null) {
                $entries[] = [
                    'key' => 'gespraech-'.$student->id, 'student_id' => $student->id, 'second' => false, 'name' => $name,
                    ...self::time($appointment->scheduled_at), 'duration' => $appointment->minutes(), 'place' => $appointment->place,
                    'status' => $accesses === null ? null : self::status($student, $appointment, $accesses),
                    'in_slot' => $appointment->booking !== null,
                    'locked' => ! ConversationAppointments::writable($student), 'lock_version' => $appointment->lock_version, 'appointment_id' => $appointment->id, 'conflicts' => [],
                ];
            }
            $plan = $student->secondTalkPlan;
            if ($plan?->scheduled_at !== null && SecondTalkPlanning::applies($student)) {
                $second[] = $student->id;
                $entries[] = [
                    'key' => 'zweites-'.$student->id, 'student_id' => $student->id, 'second' => true, 'name' => $name,
                    ...self::time($plan->scheduled_at), 'duration' => ConversationAppointment::DEFAULT_MINUTES, 'place' => $plan->place,
                    // Termin und Ort ändert die Lehrperson auf der Seite des Kindes (#215)
                    // Registry sendet dazu keine Bestätigung. Ein fehlender Stand verriete das zweite Gespräch in der Liste (1815)
                    'status' => $accesses === null ? null : 'letter', 'in_slot' => false, 'locked' => true, 'lock_version' => 0, 'appointment_id' => null, 'conflicts' => [],
                ];
            }
        }
        if ($second !== []) {
            ReadLog::placementDecisions('list', $second, $class->transition_round_id);
        }
        usort($entries, fn (array $a, array $b): int => [$a['date'], $a['time'], $a['name']] <=> [$b['date'], $b['time'], $b['name']]);

        return $entries;
    }

    /**
     * Was Registry weiss: Eine Zusage der Eltern gibt es nur bei der Buchung.
     *
     * @param  Collection<string, ParentAccess>  $accesses
     */
    private static function status(TransitionStudent $student, ConversationAppointment $appointment, Collection $accesses): string
    {
        if ($appointment->bookedOnline()) {
            return 'booked';
        }
        $mailable = $student->guardians->contains(fn (TransitionGuardian $g): bool => $g->parental() && ParentInvitations::mailable($accesses->get($g->id), $g) && AppointmentSight::sees($appointment, $g, $student));

        return $mailable ? AppointmentConfirmations::state($student, $accesses) : 'letter';
    }

    /** @return list<Slot> */
    private static function slots(TransitionClass $class): array
    {
        return array_values(ConversationSlot::query()->where('transition_class_id', $class->id)->whereDoesntHave('booking')
            ->where('starts_at', '>', now())->orderBy('starts_at')->get()
            ->map(fn (ConversationSlot $slot): array => [
                'key' => 'fenster-'.$slot->id, ...self::time($slot->starts_at), 'duration' => $slot->duration_minutes,
                'place' => $slot->place, 'released' => $slot->released_at !== null, 'conflicts' => [],
            ])->all());
    }

    /** @return array{date: string, time: string} */
    private static function time(Carbon $at): array
    {
        $local = $at->copy()->setTimezone('Europe/Zurich');

        return ['date' => $local->toDateString(), 'time' => $local->format('H:i')];
    }

    /** @param array{date: string, time: string, duration: int, ...} $entry */
    private static function end(array $entry): string
    {
        return Carbon::parse($entry['date'].' '.$entry['time'], 'Europe/Zurich')->addMinutes($entry['duration'])->format('Y-m-d H:i');
    }

    /**
     * @param  array{date: string, time: string, duration: int, ...}  $a
     * @param  array{date: string, time: string, duration: int, ...}  $b
     */
    private static function overlap(array $a, array $b): bool
    {
        return self::end($b) > $a['date'].' '.$a['time'] && self::end($a) > $b['date'].' '.$b['time'];
    }

    /**
     * @param  list<array{name: string, from: string, until: string}>  $holidays
     * @return list<string>
     */
    private static function dayOff(string $date, array $holidays): array
    {
        foreach ($holidays as $holiday) {
            if ($holiday['from'] <= $date && $date <= $holiday['until']) {
                return ['In den Ferien: '.$holiday['name']];
            }
        }

        return Carbon::parse($date)->isWeekend() ? ['Am Wochenende'] : [];
    }
}
