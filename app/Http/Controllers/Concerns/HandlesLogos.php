<?php

namespace App\Http\Controllers\Concerns;

use App\Documents\LogoPlacement;
use App\Documents\LogoPurpose;
use App\Models\SchoolLogo;
use App\Models\SendingMunicipality;
use App\Models\SendingMunicipalityLogo;
use Closure;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Logos für Briefe und Mails (#812): zeigen, hochladen bzw. Platz ändern, entfernen. */
trait HandlesLogos
{
    use HandlesOwnPicture;

    private static function showLogo(Request $request, SchoolLogo|SendingMunicipalityLogo|null $logo): Response
    {
        abort_if($logo === null, 404);

        return self::picture($request, $logo::version($logo->sha256), $logo->mime, $logo->bytes());
    }

    /**
     * Neues Bild, neuer Platz oder beides. Gibt zurück, ob sich etwas geändert hat.
     *
     * @param  Closure(string, LogoPlacement|null): mixed  $store
     */
    private static function saveLogo(Request $request, SchoolLogo|SendingMunicipalityLogo|null $existing, Closure $store): bool
    {
        $request->validate(['placement' => ['nullable', Rule::enum(LogoPlacement::class)]], ['placement' => 'Bitte einen Platz wählen.']);
        $placement = $request->enum('placement', LogoPlacement::class);
        if ($existing !== null && $placement !== null && ! $request->has('image')) {
            $existing->fill(['placement' => $placement]);

            return $existing->isDirty() && $existing->save();
        }
        self::storePicture($request, SchoolLogo::MAX_KILOBYTES, fn (string $upload) => $store($upload, $placement));

        return true;
    }

    private static function updateMunicipalityLogo(Request $request, SendingMunicipality $municipality, LogoPurpose $purpose): RedirectResponse
    {
        $changed = self::saveLogo($request, SendingMunicipalityLogo::of($municipality->id, $purpose),
            fn (string $upload, ?LogoPlacement $placement) => SendingMunicipalityLogo::store($municipality, $upload, $purpose, $placement));
        if ($changed) {
            self::recordMunicipalityLogo($request, $municipality, $purpose, 'municipality.logo_changed');
        }

        return back()->with('status', $changed ? 'Logo gespeichert.' : 'Keine Änderung.');
    }

    private static function removeMunicipalityLogo(Request $request, SendingMunicipality $municipality, LogoPurpose $purpose): RedirectResponse
    {
        $logo = SendingMunicipalityLogo::of($municipality->id, $purpose);
        if ($logo !== null) {
            $logo->delete();
            self::recordMunicipalityLogo($request, $municipality, $purpose, 'municipality.logo_removed');
        }

        return back()->with('status', 'Logo entfernt.');
    }

    private static function recordMunicipalityLogo(Request $request, SendingMunicipality $municipality, LogoPurpose $purpose, string $event): void
    {
        SecurityLog::record($event, $municipality->organization_id, ['municipality_id' => $municipality->id, 'purpose' => $purpose->value],
            actor: new Actor('user', (string) $request->user()?->getAuthIdentifier()));
    }
}
