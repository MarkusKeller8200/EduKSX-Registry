<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Standards\StandardCatalog;
use App\Standards\Standards;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administration › Standardwerte (#960, AD95): was EduKSX mitliefert, was die Schule angepasst hat, und zurück zum Standard. Recht
 * `settings.write`, Zurückstellen mit frischem zweitem Faktor (Route); im Sicherheitsprotokoll nur die Schlüssel (Auflage 2352).
 */
class StandardController extends Controller
{
    public function index(Standards $standards): Response
    {
        return Inertia::render('admin/standardwerte', ['sections' => $standards->overview()]);
    }

    public function reset(Request $request, Standards $standards): RedirectResponse
    {
        /** @var array{items: list<string>} $data */
        $data = $request->validate([
            'items' => ['required', 'array', 'list'],
            'items.*' => ['required', 'string', 'distinct', Rule::in(array_keys(StandardCatalog::items()))],
        ], ['items' => 'Bitte mindestens einen Wert wählen.', 'items.*' => 'Diesen Wert gibt es nicht mehr. Bitte die Seite neu laden.']);
        $changed = $standards->reset($data['items'], (string) $request->user()?->getAuthIdentifier());

        return redirect()->route('admin.standardwerte')->with('status', $changed === [] ? 'Keine Änderung.' : 'Auf den Standard zurückgestellt.');
    }
}
