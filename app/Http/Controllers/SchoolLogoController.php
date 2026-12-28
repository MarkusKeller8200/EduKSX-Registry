<?php

namespace App\Http\Controllers;

use App\Documents\LogoPlacement;
use App\Documents\LogoPurpose;
use App\Http\Controllers\Concerns\HandlesLogos;
use App\Models\SchoolLogo;
use App\Support\Organization;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Logos der Sekundarschule (#578, #812). Öffentlich ausgeliefert wird nur das für Briefe (kein Personenbezug), das der
 * Mail-Signatur nur unter Administration › Einstellungen. Hochladen und Entfernen dort (Recht `settings.write`, frischer
 * zweiter Faktor), im Sicherheitsprotokoll ohne Bildinhalt.
 */
class SchoolLogoController extends Controller
{
    use HandlesLogos;

    public function show(Request $request): Response
    {
        return self::showLogo($request, SchoolLogo::current());
    }

    public function preview(Request $request, LogoPurpose $purpose): Response
    {
        return self::showLogo($request, SchoolLogo::current($purpose));
    }

    public function update(Request $request, LogoPurpose $purpose): RedirectResponse
    {
        $changed = self::saveLogo($request, SchoolLogo::current($purpose),
            fn (string $upload, ?LogoPlacement $placement) => SchoolLogo::store($upload, $purpose, $placement));
        if ($changed) {
            $this->record($purpose, 'changed');
        }

        return redirect()->route('admin.einstellungen')->with('status', $changed ? 'Logo gespeichert.' : 'Keine Änderung.');
    }

    public function destroy(LogoPurpose $purpose): RedirectResponse
    {
        $logo = SchoolLogo::current($purpose);
        if ($logo !== null) {
            $logo->delete();
            $this->record($purpose, 'removed');
        }

        return redirect()->route('admin.einstellungen')->with('status', 'Logo entfernt.');
    }

    private function record(LogoPurpose $purpose, string $change): void
    {
        SecurityLog::record('settings.updated', Organization::id(), ['keys' => ['school.logo.'.$purpose->value], 'logo' => $change]);
    }
}
