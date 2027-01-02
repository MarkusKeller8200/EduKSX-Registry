<?php

namespace App\Http\Controllers\Eltern;

use App\Http\Controllers\Controller;
use App\Models\ParentReportItem;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Support\RegistrySettings;
use App\Transition\Parents\Access\LoginWithoutLetter;
use App\Transition\Parents\Access\ParentSession;
use App\Transition\Parents\Details\DetailRights;
use App\Transition\Parents\ParentDates;
use App\Transition\Parents\ParentPortal;
use App\Transition\Parents\Preinfo\ParentPreinformation;
use App\Transition\Parents\Reports\ParentReports;
use App\Transition\Parents\Slots\AppointmentSight;
use App\Transition\Parents\Slots\ConversationSlots;
use App\Transition\Parents\Slots\ConversationWaivers;
use App\Transition\Parents\Wishes\ParentWishes;
use App\Transition\Provisional\ProvisionalPlacements;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Übersicht des Elternzugangs (#224 E1b, #838): nächster Schritt, Stand von Angaben (E2), Termin (E4) und Rückmeldung (E5),
 * wichtige Termine und Kontakt. Nur Angaben aus der Allowlist (Auflage 737): nie AHV, Rückseite, besondere
 * Angaben, ZE1/ZE2, Klasse oder andere Kinder; die provisorische Zuteilung nur mit Freigabe (#294, F1); von der anderen erziehungsberechtigten Person nur «erfasst ja/nein»
 * (Auflage 738). Kind und Zugang kommen aus der Sitzung, nie aus der Adresse.
 */
class OverviewController extends Controller
{
    /** Erlaubte Props der Seite (zusätzlich zu den gemeinsamen Angaben); geprüft im Test */
    public const PROPS = ['portal', 'teachers', 'person', 'other_person', 'appointment', 'preliminary_talk', 'provisional', 'sections', 'read_only', 'dates', 'session'];

    public function show(Request $request): Response
    {
        $access = ParentSession::access($request);
        $student = $access->student;
        // nur informationsberechtigt (#877): keine eigenen Schritte, kein Termin
        $readOnly = ! $access->guardian->parental();
        $wishes = ! $readOnly && RegistrySettings::parentWishes();
        $other = TransitionGuardian::query()->where('transition_student_id', $student->id)
            ->where('id', '!=', $access->transition_guardian_id)->exists();
        $rights = new DetailRights($access);
        $appointment = $readOnly ? null : AppointmentSight::of($student, $access->guardian);
        $at = $appointment?->scheduled_at->copy()->setTimezone('Europe/Zurich');

        return Inertia::render('eltern/uebersicht', [
            'portal' => ParentPortal::header($access),
            'teachers' => ParentPortal::teachers($access),
            'person' => ['first_name' => $access->guardian->first_name],
            'other_person' => $readOnly ? null : ['recorded' => $other],
            'appointment' => $at !== null ? [
                'date' => $at->toDateString(),
                'time' => $at->format('H:i'),
                'place' => ParentPortal::place($student, $appointment->place),
                'past' => $at->isPast(),
            ] : null,
            // Standortgespräch (#744, U103): nur das Datum, nur mit Freigabe der KLP und bis zum Tag des Gesprächs
            'preliminary_talk' => $readOnly ? null : self::preliminaryTalk($student, $access->guardian),
            // Provisorische Zuteilung (#294 L8, Entscheid F1, Auflagen 1110–1112): nur mit Systemschalter UND Freigabe der
            // KLP, nur Abteilung und Stufen, nie nach erfasstem ZE1
            'provisional' => ProvisionalPlacements::forParents($student),
            // Stand je Bereich für «nächster Schritt» (#225–#228); nur eigene Angaben dieses Zugangs
            'sections' => [
                'details' => [
                    'confirmed_on' => $access->personal_data_confirmed_at?->copy()->setTimezone('Europe/Zurich')->toDateString(),
                    // nur Meldungen zu Angaben, die die Person noch sieht (#841, Auflage 2214), nie bei nur Informationsberechtigten (#943)
                    'open_reports' => $readOnly ? 0 : ParentReportItem::query()->where('parent_access_id', $access->id)->where('status', ParentReportItem::OPEN)->get(['id', 'target', 'field'])
                        ->filter(fn (ParentReportItem $i): bool => $i->target === ParentReports::SECOND_GUARDIAN || $rights->shows($i->target, $i->field))->count(),
                ],
                'booking' => $readOnly ? null : [
                    'online' => $appointment !== null && ConversationSlots::bookingOf($student) !== null,
                    'waived' => ConversationWaivers::shownTo($access, $student),
                    'free_slots' => $student->conversationAppointment === null && ! LoginWithoutLetter::bookingLocked($access) ? count(ConversationSlots::freeFor($student)) : 0,
                ],
                // nur die eigene Antwort ja/nein, nie die der anderen Person (#228)
                'response' => $readOnly ? null : [
                    'given' => ParentPreinformation::stateOf($access)['response'] !== null,
                    'editable' => ParentPreinformation::editable($access),
                ],
                // Einteilungsgesuch (#746): nur die eigenen Gesuche dieser Person; null ohne Systemschalter
                'wishes' => $wishes ? [
                    'count' => ParentWishes::visible($access)->count() + ParentWishes::pending($access)->count(),
                    'open' => ParentWishes::open($student),
                ] : null,
            ],
            'read_only' => $readOnly,
            // die Hinweise zu den Terminen fordern zum Melden auf: nicht für nur Informationsberechtigte
            'dates' => array_map(fn (array $date): array => $readOnly ? ['note' => null] + $date : $date, self::dates($student->round, $wishes)),
            'session' => ParentSession::remaining($request),
        ]);
    }

    private static function preliminaryTalk(TransitionStudent $student, TransitionGuardian $guardian): ?string
    {
        $form = $student->form;
        // geschützte Kontaktangaben (#1080): nur die Person, mit der es vereinbart ist
        if ($form === null || ! AppointmentSight::seesTalk($form, $guardian, $student)) {
            return null;
        }
        $date = $form->preliminary_talk_planned_on?->toDateString();

        return $form->preliminary_talk_shared_at !== null && $date >= now()->toDateString() ? $date : null;
    }

    /**
     * Termine des Terminplans, die Eltern betreffen: gleich für alle Kinder der Einschulung, keine Angaben zum Kind.
     *
     * @return list<array{label: string, from: string, to: string|null, place: string|null, note: string|null}>
     */
    private static function dates(TransitionRound $round, bool $wishes): array
    {
        return array_map(fn (array $d): array => ['label' => $d['label'], 'from' => $d['from'], 'to' => $d['to'],
            'place' => $d['place'], 'note' => $d['key'] === 'placement_requests_due_on' ? self::wishNote($wishes) : null], ParentDates::of($round));
    }

    /** Hinweis zum Termin für Einteilungswünsche, auch für «Ansicht der Eltern» (#913) */
    public static function wishNote(bool $wishes): string
    {
        return $wishes
            ? 'Wünsche zur Einteilung, zum Beispiel zum Schulhaus, geben Sie bis dann hier unter «Einteilungsgesuch» ein. Sie können sie auch der Klassenlehrperson im Gespräch melden.'
            : 'Wünsche zur Einteilung, zum Beispiel zum Schulhaus, melden Sie bis dann der Klassenlehrperson. Sie leitet sie an die Sekundarschule weiter.';
    }
}
