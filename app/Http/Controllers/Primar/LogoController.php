<?php

namespace App\Http\Controllers\Primar;

use App\Documents\LogoPurpose;
use App\Http\Controllers\Concerns\HandlesLogos;
use App\Http\Controllers\Controller;
use App\Models\SendingMunicipality;
use App\Models\SendingMunicipalityLogo;
use App\Models\User;
use App\Transition\Delivery\MunicipalityDeliveries;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Logos der eigenen Schulgemeinde (#812): ansehen alle der Gemeinde, ändern nur Primar-Admin mit frischem zweitem Faktor
 * (Route), wie die Mail-Signatur (#315). Die Gemeinde kommt immer aus dem eigenen Konto, nie aus der Anfrage (Auflage 432).
 */
class LogoController extends Controller
{
    use HandlesLogos;

    public function show(Request $request, LogoPurpose $purpose): Response
    {
        return self::showLogo($request, SendingMunicipalityLogo::of($this->municipality($request)->id, $purpose));
    }

    public function update(Request $request, LogoPurpose $purpose): RedirectResponse
    {
        return self::updateMunicipalityLogo($request, $this->municipality($request, true), $purpose);
    }

    public function destroy(Request $request, LogoPurpose $purpose): RedirectResponse
    {
        return self::removeMunicipalityLogo($request, $this->municipality($request, true), $purpose);
    }

    private function municipality(Request $request, bool $admin = false): SendingMunicipality
    {
        $user = $request->user();
        $municipality = $user instanceof User && (! $admin || $user->isPrimaryOfficeAdmin()) ? MunicipalityDeliveries::municipalityOf($user) : null;

        return $municipality ?? abort(403);
    }
}
