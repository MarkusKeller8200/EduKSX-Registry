<?php

namespace App\Http\Controllers;

use App\Models\SchoolLogo;
use App\Support\Organization;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Logo der Sekundarschule (#578). Ausliefern ist öffentlich (kein Personenbezug); es gibt nur das eine Logo der
 * Organisation, keine Angabe aus der Anfrage bestimmt, was gelesen wird. Hochladen und Entfernen unter Administration ›
 * Einstellungen (Recht `settings.write`, frischer zweiter Faktor), im Sicherheitsprotokoll ohne Bildinhalt.
 */
class SchoolLogoController extends Controller
{
    public function show(Request $request): Response
    {
        $logo = SchoolLogo::current();
        abort_if($logo === null, 404);
        // lange zwischenspeichern nur unter der Adresse mit dem aktuellen Stand
        $current = $request->query('v') === SchoolLogo::version($logo->sha256);

        return response($logo->bytes(), 200, [
            'Content-Type' => $logo->mime,
            'Content-Disposition' => 'inline',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => $current ? 'private, max-age=31536000, immutable' : 'private, no-cache',
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validate(['logo' => ['required', 'file', 'max:'.SchoolLogo::MAX_KILOBYTES]], [
            'logo.required' => 'Bitte eine Datei wählen.',
            'logo.file' => 'Bitte eine Datei wählen.',
            'logo.uploaded' => 'Das Hochladen ist fehlgeschlagen; die Datei darf höchstens 1 MB gross sein.',
            'logo.max' => 'Die Datei darf höchstens 1 MB gross sein.',
        ]);
        /** @var UploadedFile $file */
        $file = $request->file('logo');
        try {
            SchoolLogo::store((string) $file->get());
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['logo' => $e->getMessage()]);
        }
        $this->record('changed');

        return redirect()->route('admin.einstellungen')->with('status', 'Logo gespeichert.');
    }

    public function destroy(): RedirectResponse
    {
        $logo = SchoolLogo::current();
        if ($logo !== null) {
            $logo->delete();
            $this->record('removed');
        }

        return redirect()->route('admin.einstellungen')->with('status', 'Logo entfernt.');
    }

    private function record(string $change): void
    {
        SecurityLog::record('settings.updated', Organization::id(), ['keys' => ['school.logo'], 'logo' => $change]);
    }
}
