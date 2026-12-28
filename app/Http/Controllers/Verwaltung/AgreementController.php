<?php

namespace App\Http\Controllers\Verwaltung;

use App\Documents\DocumentDocx;
use App\Documents\MunicipalityAgreement;
use App\Http\Controllers\Controller;
use App\Models\SendingMunicipality;
use App\Models\User;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Vereinbarung mit einer Primarschulgemeinde (#585): PDF oder Word (#579) aus der Vorlage herunterladen oder an die Funktions-E-Mail senden.
 * Recht `organizations.write` (Route); Versand mit frischem zweitem Faktor, protokolliert nur mit IDs (Auflage 1622).
 */
class AgreementController extends Controller
{
    public function __construct(private readonly MunicipalityAgreement $agreement) {}

    public function download(Request $request, SendingMunicipality $municipality, string $format): Response
    {
        return response($this->agreement->bytes($municipality, $format), 200, [
            'Content-Type' => $format === 'docx' ? DocumentDocx::MIME : 'application/pdf',
            'Content-Disposition' => ($request->boolean('vorschau') && $format === 'pdf' ? 'inline' : 'attachment').'; filename="'.MunicipalityAgreement::filename($municipality, $format).'"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function send(Request $request, SendingMunicipality $municipality): RedirectResponse
    {
        // Die Person hat genau diese Adresse bestätigt: inzwischen geändert heisst neu bestätigen
        if ((string) $request->input('email') !== (string) $municipality->contact_email) {
            throw ValidationException::withMessages(['agreement' => 'Die Funktions-E-Mail wurde inzwischen geändert. Bitte die Seite neu laden.']);
        }
        $blocked = MunicipalityAgreement::blocked($municipality);
        if ($blocked !== null) {
            throw ValidationException::withMessages(['agreement' => $blocked]);
        }
        $user = $request->user();
        $actor = new Actor('user', $user instanceof User ? $user->id : '');
        try {
            $this->agreement->send($municipality);
        } catch (Throwable $e) {
            // Meldung des Mailservers kann die Adresse enthalten: nur die Fehlerklasse ins Log
            report(new RuntimeException('Vereinbarung nicht versendet: '.$e::class));
            SecurityLog::record('municipality.agreement_failed', $municipality->organization_id, ['municipality_id' => $municipality->id], actor: $actor);

            throw ValidationException::withMessages(['agreement' => 'Die E-Mail liess sich nicht versenden. Bitte die Mail-Verbindung prüfen oder das PDF herunterladen und selbst versenden.']);
        }
        SecurityLog::record('municipality.agreement_sent', $municipality->organization_id, ['municipality_id' => $municipality->id], actor: $actor);

        return back()->with('status', 'Vereinbarung an '.$municipality->contact_email.' gesendet.');
    }
}
