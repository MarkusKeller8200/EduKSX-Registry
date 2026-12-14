<?php

namespace App\Http\Controllers\Eltern;

use App\Http\Controllers\Controller;
use App\Models\ParentReportItem;
use App\Models\TransitionGuardian;
use App\Transition\Parents\Access\ParentSession;
use App\Transition\Parents\Preinfo\ParentPreinformation;
use App\Transition\Parents\Slots\ConversationSlots;
use App\Transition\Parents\Slots\ConversationWaivers;
use App\Transition\Provisional\ProvisionalPlacements;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Übersicht des Elternzugangs (#224 E1b): Grundgerüst mit dem Vornamen des Kindes und Abschnitten für Angaben (E2),
 * Termin (E4) und Rückmeldung (E5). Nur Angaben aus der Allowlist (Auflage 737): nie AHV, Rückseite, besondere
 * Angaben, ZE1/ZE2, Klasse oder andere Kinder; die provisorische Zuteilung nur mit Freigabe (#294, F1); von der anderen erziehungsberechtigten Person nur «erfasst ja/nein»
 * (Auflage 738). Kind und Zugang kommen aus der Sitzung, nie aus der Adresse.
 */
class OverviewController extends Controller
{
    /** Erlaubte Props der Seite (zusätzlich zu den gemeinsamen Angaben); geprüft im Test */
    public const PROPS = ['child', 'person', 'other_person', 'appointment', 'provisional', 'sections', 'session'];

    public function show(Request $request): Response
    {
        $access = ParentSession::access($request);
        $student = $access->student;
        $other = TransitionGuardian::query()->where('transition_student_id', $student->id)
            ->where('id', '!=', $access->transition_guardian_id)->exists();
        $appointment = $student->conversationAppointment;
        $at = $appointment?->scheduled_at->copy()->setTimezone('Europe/Zurich');

        return Inertia::render('eltern/uebersicht', [
            'child' => ['given_name' => trim($student->given_name)],
            'person' => ['first_name' => $access->guardian->first_name],
            'other_person' => ['recorded' => $other],
            'appointment' => $at !== null ? [
                'date' => $at->toDateString(),
                'time' => $at->format('H:i'),
                'place' => $appointment->place,
            ] : null,
            // Provisorische Zuteilung (#294 L8, Entscheid F1, Auflagen 1110–1112): nur mit Systemschalter UND Freigabe der
            // KLP, nur Abteilung und Stufen, nie nach erfasstem ZE1
            'provisional' => ProvisionalPlacements::forParents($student),
            // Stand je Bereich für «nächster Schritt» (#225–#228); nur eigene Angaben dieses Zugangs
            'sections' => [
                'details' => [
                    'confirmed_on' => $access->personal_data_confirmed_at?->copy()->setTimezone('Europe/Zurich')->toDateString(),
                    'open_reports' => ParentReportItem::query()->where('parent_access_id', $access->id)->where('status', ParentReportItem::OPEN)->count(),
                ],
                'booking' => [
                    'online' => ConversationSlots::bookingOf($student) !== null,
                    'waived' => ConversationWaivers::waived($student),
                    'free_slots' => $appointment === null ? count(ConversationSlots::freeFor($student)) : 0,
                ],
                // nur die eigene Antwort ja/nein, nie die der anderen Person (#228)
                'response' => [
                    'given' => ParentPreinformation::responseOf($access) !== null,
                    'editable' => ParentPreinformation::editable($student),
                ],
            ],
            'session' => ParentSession::remaining($request),
        ]);
    }
}
