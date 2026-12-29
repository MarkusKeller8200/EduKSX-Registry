<?php

namespace App\Transition\Form;

use Com\Tecnick\Pdf\Import\PageTemplateInterface;
use RuntimeException;
use TCPDF;

/**
 * TCPDF mit Vorlagen-Seiten (U26): Ersatz für FPDI, das mit TCPDF 7 nicht mehr läuft. TCPDF 7 ist eine Fassade über
 * tc-lib-pdf; das Einlesen und Platzieren einer Vorlagenseite übernimmt dessen Importer.
 */
class TemplatePdf extends TCPDF
{
    /** Vorlage einlesen, gibt die Quellen-ID zurück. */
    public function setSourceFile(string $path): string
    {
        if (! is_file($path)) {
            throw new RuntimeException('Vorlage fehlt.');
        }

        return $this->engine()->setImportSourceFile($path);
    }

    /**
     * Vorlage aus dem Arbeitsspeicher einlesen (#933), gibt die Quellen-ID zurück.
     *
     * @param  array<string, int|bool>  $limits
     */
    public function setSourceData(string $bytes, array $limits = []): string
    {
        return $this->engine()->setImportSourceData($bytes, $limits);
    }

    public function sourcePages(string $source): int
    {
        return $this->engine()->getSourcePageCount($source);
    }

    /** Seite der Vorlage (ab 1) als Vorlagenseite. */
    public function importTemplatePage(string $source, int $page): PageTemplateInterface
    {
        return $this->engine()->importPage($source, $page);
    }

    /**
     * Grösse der Vorlagenseite in der Einheit des Dokuments (mm).
     *
     * @return array{width: float, height: float, orientation: 'P'|'L'}
     */
    public function templateSize(PageTemplateInterface $template): array
    {
        $k = $this->getScaleFactor();
        $width = $template->getWidth() / $k;
        $height = $template->getHeight() / $k;

        return ['width' => $width, 'height' => $height, 'orientation' => $width > $height ? 'L' : 'P'];
    }

    /** Vorlagenseite auf die aktuelle Seite legen (linke obere Ecke, Breite und Höhe in mm). */
    public function useTemplatePage(PageTemplateInterface $template, float $x, float $y, float $width, float $height): void
    {
        $this->engine()->useImportedPage($template, $x, $y, $width, $height, ['keepAspectRatio' => false]);
    }
}
