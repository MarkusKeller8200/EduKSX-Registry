<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Support\RegistrySettings;
use App\Transition\Parents\ParentLanguages;
use App\Transition\Parents\ParentPortal;
use App\Transition\Parents\Preview\ExampleFamily;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Übertritt › Ansicht der Eltern (#913, U141, Auflagen 2300–2302): die Seiten des Elternzugangs mit einer erfundenen Familie. Nur lesen; es
 * beginnt keine Sitzung des Elternzugangs, und eine laufende (Testmodus) bleibt unberührt.
 */
final class ParentPreviewController extends Controller
{
    /** @var list<string> Seiten in der Reihenfolge des Menüs */
    public const PAGES = ['uebersicht', 'angaben', 'termin', 'rueckmeldung', 'gesuch', 'datenschutz'];

    public function __invoke(string $page): Response
    {
        abort_if($page === 'gesuch' && ! RegistrySettings::parentWishes(), 404);

        return Inertia::render('eltern/'.$page, [
            ...match ($page) {
                'uebersicht' => ExampleFamily::overview(),
                'angaben' => ExampleFamily::details(),
                'termin' => ExampleFamily::booking(),
                'rueckmeldung' => ExampleFamily::response(),
                'gesuch' => ExampleFamily::wishes(),
                default => ParentPortal::privacy(),
            },
            'parentPreview' => true,
            'parentLanguages' => ParentLanguages::released(),
        ]);
    }
}
