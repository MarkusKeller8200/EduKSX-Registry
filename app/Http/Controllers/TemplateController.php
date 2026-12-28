<?php

namespace App\Http\Controllers;

use App\Support\RegistrySettings;
use App\Transition\Form\DocumentCodes;
use App\Transition\Form\FormPdf;
use App\Transition\Form\FormsV8;
use EduKSX\Core\Settings\Settings;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Leere Vorlagen zum Übertritt als Hilfestellung (VSA ZE1/ZE2, Formular der Sekundarschule).
 *
 * Nur für angemeldete Verwaltung bzw. Klassenlehrpersonen mit gültigem Zugang (Datenschutz-Auflage 82): Die Dateien
 * liegen ausserhalb von public/ in resources/vorlagen/, Metadaten bereinigt (Auflage 83). Feste Allowlist, kein Pfad
 * aus der Anfrage. Das Formular der Sekundarschule entsteht mit den Angaben der Schule aus den Einstellungen
 * (Kopf, Hinweise; FormPdf::blankFormBytes), ohne Daten eines Kindes; nur, solange die Schule das Formular verwendet
 * (Einstellung «Formular der Sekundarschule verwenden», #124, M6), sonst 404.
 */
final class TemplateController
{
    /** @var array<string, array{file: string, name: string}> */
    public const FILES = [
        'zuteilungsentscheid-1' => ['file' => 'uebertritt_ps_sek_antrag_1.docx', 'name' => 'Zuteilungsentscheid 1 (VSA).docx'],
        'zuteilungsentscheid-2' => ['file' => 'uebertritt_ps_sek_antrag_2.docx', 'name' => 'Zuteilungsentscheid 2 (VSA).docx'],
        'sek-formular' => ['file' => 'uebertrittsformular_sek.pdf', 'name' => 'Uebertrittsformular.pdf'],
    ];

    /** Formulare V8 (#825), Pfadteil → [Dokument, Dateiname] */
    public const FORMS_V8 = [
        'v8-personaldaten' => [DocumentCodes::PERSONAL_DATA, 'Personaldaten.pdf'],
        'v8-zuteilungsentscheid-1' => [DocumentCodes::FIRST_DECISION, 'Zuteilungsentscheid 1.pdf'],
        'v8-zuteilungsentscheid-2' => [DocumentCodes::SECOND_DECISION, 'Zuteilungsentscheid 2.pdf'],
        'v8-foerdermassnahmen' => [DocumentCodes::SPECIAL_NEEDS, 'Foerdermassnahmen.pdf'],
    ];

    public function __invoke(string $template, FormPdf $forms, FormsV8 $v8): BinaryFileResponse|Response
    {
        if (isset(self::FORMS_V8[$template])) {
            [$document, $name] = self::FORMS_V8[$template];
            abort_if($document === DocumentCodes::SPECIAL_NEEDS && ! app(Settings::class)->bool(RegistrySettings::SPECIAL_NEEDS_PAGE), 404);

            return self::pdf($v8->blankBytes($document), $name);
        }
        $entry = self::FILES[$template] ?? abort(404);
        // Vorlage des Sek-Formulars nur, wenn die Schule es verwendet (#124, M6; aktuelle Einstellung, Auflage 332)
        abort_if($template === 'sek-formular' && ! app(Settings::class)->bool(RegistrySettings::SCHOOL_FORM), 404);
        $path = resource_path('vorlagen/'.$entry['file']);
        abort_unless(is_file($path), 404);
        if ($template === 'sek-formular') {
            return self::pdf($forms->blankFormBytes(), $entry['name']);
        }

        return response()->download($path, $entry['name'], [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private static function pdf(string $bytes, string $name): Response
    {
        return new Response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
