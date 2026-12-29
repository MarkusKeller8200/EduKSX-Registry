<?php

namespace App\Transition\Form\Templates;

use App\Transition\Form\FormsV8;
use App\Transition\Form\TemplatePdf;
use Com\Tecnick\Pdf\Import\ImportUnsupportedFeatureException;
use InvalidArgumentException;
use Throwable;

/**
 * Hochgeladenes PDF zum Hintergrund eines Übertrittsformulars machen (#933, U146, Auflagen 2331, 2333, 2335). Gespeichert wird nie die
 * Datei selbst, sondern ein neu geschriebenes PDF nur mit den Seiteninhalten: ohne Formularfelder und ihre Einträge, Skripte, Links,
 * Anhänge und Metadaten, auch jene in Bildern. Ausser der temporären Datei von PHP während der Anfrage liegt nichts auf der Festplatte.
 */
final class FormBackground
{
    public const MAX_BYTES = 5 * 1024 * 1024;

    /** entpackt je Datenstrom; ein kleines PDF kann sonst beliebig viel Speicher belegen */
    private const MAX_STREAM = 24 * 1024 * 1024;

    private const MAX_PAGES_CONTENT = 12 * 1024 * 1024;

    /**
     * @throws InvalidArgumentException Meldung für die Oberfläche
     */
    public static function normalize(#[\SensitiveParameter] string $upload): string
    {
        if (strlen($upload) > self::MAX_BYTES) {
            throw new InvalidArgumentException('Das PDF ist grösser als 5 MB.');
        }
        if (! str_starts_with(ltrim(substr($upload, 0, 1024)), '%PDF-')) {
            throw new InvalidArgumentException('Diese Datei ist kein PDF. Speichern Sie das Formular in Word als PDF.');
        }
        try {
            $bytes = PdfMetadata::strip(self::rewrite($upload));
            // das Ergebnis muss sich beim Ausfüllen wieder einlesen lassen
            self::rewrite($bytes);
            $text = PdfText::of($bytes);
        } catch (InvalidArgumentException $e) {
            throw $e;
        } catch (ImportUnsupportedFeatureException) {
            throw new InvalidArgumentException('Das PDF ist mit einem Passwort oder einer Sperre geschützt. Speichern Sie es ohne Schutz.');
        } catch (Throwable $e) {
            // ohne Inhalt der Datei (Auflage 2335)
            logger()->notice('Übertrittsformular: PDF nicht lesbar', ['error' => class_basename($e)]);

            throw new InvalidArgumentException('Das PDF lässt sich nicht einlesen. Speichern Sie es noch einmal als PDF, am besten direkt aus Word.');
        }
        if (strlen($bytes) > self::MAX_PAGES_CONTENT) {
            throw new InvalidArgumentException('Das PDF ist zu gross. Verkleinern Sie die Bilder darin.');
        }
        if ($text === null) {
            throw new InvalidArgumentException('Der Text im PDF lässt sich nicht prüfen. Speichern Sie es noch einmal als PDF, am besten direkt aus Word.');
        }
        if (preg_match('/#deepsign/i', (string) preg_replace('/\s+/u', '', $text)) === 1) {
            throw new InvalidArgumentException('Das PDF enthält einen Befehl für DeepSign («#deepsign»). Entfernen Sie ihn; Registry setzt die Unterschriftsfelder selbst.');
        }

        return $bytes;
    }

    private static function rewrite(string $source): string
    {
        $pdf = new TemplatePdf('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(0, 0, 0);
        $pdf->SetAutoPageBreak(false, 0);
        $pdf->SetCreator('EduKSX-Registry');
        $pdf->SetAuthor('');
        $pdf->SetTitle('Hintergrund');
        $id = $pdf->setSourceData($source, ['max_stream_size' => self::MAX_STREAM, 'max_nesting_depth' => 64, 'strict_limits' => true]);
        $pages = $pdf->sourcePages($id);
        if ($pages !== FormsV8::PAGES) {
            throw new InvalidArgumentException("Das PDF hat {$pages} ".($pages === 1 ? 'Seite' : 'Seiten').', das Formular braucht genau '.FormsV8::PAGES.'.');
        }
        for ($page = 1; $page <= FormsV8::PAGES; $page++) {
            $template = $pdf->importTemplatePage($id, $page);
            $size = $pdf->templateSize($template);
            if (abs($size['width'] - FormLayout::WIDTH) > 2 || abs($size['height'] - FormLayout::HEIGHT) > 2) {
                throw new InvalidArgumentException("Seite {$page} ist nicht im Format A4 hoch.");
            }
            $pdf->AddPage('P', [FormLayout::WIDTH, FormLayout::HEIGHT]);
            $pdf->useTemplatePage($template, 0, 0, FormLayout::WIDTH, FormLayout::HEIGHT);
        }

        return $pdf->Output('', 'S');
    }
}
