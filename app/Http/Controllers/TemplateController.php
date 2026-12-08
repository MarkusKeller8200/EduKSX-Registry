<?php

namespace App\Http\Controllers;

use App\Transition\Form\FormPdf;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Leere Vorlagen zum Übertritt als Hilfestellung (VSA ZE1/ZE2, Formular Sek Bülach).
 *
 * Nur für angemeldete Verwaltung bzw. Klassenlehrpersonen mit gültigem Zugang (Datenschutz-Auflage 82): Die Dateien
 * liegen ausserhalb von public/ in resources/vorlagen/, Metadaten bereinigt (Auflage 83). Feste Allowlist, kein Pfad
 * aus der Anfrage. Das Formular der Sekundarschule entsteht mit den Angaben der Schule aus den Einstellungen
 * (Kopf, Hinweise; FormPdf::blankFormBytes), ohne Daten eines Kindes.
 */
final class TemplateController
{
    /** @var array<string, array{file: string, name: string}> */
    public const FILES = [
        'zuteilungsentscheid-1' => ['file' => 'uebertritt_ps_sek_antrag_1.docx', 'name' => 'Zuteilungsentscheid 1 (VSA).docx'],
        'zuteilungsentscheid-2' => ['file' => 'uebertritt_ps_sek_antrag_2.docx', 'name' => 'Zuteilungsentscheid 2 (VSA).docx'],
        'formular-sek-buelach' => ['file' => 'uebertrittsformular_sek_buelach.pdf', 'name' => 'Uebertrittsformular.pdf'],
    ];

    public function __invoke(string $template, FormPdf $forms): BinaryFileResponse|Response
    {
        $entry = self::FILES[$template] ?? abort(404);
        $path = resource_path('vorlagen/'.$entry['file']);
        abort_unless(is_file($path), 404);
        if ($template === 'formular-sek-buelach') {
            return new Response($forms->blankFormBytes(), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="'.$entry['name'].'"',
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        return response()->download($path, $entry['name'], [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
