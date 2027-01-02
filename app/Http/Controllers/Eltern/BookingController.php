<?php

namespace App\Http\Controllers\Eltern;

use App\Http\Controllers\Controller;
use App\Jobs\SendParentMail;
use App\Models\ConversationSlot;
use App\Models\ParentPendingSubmission;
use App\Transition\Parents\Access\LoginWithoutLetter;
use App\Transition\Parents\Access\ParentSession;
use App\Transition\Parents\ParentPortal;
use App\Transition\Parents\Pending\PendingSubmissions;
use App\Transition\Parents\Slots\AppointmentConfirmations;
use App\Transition\Parents\Slots\AppointmentIcs;
use App\Transition\Parents\Slots\AppointmentSight;
use App\Transition\Parents\Slots\ConversationSlots;
use App\Transition\Parents\Slots\ConversationWaivers;
use App\Transition\Process\ConversationAppointments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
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
    public const PROPS = ['portal', 'teachers', 'appointment', 'booking', 'slots', 'change_hours', 'writable', 'waived', 'waiver_pending', 'session'];

    public function show(Request $request): Response
    {
        $access = ParentSession::access($request);
        $student = $access->student;
        $student->load('conversationAppointment');
        // nur ein Termin, den diese Person sehen darf (#1074); sonst dieselbe Seite wie ohne freie Termine
        $appointment = AppointmentSight::of($student, $access->guardian);
        $hidden = AppointmentSight::hidden($student, $access->guardian);
        $at = $appointment?->scheduled_at->copy()->setTimezone('Europe/Zurich');
        $booking = $appointment !== null ? ConversationSlots::bookingOf($student) : null;
        $changeable = $booking !== null && ConversationAppointments::beforeChangeLimit($booking->slot->starts_at);
        $writable = ConversationAppointments::writable($student);
        // wählen nur ohne Termin oder mit eigener, noch änderbarer Buchung
        $canChoose = $writable && ! $hidden && ($appointment === null || $changeable);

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
                // ohne zu nennen, wer verzichtet oder gebucht hat (RO21 c)
                'waiver_lifted' => $appointment !== null && $appointment->waiver_lifted && ! AppointmentSight::limited($appointment, $student),
            ],
            'slots' => $canChoose && ! LoginWithoutLetter::bookingLocked($access) ? ConversationSlots::freeFor($student) : [],
            'change_hours' => ConversationAppointments::changeHours(),
            'writable' => $writable,
            // Verzicht auf einen Termin (#294 L8): nur ja/nein
            'waived' => ConversationWaivers::shownTo($access, $student),
            // ohne Brief gesendet, noch nicht bestätigt (#1046)
            'waiver_pending' => PendingSubmissions::pendingWaiver($access),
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
        $access = ParentSession::access($request);
        DB::transaction(function () use ($appointments, $student, $slot, $data, $access): void {
            // dieselbe Meldung wie bei einem nicht mehr freien Fenster: Der Schutz bleibt unerkannt
            if (LoginWithoutLetter::bookingLocked($access)) {
                throw ValidationException::withMessages(['slot' => ConversationAppointments::UNAVAILABLE]);
            }
            // hebt jeden Verzicht des Kindes auf (#294), auch ohne Brief und samt unbestätigten (#1046)
            $appointments->book($student, $slot, $data['shown'], $access);
        });
        ConversationSlots::notifyParents($student->refresh(), SendParentMail::BOOKED);

        return redirect('/eltern/termin')->with('status', 'Der Termin ist gebucht. Sie erhalten eine Bestätigung per E-Mail.');
    }

    /** Auf einen Gesprächstermin verzichten (#294 L8, Auflage 1132). */
    public function waive(Request $request, ConversationWaivers $waivers): RedirectResponse
    {
        $request->validate(['confirm' => ['accepted']], ['confirm.accepted' => 'Bitte bestätigen Sie den Verzicht.']);
        $access = ParentSession::access($request);
        if (PendingSubmissions::needed($access)) {
            ConversationWaivers::assertPossible($access->student, $access);
            PendingSubmissions::submit($access, ParentPendingSubmission::WAIVER);

            return redirect('/eltern/termin')->with('status', PendingSubmissions::RECEIVED);
        }
        $waivers->waive($access->student, $access);

        return redirect('/eltern/termin')->with('status', 'Sie verzichten auf einen Gesprächstermin. Die Klassenlehrperson sieht dies in ihrer Terminplanung.');
    }

    /** Verzicht zurücknehmen, solange der Termin änderbar ist. */
    public function withdrawWaiver(Request $request): RedirectResponse
    {
        $student = ParentSession::student($request);
        if (! ConversationAppointments::writable($student)) {
            throw ValidationException::withMessages(['waiver' => 'Die Frist ist abgelaufen. Bitte wenden Sie sich an die Klassenlehrperson.']);
        }
        $access = ParentSession::access($request);
        if (PendingSubmissions::needed($access)) {
            // ein eigener, noch nicht bestätigter Verzicht ist sofort weg; nur ein geltender braucht die Bestätigung
            PendingSubmissions::of($access, ParentPendingSubmission::WAIVER)->delete();
            if (ConversationWaivers::shownTo($access, $student)) {
                PendingSubmissions::submit($access, ParentPendingSubmission::WAIVER_WITHDRAWAL);

                return redirect('/eltern/termin')->with('status', PendingSubmissions::RECEIVED);
            }

            return redirect('/eltern/termin')->with('status', 'Der Verzicht ist zurückgenommen.');
        }
        ConversationWaivers::withdraw($student, $access);

        return redirect('/eltern/termin')->with('status', 'Der Verzicht ist zurückgenommen.');
    }

    public function destroy(Request $request, ConversationAppointments $appointments): RedirectResponse
    {
        $student = ParentSession::student($request);
        $cancelled = $appointments->cancelBooking($student, ParentSession::access($request));
        ConversationSlots::notifyParents($student->refresh(), SendParentMail::CANCELLED, $cancelled);

        return redirect('/eltern/termin')->with('status', 'Der Termin ist abgesagt. Bitte wählen Sie einen neuen Termin.');
    }
}
