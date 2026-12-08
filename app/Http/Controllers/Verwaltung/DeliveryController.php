<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Models\MunicipalityDelivery;
use App\Models\SendingMunicipality;
use App\Models\TransitionRound;
use App\Models\User;
use App\Transition\Delivery\MunicipalityDeliveries;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Einladung der Schulverwaltungen der Primarschulgemeinden (#111, Schritt 2 des Assistenten #110): einladen (legt bei
 * Bedarf ein Konto primary_office an), erinnern, Frist ändern. Recht primary_offices.invite und frischer zweiter
 * Faktor an der Route (Kontoänderung, AD8, Auflage 252).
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
        ], [
            'name.required' => 'Bitte den Namen angeben.',
            'email.required' => 'Bitte die E-Mail-Adresse angeben.',
            'email.email' => 'Bitte eine gültige E-Mail-Adresse angeben.',
            'due_on.required' => 'Bitte eine Frist angeben.',
        ]);
        $this->deliveries->invite($this->actor($request), $round, $municipality, trim((string) $data['name']), (string) $data['email'], Carbon::parse((string) $data['due_on']));

        return back()->with('status', 'Einladung an die Schulverwaltung von '.$municipality->name.' versendet.');
    }

    public function remind(Request $request, MunicipalityDelivery $delivery): RedirectResponse
    {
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
