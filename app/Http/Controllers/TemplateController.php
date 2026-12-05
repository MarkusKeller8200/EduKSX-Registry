<?php

namespace App\Http\Controllers;

use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Leere Vorlagen zum Übertritt als Hilfestellung (VSA ZE1/ZE2, Formular Sek Bülach).
 *
 * Nur für angemeldete Verwaltung bzw. Klassenlehrpersonen mit gültigem Zugang (Datenschutz-Auflage 82): Die Dateien
 * liegen ausserhalb von public/ in resources/vorlagen/, Metadaten bereinigt (Auflage 83). Feste Allowlist, kein Pfad
 * aus der Anfrage.
 */
final class TemplateController
{
    /** @var array<string, array{file: string, name: string}> */
    public const FILES = [
        'zuteilungsentscheid-1' => ['file' => 'uebertritt_ps_sek_antrag_1.docx', 'name' => 'Zuteilungsentscheid 1 (VSA).docx'],
        'zuteilungsentscheid-2' => ['file' => 'uebertritt_ps_sek_antrag_2.docx', 'name' => 'Zuteilungsentscheid 2 (VSA).docx'],
        'formular-sek-buelach' => ['file' => 'uebertrittsformular_sek_buelach.pdf', 'name' => 'Uebertrittsformular Sek Buelach.pdf'],
    ];

    public function __invoke(string $template): BinaryFileResponse
    {
        $entry = self::FILES[$template] ?? abort(404);
        $path = resource_path('vorlagen/'.$entry['file']);
        abort_unless(is_file($path), 404);

        return response()->download($path, $entry['name'], [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
