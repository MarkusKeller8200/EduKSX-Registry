<?php

namespace App\Http\Controllers;

use App\Transition\Import\ListTemplate;
use Illuminate\Http\Response;

/**
 * Excel-Vorlage für die Liste der 6. Klassen herunterladen (#327, U71, Auflage 1241): nur hinter der Anmeldung
 * (Primar: primary_deliveries.write, Sek: imports.write), ohne Daten, erzeugt bei jedem Aufruf.
 */
final class ListTemplateController
{
    public function __invoke(): Response
    {
        return new Response(ListTemplate::bytes(), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.ListTemplate::FILE_NAME.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
