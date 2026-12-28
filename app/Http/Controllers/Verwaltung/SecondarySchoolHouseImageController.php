<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Concerns\HandlesOwnPicture;
use App\Http\Controllers\Controller;
use App\Models\SecondarySchoolHouse;
use App\Models\SecondarySchoolHouseImage;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Eigenes Bild eines Schulhauses der Sekundarschule (#720): ansehen, hochladen, entfernen. Rechte wie die Seite «Schulhäuser und
 * Sek-Klassen» (Route). Im Sicherheitsprotokoll nur mit IDs, ohne Bildinhalt (Auflage 2160).
 */
class SecondarySchoolHouseImageController extends Controller
{
    use HandlesOwnPicture;

    public function show(Request $request, SecondarySchoolHouse $house): Response
    {
        $image = SecondarySchoolHouseImage::of($house);
        abort_if($image === null, 404);

        return self::picture($request, SecondarySchoolHouseImage::version($image->sha256), $image->mime, $image->bytes());
    }

    public function update(Request $request, SecondarySchoolHouse $house): RedirectResponse
    {
        self::storePicture($request, SecondarySchoolHouseImage::MAX_KILOBYTES, fn (string $upload) => SecondarySchoolHouseImage::store($house, $upload));
        SecurityLog::record('class_assignment.house_image_changed', $house->organization_id, ['house_id' => $house->id]);

        return back()->with('status', 'Bild gespeichert.');
    }

    public function destroy(SecondarySchoolHouse $house): RedirectResponse
    {
        $image = SecondarySchoolHouseImage::of($house);
        if ($image !== null) {
            $image->delete();
            SecurityLog::record('class_assignment.house_image_removed', $house->organization_id, ['house_id' => $house->id]);
        }

        return back()->with('status', 'Bild entfernt. Es gilt wieder die Zeichnung.');
    }
}
