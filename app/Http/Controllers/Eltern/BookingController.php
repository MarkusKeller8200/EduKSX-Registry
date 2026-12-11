<?php

namespace App\Http\Controllers\Eltern;

use App\Http\Controllers\Controller;
use App\Jobs\SendParentMail;
use App\Models\ConversationSlot;
use App\Transition\Parents\Access\ParentSession;
use App\Transition\Parents\Slots\ConversationSlots;
use App\Transition\Process\ConversationAppointments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
    public const PROPS = ['appointment', 'booking', 'slots', 'change_hours', 'writable', 'session'];

    public function show(Request $request): Response
    {
        $student = ParentSession::student($request);
        $student->load('conversationAppointment');
        $appointment = $student->conversationAppointment;
        $at = $appointment?->scheduled_at->copy()->setTimezone('Europe/Zurich');
        $booking = ConversationSlots::bookingOf($student);
        $changeable = $booking !== null && ConversationAppointments::beforeChangeLimit($booking->slot->starts_at);
        $writable = ConversationAppointments::writable($student);
        // wählen nur ohne Termin oder mit eigener, noch änderbarer Buchung
        $canChoose = $writable && ($appointment === null || $changeable);

        return Inertia::render('eltern/termin', [
            'appointment' => $at !== null ? [
                'date' => $at->toDateString(),
                'time' => $at->format('H:i'),
                'place' => $appointment?->place,
                'duration' => $booking?->slot->duration_minutes,
            ] : null,
            'booking' => [
                'online' => $booking !== null,
                'changeable' => $writable && $changeable,
            ],
            'slots' => $canChoose ? ConversationSlots::freeFor($student) : [],
            'change_hours' => ConversationAppointments::changeHours(),
            'writable' => $writable,
            'session' => ParentSession::remaining($request),
        ]);
    }

    public function store(Request $request, ConversationAppointments $appointments): RedirectResponse
    {
        $student = ParentSession::student($request);
        $id = $request->validate(['slot' => ['required', 'uuid']])['slot'];
        /** @var ConversationSlot|null $slot */
        $slot = ConversationSlot::query()->whereKey($id)->where('transition_class_id', $student->transition_class_id)->first();
        abort_if($slot === null, 404);
        $appointments->book($student, $slot);
        ConversationSlots::notifyParents($student->refresh(), SendParentMail::BOOKED);

        return redirect('/eltern/termin')->with('status', 'Der Termin ist gebucht. Sie erhalten eine Bestätigung per E-Mail.');
    }

    public function destroy(Request $request, ConversationAppointments $appointments): RedirectResponse
    {
        $student = ParentSession::student($request);
        $appointments->cancelBooking($student);
        ConversationSlots::notifyParents($student->refresh(), SendParentMail::CANCELLED);

        return redirect('/eltern/termin')->with('status', 'Der Termin ist abgesagt. Bitte wählen Sie einen neuen Termin.');
    }
}
