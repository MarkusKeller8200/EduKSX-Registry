<?php

namespace App\Http\Controllers\Eltern;

use App\Http\Controllers\Controller;
use App\Support\RegistrySettings;
use App\Transition\GuardianAuthority;
use App\Transition\Parents\Access\ParentOneTimeCode;
use App\Transition\Parents\Access\ParentSession;
use App\Transition\Parents\Reports\ParentReports;
use App\Transition\Parents\Second\PersonInvitations;
use App\Transition\RelationshipType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Zweite erziehungsberechtigte Person einladen (#846, U122). Oben die Seite der einladenden Person (Sitzung des Elternzugangs), unten jene
 * der eingeladenen (Link und Code, keine Anmeldung). Mit ausgeschaltetem Systemschalter gibt es keine der Adressen (404).
 */
class PersonInvitationController extends Controller
{
    /** Eine Meldung für alle Fehler (wie Auflage 735) */
    public const FAILED = 'Das hat nicht geklappt. Der Code passt nicht, oder die Einladung gilt nicht mehr. Bitte prüfen Sie den Code oder fragen Sie die Person, die Sie eingeladen hat.';

    public function store(Request $request, PersonInvitations $invitations): RedirectResponse
    {
        abort_unless(PersonInvitations::enabled(), 404);
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:254'],
            'email_repeat' => ['required', 'same:email'],
        ], [
            'first_name.required' => 'Bitte den Vornamen eintragen.',
            'last_name.required' => 'Bitte den Namen eintragen.',
            'email.required' => 'Bitte die E-Mail-Adresse eintragen.',
            'email.email' => 'Bitte eine gültige E-Mail-Adresse eintragen.',
            'email_repeat.required' => 'Bitte die E-Mail-Adresse nochmals eintragen.',
            'email_repeat.same' => 'Die beiden Adressen sind nicht gleich. Bitte prüfen.',
            '*.max' => 'Die Angabe ist zu lang.',
        ]);
        $invitations->invite(ParentSession::access($request), ['first_name' => trim($data['first_name']), 'last_name' => trim($data['last_name']), 'email' => trim($data['email'])]);

        return back()->with('status', 'Die Einladung ist unterwegs. Bitte geben Sie der Person den Code selbst weiter.');
    }

    public function mailCode(Request $request, PersonInvitations $invitations): RedirectResponse
    {
        abort_unless(PersonInvitations::enabled(), 404);
        $invitations->mailCode(ParentSession::access($request));

        return back()->with('status', 'Der Code ist per E-Mail an Sie unterwegs.');
    }

    public function destroy(Request $request, PersonInvitations $invitations): RedirectResponse
    {
        abort_unless(PersonInvitations::enabled(), 404);
        $invitations->withdraw(ParentSession::access($request));

        return back()->with('status', 'Die Einladung ist zurückgezogen. Link und Code gelten nicht mehr.');
    }

    /** Seite aus der E-Mail: Das Token liest sie aus dem Fragment, keine Angaben zu Personen. */
    public function show(): Response
    {
        abort_unless(PersonInvitations::enabled(), 404);

        return Inertia::render('eltern/einladung', ['contact' => RegistrySettings::contact()]);
    }

    public function verify(Request $request, PersonInvitations $invitations): RedirectResponse
    {
        abort_unless(PersonInvitations::enabled(), 404);
        $data = $request->validate(['token' => ['required', 'string', 'max:100'], 'code' => ['required', 'string', 'max:30']],
            ['code.required' => 'Bitte geben Sie den Code ein.', 'token.required' => 'Bitte öffnen Sie nochmals den Link aus der E-Mail.']);
        $code = ParentOneTimeCode::normalize((string) $data['code']);
        if ($code === null) {
            throw ValidationException::withMessages(['code' => 'Bitte prüfen Sie den Code. Er hat 8 Zeichen, zum Beispiel ABCD EFGH.']);
        }
        $invitation = $invitations->verify((string) $data['token'], $code);
        if ($invitation === null) {
            throw ValidationException::withMessages(['code' => self::FAILED]);
        }
        PersonInvitations::begin($request, $invitation);

        return redirect('/eltern/einladung/angaben');
    }

    public function form(Request $request): Response|RedirectResponse
    {
        abort_unless(PersonInvitations::enabled(), 404);
        $invitation = PersonInvitations::ofSession($request);
        if ($invitation === null) {
            return redirect('/eltern/einladung');
        }

        return Inertia::render('eltern/einladung-angaben', [
            // nur, was zur eingeladenen Person selbst eingegeben wurde; nichts zum Kind oder zur einladenden Person
            'person' => $invitation->person,
            'relationships' => RelationshipType::parentOptions(),
            'authorities' => GuardianAuthority::options(),
            'minutes' => PersonInvitations::SESSION_MINUTES,
        ]);
    }

    public function submit(Request $request, PersonInvitations $invitations, ParentReports $reports): RedirectResponse
    {
        abort_unless(PersonInvitations::enabled(), 404);
        $invitation = PersonInvitations::ofSession($request);
        if ($invitation === null) {
            return redirect('/eltern/einladung')->withErrors(['code' => 'Die Zeit ist abgelaufen, oder die Einladung gilt nicht mehr. Bitte öffnen Sie nochmals den Link aus der E-Mail.']);
        }
        $data = $request->validate(array_fill_keys(array_keys(ParentReports::INVITED_FIELDS), ['nullable', 'string', 'max:300']));
        $invitations->submit($invitation, array_map(fn (mixed $value): string => trim((string) $value), $data), $reports);
        PersonInvitations::end($request);

        return redirect('/eltern/einladung')->with('status', 'Vielen Dank. Ihre Angaben sind bei der Schule. Sie prüft sie und meldet sich bei Ihnen. Sie können diese Seite schliessen.');
    }
}
