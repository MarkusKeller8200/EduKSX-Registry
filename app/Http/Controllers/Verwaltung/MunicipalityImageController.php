<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Models\SendingMunicipality;
use App\Models\SendingMunicipalityImage;
use App\Models\User;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Eigenes Bild einer Primarschulgemeinde (#621): ansehen, hochladen, entfernen. Recht `organizations.write` (Route); keine
 * Kontoänderung, darum ohne frischen zweiten Faktor. Im Sicherheitsprotokoll nur mit IDs, ohne Bildinhalt (Auflage 1661).
 */
class MunicipalityImageController extends Controller
{
    public function show(Request $request, SendingMunicipality $municipality): Response
    {
        $image = SendingMunicipalityImage::of($municipality);
        abort_if($image === null, 404);
        // lange zwischenspeichern nur unter der Adresse mit dem aktuellen Stand, nie in gemeinsamen Zwischenspeichern
        $current = $request->query('v') === SendingMunicipalityImage::version($image->sha256);

        return response($image->bytes(), 200, [
            'Content-Type' => $image->mime,
            'Content-Disposition' => 'inline',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => $current ? 'private, max-age=86400' : 'private, no-cache',
        ]);
    }

    public function update(Request $request, SendingMunicipality $municipality): RedirectResponse
    {
        $request->validate(['image' => ['required', 'file', 'max:'.SendingMunicipalityImage::MAX_KILOBYTES]], [
            'image.required' => 'Bitte ein Bild wählen.',
            'image.file' => 'Bitte ein Bild wählen.',
            'image.uploaded' => 'Das Hochladen ist fehlgeschlagen; das Bild darf höchstens 2 MB gross sein.',
            'image.max' => 'Das Bild darf höchstens 2 MB gross sein.',
        ]);
        /** @var UploadedFile $file */
        $file = $request->file('image');
        try {
            SendingMunicipalityImage::store($municipality, (string) $file->get());
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['image' => $e->getMessage()]);
        }
        $this->record($request, $municipality, 'municipality.image_changed');

        return back()->with('status', 'Bild gespeichert.');
    }

    public function destroy(Request $request, SendingMunicipality $municipality): RedirectResponse
    {
        $image = SendingMunicipalityImage::of($municipality);
        if ($image !== null) {
            $image->delete();
            $this->record($request, $municipality, 'municipality.image_removed');
        }

        return back()->with('status', 'Bild entfernt. Es gilt das Standardbild.');
    }

    private function record(Request $request, SendingMunicipality $municipality, string $event): void
    {
        $user = $request->user();
        SecurityLog::record($event, $municipality->organization_id, ['municipality_id' => $municipality->id],
            actor: new Actor('user', $user instanceof User ? $user->id : ''));
    }
}
