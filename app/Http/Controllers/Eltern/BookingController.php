<?php

namespace App\Http\Controllers\Eltern;

use App\Http\Controllers\Controller;
use App\Jobs\SendParentMail;
use App\Models\ConversationSlot;
use App\Transition\Parents\Access\LoginWithoutLetter;
use App\Transition\Parents\Access\ParentSession;
use App\Transition\Parents\ParentPortal;
use App\Transition\Parents\Slots\AppointmentConfirmations;
use App\Transition\Parents\Slots\AppointmentIcs;
use App\Transition\Parents\Slots\ConversationSlots;
use App\Transition\Parents\Slots\ConversationWaivers;
use App\Transition\Process\ConversationAppointments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Gesprächstermin im Elternzugang (#227, Paket E4): eigener Termin, freie Fenster der eigenen Klasse, buchen, umbuchen
 * und absagen bis 48 Stunden vorher (O11). Nur freie Fenster ohne Bezug zu anderen Kindern (Auflage 748), Kind und
 * Zugang nur aus der Sitzung; ein Fenster einer anderen Klasse ergibt 404.
 */
class BookingController extends Controller
{
    /** Erlaubte Props der Seite (zusätzlich zu den gemeinsamen Angaben); geprüft im Test */
    public const PROPS = ['portal', 'teachers', 'appointment', 'booking', 'slots', 'change_hours', 'writable', 'waived', 'session'];

    public function show(Request $request): Response
    {
        $access = ParentSession::access($request);
        $student = $access->student;
        $student->load('conversationAppointment');
        $appointment = $student->conversationAppointment;
        $at = $appointment?->scheduled_at->copy()->setTimezone('Europe/Zurich');
        $booking = ConversationSlots::bookingOf($student);
        $changeable = $booking !== null && ConversationAppointments::beforeChangeLimit($booking->slot->starts_at);
        $writable = ConversationAppointments::writable($student);
        // wählen nur ohne Termin oder mit eigener, noch änderbarer Buchung
        $canChoose = $writable && ($appointment === null || $changeable);

        return Inertia::render('eltern/termin', [
            'portal' => ParentPortal::header($access),
            'teachers' => ParentPortal::teachers($access),
            'appointment' => $at !== null ? [
                'date' => $at->toDateString(),
                'time' => $at->format('H:i'),
                'place' => ParentPortal::place($student, $appointment->place),
                // nur eine eingetragene Dauer oder die des gebuchten Fensters, nie die Vorgabe
                'duration' => $appointment->duration_minutes ?? $booking?->slot->duration_minutes,
                'past' => $at->isPast(),
            ] : null,
            'booking' => [
                'online' => $booking !== null,
                'changeable' => $writable && $changeable,
            ],
            'slots' => $canChoose ? ConversationSlots::freeFor($student) : [],
            'change_hours' => ConversationAppointments::changeHours(),
            'writable' => $writable,
            // Verzicht auf einen Termin (#294 L8): nur ja/nein
            'waived' => ConversationWaivers::waived($student),
            'session' => ParentSession::remaining($request),
        ]);
    }

    /**
     * Eigener Termin als Kalenderdatei (#839, Auflage 2211), wie in der Bestätigung per E-Mail: gleiche UID, damit im Kalender ein
     * Eintrag bleibt. Ohne Brief (#745) mit neutralem Titel.
     */
    public function calendar(Request $request): HttpResponse
    {
        $access = ParentSession::access($request);
        $neutral = LoginWithoutLetter::applies($access);
        $ics = AppointmentConfirmations::ics($access, neutral: $neutral);
        abort_if($ics === null, 404);

        return response($ics, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.($neutral ? AppointmentIcs::NEUTRAL_FILENAME : AppointmentIcs::FILENAME).'"',
        ]);
    }

    public function store(Request $request, ConversationAppointments $appointments): RedirectResponse
    {
        $student = ParentSession::student($request);
        // `shown`: die angezeigte Zeit, damit niemand zu einer anderen eingetragen wird (#688)
        $data = $request->validate([
            'slot' => ['required', 'uuid'],
            'shown' => ['required', 'string', 'max:30'],
        ], ['shown.*' => ConversationAppointments::MOVED]);
        /** @var ConversationSlot|null $slot */
        $slot = ConversationSlot::query()->whereKey($data['slot'])->where('transition_class_id', $student->transition_class_id)->first();
        abort_if($slot === null, 404);
        $appointments->book($student, $slot, $data['shown']);
        // eine Buchung hebt einen Verzicht auf (#294)
        ConversationWaivers::withdraw($student, ParentSession::access($request));
        ConversationSlots::notifyParents($student->refresh(), SendParentMail::BOOKED);

        return redirect('/eltern/termin')->with('status', 'Der Termin ist gebucht. Sie erhalten eine Bestätigung per E-Mail.');
    }

    /** Auf einen Gesprächstermin verzichten (#294 L8, Auflage 1132). */
    public function waive(Request $request, ConversationWaivers $waivers): RedirectResponse
    {
        $request->validate(['confirm' => ['accepted']], ['confirm.accepted' => 'Bitte bestätigen Sie den Verzicht.']);
        $waivers->waive(ParentSession::student($request), ParentSession::access($request));

        return redirect('/eltern/termin')->with('status', 'Sie verzichten auf einen Gesprächstermin. Die Klassenlehrperson sieht dies in ihrer Terminplanung.');
    }

    /** Verzicht zurücknehmen, solange der Termin änderbar ist. */
    public function withdrawWaiver(Request $request): RedirectResponse
    {
        $student = ParentSession::student($request);
        if (! ConversationAppointments::writable($student)) {
            throw ValidationException::withMessages(['waiver' => 'Die Frist ist abgelaufen. Bitte wenden Sie sich an die Klassenlehrperson.']);
        }
        ConversationWaivers::withdraw($student, ParentSession::access($request));

        return redirect('/eltern/termin')->with('status', 'Der Verzicht ist zurückgenommen.');
    }

    public function destroy(Request $request, ConversationAppointments $appointments): RedirectResponse
    {
        $student = ParentSession::student($request);
        $appointments->cancelBooking($student);
        ConversationSlots::notifyParents($student->refresh(), SendParentMail::CANCELLED);

        return redirect('/eltern/termin')->with('status', 'Der Termin ist abgesagt. Bitte wählen Sie einen neuen Termin.');
    }
}
