<?php

namespace App\Http\Controllers\Verwaltung;

use App\Auth\TwoFactor;
use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureRecentTwoFactor;
use App\Models\MunicipalityDelivery;
use App\Models\SendingMunicipality;
use App\Models\TransitionRound;
use App\Models\User;
use App\Transition\Delivery\InvitationText;
use App\Transition\Delivery\MunicipalityDeliveries;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

/**
 * Einladung der Schulverwaltungen der Primarschulgemeinden (#111, Schritt 2 des Assistenten #110): einladen (legt bei
 * Bedarf ein Konto primary_office an), erinnern, Frist ändern. Recht primary_offices.invite. Einladen nur mit
 * frischem zweitem Faktor (Route, AD8, Auflage 252), Erinnern nur vor der ersten Anmeldung (Passwortlink), Frist ohne (#590).
 */
class DeliveryController extends Controller
{
    public function __construct(private readonly MunicipalityDeliveries $deliveries) {}

    public function invite(Request $request, TransitionRound $round, SendingMunicipality $municipality): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'due_on' => ['required', 'date_format:Y-m-d'],
            // bearbeiteter Einladungstext (#157); fehlt er, gilt der feste Text wie bisher
            'subject' => ['nullable', 'required_with:message', 'string', 'max:'.InvitationText::MAX_SUBJECT],
            'message' => ['nullable', 'required_with:subject', 'string', 'max:'.InvitationText::MAX_TEXT],
        ], [
            'name.required' => 'Bitte den Namen angeben.',
            'email.required' => 'Bitte die E-Mail-Adresse angeben.',
            'email.email' => 'Bitte eine gültige E-Mail-Adresse angeben.',
            'due_on.required' => 'Bitte eine Frist angeben.',
            'subject.required_with' => 'Bitte einen Betreff angeben.',
            'subject.max' => 'Der Betreff ist zu lang (höchstens '.InvitationText::MAX_SUBJECT.' Zeichen).',
            'message.required_with' => 'Bitte einen Text angeben.',
            'message.max' => 'Der Text ist zu lang (höchstens '.InvitationText::MAX_TEXT.' Zeichen).',
        ]);
        $subject = isset($data['subject']) ? trim((string) $data['subject']) : null;
        $message = isset($data['message']) ? trim((string) $data['message']) : null;
        $this->deliveries->invite(
            $this->actor($request), $round, $municipality, trim((string) $data['name']), (string) $data['email'],
            Carbon::parse((string) $data['due_on']), $subject !== '' ? $subject : null, $message !== '' ? $message : null,
        );

        return back()->with('status', 'Einladung an die Schulverwaltung von '.$municipality->name.' versendet.');
    }

    public function remind(Request $request, MunicipalityDelivery $delivery): RedirectResponse|Response
    {
        // Vor der ersten Anmeldung enthält die Erinnerung einen neuen Passwortlink: wie eine Einladung (Auflage 1602)
        $user = $delivery->invitedUser;
        if ($user instanceof User && $user->last_login_on === null && ! TwoFactor::isFresh($request, TwoFactor::minutes())) {
            return EnsureRecentTwoFactor::stepUp($request);
        }
        $this->deliveries->remind($this->actor($request), $delivery);

        return back()->with('status', 'Erinnerung an die Schulverwaltung von '.$delivery->municipality->name.' versendet.');
    }

    public function due(Request $request, MunicipalityDelivery $delivery): RedirectResponse
    {
        $data = $request->validate(['due_on' => ['required', 'date_format:Y-m-d']], ['due_on.required' => 'Bitte eine Frist angeben.']);
        $this->deliveries->changeDue($this->actor($request), $delivery, Carbon::parse((string) $data['due_on']));

        return back()->with('status', 'Frist für '.$delivery->municipality->name.' geändert.');
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }
}
