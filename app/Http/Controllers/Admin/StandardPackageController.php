<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Standards\PackageFile;
use App\Standards\StandardFile;
use App\Standards\StandardPackages;
use App\Standards\StandardTransfer;
use App\Standards\StandardVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administration › Standardwerte › Eildatei von EduKSX (#969, Auflagen 2362–2365). Recht `settings.write`, Einspielen mit frischem
 * zweitem Faktor (Route). Wie beim Einlesen (#963) schickt der Browser die Datei zum Prüfen und nochmals zum Einspielen.
 */
class StandardPackageController extends Controller
{
    private const FILE = ['content' => ['required', 'string']];

    private const NO_FILE = ['content' => 'Bitte eine Datei wählen.'];

    public function show(StandardPackages $packages): Response
    {
        return Inertia::render('admin/standardwerte-eildatei', [
            'sections' => StandardTransfer::sections(),
            'max_bytes' => StandardFile::MAX_BYTES,
            'shipped' => StandardVersion::label(StandardVersion::current()),
            'current' => $packages->summary(),
            // ohne Schlüssel im Image nimmt die Registry keine Eildatei an
            'ready' => PackageFile::keys() !== [],
        ]);
    }

    public function check(Request $request, StandardPackages $packages): JsonResponse
    {
        $data = $request->validate(self::FILE, self::NO_FILE);

        return response()->json($packages->preview($data['content']))->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request, StandardPackages $packages): RedirectResponse
    {
        $data = $request->validate(self::FILE, self::NO_FILE);
        $count = $packages->import($data['content']);

        return redirect()->route('admin.standardwerte')->with('status', 'Eildatei eingespielt, '.($count === 1 ? '1 Eintrag' : "{$count} Einträge").'. Angepasste Werte sind unverändert.');
    }
}
