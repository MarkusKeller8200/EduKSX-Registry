<?php

namespace App\Support;

use Illuminate\Http\Client\Response;

/**
 * Antworten von EduKSX-Connectors (Vertrag 2.0). Ein 404 heisst nur dann «Eintrag nicht gefunden», wenn der Connector das
 * mit eigenem Text in `detail` meldet. Fehlt der Pfad (alter Stand des Connector-Servers, falsche Adresse), antwortet das
 * Framework mit «Not Found» bzw. ein Proxy ohne JSON. Beim Löschen gilt «nicht gefunden» als gelöscht; ohne diese
 * Unterscheidung gälte ein Dokument als gelöscht, das noch besteht (#371).
 */
final class ConnectorsResponse
{
    public static function routeMissing(Response $response): bool
    {
        if ($response->status() !== 404) {
            return false;
        }
        $detail = $response->json('detail');

        return ! is_string($detail) || in_array(trim($detail), ['', 'Not Found'], true);
    }
}
