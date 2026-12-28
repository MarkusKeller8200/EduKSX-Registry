<?php

namespace App\Http\Controllers\Eltern;

use App\Http\Controllers\Controller;
use App\Models\ParentReportItem;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Support\RegistrySettings;
use App\Transition\Parents\Access\ParentSession;
use App\Transition\Parents\Preinfo\ParentPreinformation;
use App\Transition\Parents\Slots\ConversationSlots;
use App\Transition\Parents\Slots\ConversationWaivers;
use App\Transition\Parents\Wishes\ParentWishes;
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
    public const PROPS = ['child', 'person', 'other_person', 'appointment', 'preliminary_talk', 'provisional', 'sections', 'dates', 'session'];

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
            // Standortgespräch (#744, U103): nur das Datum, nur mit Freigabe der KLP und bis zum Tag des Gesprächs
            'preliminary_talk' => self::preliminaryTalk($student),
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
                // Einteilungsgesuch (#746): nur die eigenen Gesuche dieser Person; null ohne Systemschalter
                'wishes' => RegistrySettings::parentWishes() ? [
                    'count' => ParentWishes::visible($access)->count(),
                    'open' => ParentWishes::open($student),
                ] : null,
            ],
            'dates' => self::dates($student->round),
            'session' => ParentSession::remaining($request),
        ]);
    }

    private static function preliminaryTalk(TransitionStudent $student): ?string
    {
        $form = $student->form;
        $date = $form?->preliminary_talk_planned_on?->toDateString();

        return $form?->preliminary_talk_shared_at !== null && $date >= now()->toDateString() ? $date : null;
    }

    /**
     * Termine des Terminplans, die Eltern betreffen: gleich für alle Kinder der Einschulung, keine Angaben zum Kind.
     *
     * @return list<array{label: string, from: string, to: string|null, note: string|null}>
     */
    private static function dates(TransitionRound $round): array
    {
        $dates = [
            ['Infoveranstaltung', $round->info_event_on, null, null],
            ['Einteilungsgesuche bis', $round->placement_requests_due_on, null, RegistrySettings::parentWishes()
                ? 'Wünsche zur Einteilung, zum Beispiel zum Schulhaus, geben Sie bis dann hier unter «Einteilungsgesuch» ein. Sie können sie auch der Klassenlehrperson im Gespräch melden.'
                : 'Wünsche zur Einteilung, zum Beispiel zum Schulhaus, melden Sie bis dann der Klassenlehrperson. Sie leitet sie an die Sekundarschule weiter.'],
            ['Übertrittsgespräche', $round->transfer_talks_from_on, $round->transfer_talks_to_on, null],
            ['Unterschrift der Eltern bis', $round->signatures_due_on, null, null],
        ];

        return array_values(array_map(
            fn (array $d): array => ['label' => $d[0], 'from' => $d[1]->toDateString(), 'to' => $d[2]?->toDateString(), 'note' => $d[3]],
            array_filter($dates, fn (array $d): bool => $d[1] !== null),
        ));
    }
}
