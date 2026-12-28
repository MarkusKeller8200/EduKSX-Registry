<?php

namespace App\Http\Controllers\Verwaltung;

use App\Documents\LogoPurpose;
use App\Http\Controllers\Concerns\HandlesLogos;
use App\Http\Controllers\Controller;
use App\Models\SendingMunicipality;
use App\Models\SendingMunicipalityLogo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Logos einer Primarschulgemeinde im Dossier (#812). Recht `organizations.write` (Route); Ändern mit frischem zweitem Faktor,
 * weil das Logo auf Briefen und Mails an Eltern steht. Die Schulgemeinde pflegt sie auch selbst (Primar › Gemeinde).
 */
class MunicipalityLogoController extends Controller
{
    use HandlesLogos;

    public function show(Request $request, SendingMunicipality $municipality, LogoPurpose $purpose): Response
    {
        return self::showLogo($request, SendingMunicipalityLogo::of($municipality->id, $purpose));
    }

    public function update(Request $request, SendingMunicipality $municipality, LogoPurpose $purpose): RedirectResponse
    {
        return self::updateMunicipalityLogo($request, $municipality, $purpose);
    }

    public function destroy(Request $request, SendingMunicipality $municipality, LogoPurpose $purpose): RedirectResponse
    {
        return self::removeMunicipalityLogo($request, $municipality, $purpose);
    }
}
