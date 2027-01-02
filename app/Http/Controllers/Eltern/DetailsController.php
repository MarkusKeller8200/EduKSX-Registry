<?php

namespace App\Http\Controllers\Eltern;

use App\Http\Controllers\Controller;
use App\Models\ParentReportItem;
use App\Models\TransitionGuardian;
use App\Support\CodeNames;
use App\Transition\GuardianAuthority;
use App\Transition\Parents\Access\ParentSession;
use App\Transition\Parents\Details\DetailFields;
use App\Transition\Parents\Details\DetailPage;
use App\Transition\Parents\Details\DetailRights;
use App\Transition\Parents\ImageConsent;
use App\Transition\Parents\ParentPortal;
use App\Transition\Parents\Pending\PendingSubmissions;
use App\Transition\Parents\Reports\ParentReports;
use App\Transition\Parents\Second\PersonInvitations;
use App\Transition\RelationshipType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Angaben im Elternzugang (#225, #841, U121): die Felder der Vorlage V8 in Bereichen, je nach Berechtigung der Person (DetailRights),
 * nie AHV-Nummer, Rückseite, besondere Angaben und Abteilung (Auflage 737). «Angaben stimmen» speichert nur den Zeitpunkt;
 * Korrekturen und eine zweite Person gehen als Meldung an das Sekretariat (ParentReports). Kind und Zugang nur aus der Sitzung.
 */
class DetailsController extends Controller
{
    /** Erlaubte Props der Seite (zusätzlich zu den gemeinsamen Angaben); geprüft im Test */
    public const PROPS = ['portal', 'areas', 'decided', 'other_person', 'sharing', 'confirmed_on', 'can_report_second', 'invitation', 'relationships', 'authorities', 'read_only', 'suggestions', 'birth_month', 'images', 'office', 'session', 'limited'];

    public function show(Request $request): Response
    {
        $access = ParentSession::access($request);
        $rights = new DetailRights($access);
        $page = new DetailPage($access, $rights);
        $limited = $rights->limited;
        $readOnly = $rights->readOnly;
        $other = $readOnly ? null : TransitionGuardian::query()->where('transition_student_id', $access->transition_student_id)
            ->where('id', '!=', $access->transition_guardian_id)->first();

        return Inertia::render('eltern/angaben', [
            'portal' => ParentPortal::header($access),
            'areas' => $page->areas(),
            // entschiedene Meldungen: nur Feld und Stand, der Wert ist gelöscht
            'decided' => array_values(array_map(fn (array $r): array => ['id' => $r['id'], 'label' => $r['label'], 'status' => $r['status']],
                array_filter($page->reports, fn (array $r): bool => $r['status'] !== ParentReportItem::OPEN))),
            'other_person' => $readOnly ? null : self::other($rights, $other),
            'sharing' => $readOnly ? null : $access->contact_shared_at !== null,
            'confirmed_on' => $access->personal_data_confirmed_at?->copy()->setTimezone('Europe/Zurich')->toDateString(),
            // mit Schalter lädt die Person die zweite ein (#846), sonst meldet sie sie selbst
            'invitation' => $limited || $readOnly || $other !== null || ! PersonInvitations::enabled() ? null : PersonInvitations::stateFor($access),
            'can_report_second' => ! PersonInvitations::enabled() && ! $limited && ! $readOnly && $other === null && ParentReports::canReportSecond($access->student),
            'relationships' => RelationshipType::parentOptions(),
            'authorities' => GuardianAuthority::options(),
            'read_only' => $readOnly,
            'suggestions' => ['country' => CodeNames::countries(), 'language' => CodeNames::languages()],
            // Kalender: Mitte des Jahrgangs, der auf dieses Schuljahr in die Sekundarschule kommt (August bis Juli, zwölfjährig)
            'birth_month' => ($access->student->round->school_year_start - 12).'-01',
            // Bildverwendung (#878): nur die eigenen Antworten
            'images' => $readOnly ? null : [
                // Angabe aus der Gemeindeliste, solange die Person nicht selbst geantwortet hat
                'recorded' => $access->guardian->image_answered_at !== null ? null : ($access->student->details->personal['image_use'] ?? null),
                'recording' => $access->guardian->image_answered_at === null ? null : $access->guardian->image_recording,
                'sharing' => $access->guardian->image_answered_at === null ? null : $access->guardian->image_sharing,
                'answered_on' => $access->guardian->image_answered_at?->copy()->setTimezone('Europe/Zurich')->toDateString(),
            ],
            'office' => DetailPage::office(),
            'session' => ParentSession::remaining($request),
            'limited' => $limited,
        ]);
    }

    /**
     * Andere Person: erfasst ja/nein, Name und E-Mail-Adresse nur nach DetailRights (Auflagen 738, 2216). Fehlen sie, bleibt offen warum.
     *
     * @return array{recorded: bool, name: string|null, email: string|null}
     */
    private static function other(DetailRights $rights, ?TransitionGuardian $other): array
    {
        $visible = $other !== null && $rights->otherVisible($other);

        return [
            'recorded' => $other !== null,
            'name' => $visible ? trim(($other->first_name ?? '').' '.$other->last_name) : null,
            'email' => $visible ? $other->email : null,
        ];
    }

    /** Einen Bereich oder alle gezeigten Angaben bestätigen. */
    public function confirm(Request $request, ParentReports $reports): RedirectResponse
    {
        $area = $request->validate(['area' => ['nullable', 'string', Rule::in(array_keys(DetailFields::AREAS))]])['area'] ?? null;
        $access = ParentSession::access($request);
        $areas = DetailPage::confirmable(new DetailRights($access));
        abort_if($area !== null && ! in_array($area, $areas, true), 404);
        $reports->confirm($access, $area === null ? $areas : [$area], $area === null);
        if (PendingSubmissions::needed($access)) {
            return back()->with('status', PendingSubmissions::RECEIVED);
        }

        return back()->with('status', $area === null
            ? 'Vielen Dank. Sie haben bestätigt, dass die Angaben stimmen.'
            : '«'.DetailFields::AREAS[$area].'» ist geprüft.');
    }

    public function report(Request $request, ParentReports $reports): RedirectResponse
    {
        $data = $request->validate([
            'target' => ['required', Rule::in([ParentReports::STUDENT, ParentReports::GUARDIAN])],
            'values' => ['required', 'array', 'max:40'],
            'values.*' => ['nullable', 'string', 'max:300'],
        ], ['values.required' => 'Bitte mindestens eine Angabe eintragen.', 'values.*.max' => 'Die Angabe ist zu lang (höchstens 300 Zeichen).']);
        $values = [];
        foreach ($data['values'] as $field => $value) {
            $values[(string) $field] = (string) $value;
        }
        $count = $reports->report(ParentSession::access($request), $data['target'], $values);

        return back()->with('status', $count === 1 ? 'Ihre Meldung ist eingegangen. Die Schule prüft sie.' : 'Ihre Meldungen sind eingegangen. Die Schule prüft sie.');
    }

    /** Eigene Adresse für das Kind vorschlagen, wenn dort keine erfasst ist (#874). */
    public function adoptAddress(Request $request, ParentReports $reports): RedirectResponse
    {
        $reports->adoptAddress(ParentSession::access($request));

        return back()->with('status', 'Ihre Meldungen sind eingegangen. Die Schule prüft sie.');
    }

    /** Eigenen Namen und eigene E-Mail-Adresse der anderen Person zeigen (Auflage 2216). */
    public function share(Request $request, ParentReports $reports): RedirectResponse
    {
        $share = (bool) $request->validate(['share' => ['required', 'boolean']])['share'];
        $access = ParentSession::access($request);
        $reports->share($access, $share);

        return back()->with('status', $share
            ? (PendingSubmissions::needed($access) ? PendingSubmissions::RECEIVED : 'Die andere erziehungsberechtigte Person darf Ihren Namen und Ihre E-Mail-Adresse sehen.')
            : 'Ihre Freigabe ist aufgehoben.');
    }

    /** Bildverwendung beantworten oder ändern (#878, Auflage 2235); gilt sofort, ohne Prüfung durch das Sekretariat; ohne Brief gilt nur ein Nein sofort (#1046). */
    public function images(Request $request): RedirectResponse
    {
        $answers = $request->validate([
            'recording' => ['required', 'boolean'],
            'sharing' => ['required', 'boolean'],
        ], ['required' => 'Bitte Ja oder Nein wählen.']);
        $access = ParentSession::access($request);
        ParentReports::assertOpen($access);
        ImageConsent::answer($access, (bool) $answers['recording'], (bool) $answers['sharing']);

        return back()->with('status', ! PendingSubmissions::needed($access) || (! $answers['recording'] && ! $answers['sharing'])
            ? 'Ihre Antworten zur Bildverwendung sind gespeichert.'
            : 'Ihre Antworten sind eingegangen. Ein Nein gilt sofort. Ein Ja gilt erst, wenn die Schule es mit Ihnen persönlich oder am Telefon bestätigt hat.');
    }

    /** Zweite Person melden; mit der Einladung (#846) gibt es diesen Weg nicht. */
    public function second(Request $request, ParentReports $reports): RedirectResponse
    {
        abort_if(PersonInvitations::enabled(), 404);
        $data = $request->validate([
            'last_name' => ['nullable', 'string', 'max:300'],
            'first_name' => ['nullable', 'string', 'max:300'],
            'authority' => ['nullable', 'string', 'max:20'],
            'relationship_type' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'string', 'max:300'],
            'mobile_phone' => ['nullable', 'string', 'max:300'],
        ]);
        $reports->reportSecondGuardian(ParentSession::access($request), $data);

        return back()->with('status', 'Ihre Angaben zur zweiten Person sind eingegangen. Die Schule prüft sie.');
    }
}
