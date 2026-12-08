<?php

namespace App\Transition\Form;

use RuntimeException;
use setasign\Fpdi\Tcpdf\Fpdi;

/**
 * Overlay auf eine Vorlagen-PDF (U26): Vorlage als Hintergrund (FPDI), Einträge an festen Koordinaten (TCPDF).
 * Layouts liegen in resources/forms/*.php (Feld → Millimeter ab der linken oberen Ecke). Einträge laufen nie über ihr
 * Feld hinaus: einzeilige Felder werden verkleinert (bis MIN_SIZE) und danach schmaler gesetzt, Textfelder verkleinert
 * und zuletzt mit «…» gekürzt (#65). Das PDF ist hell (schwarze Schrift auf der Vorlage) und wird nie gespeichert.
 *
 * Feldarten: text (eine Zeile, unten bündig), area (mehrzeilig), check (Kreuz im Kästchen), cover (Vorlagentext
 * weiss abdecken und durch eine Zeile ersetzen), coverarea (abdecken und mehrzeilig ersetzen), blank (nur abdecken)
 * und image (Bilddatei, Wert = Pfad, ins Feld eingepasst). Platzhalter der Schule (Kopf, Hinweise) nutzen font
 * «helvetica» (Metrik wie Arial der Vorlage) und style «B» für fett.
 *
 * @phpstan-type Field array{type: 'text'|'area'|'check'|'cover'|'coverarea'|'blank'|'image', x: float|int, y: float|int, w?: float|int, h?: float|int, size?: float|int, align?: 'L'|'C'|'R', font?: string, style?: string}
 * @phpstan-type Signature array{label: string, x: float|int, y: float|int, width: float|int, height: float|int}
 * @phpstan-type Layout array{template: string, sha256: string, page: int, title: string, fields: array<string, Field>, signatures?: array<string, Signature>}
 */
final class OverlayPdf
{
    public const FONT = 'dejavusans';

    public const SIZE = 9.0;

    public const MIN_SIZE = 6.0;

    public const MIN_AREA_SIZE = 5.0;

    /** schmalste Laufweite einzeiliger Felder in Prozent */
    public const MIN_STRETCH = 40;

    /**
     * Layout aus resources/forms/{name}.php.
     *
     * @return Layout
     */
    public static function layout(string $name): array
    {
        $file = resource_path('forms/'.$name.'.php');
        if (! preg_match('/^[a-z0-9-]+$/', $name) || ! is_file($file)) {
            throw new RuntimeException("Formular-Layout {$name} fehlt.");
        }

        /** @var Layout */
        return require $file;
    }

    /**
     * PDF-Bytes: Vorlage mit Einträgen. Unbekannte Werte werden ignoriert, fehlende Felder bleiben leer.
     *
     * @param  Layout  $layout
     * @param  array<string, string|bool|null>  $values
     */
    public function render(array $layout, array $values): string
    {
        return $this->renderPages([[$layout, $values]]);
    }

    /**
     * Mehrere Seiten in einem PDF (z. B. leere Vorlage mit Vorder- und Rückseite); Titel aus dem ersten Layout.
     *
     * @param  list<array{0: Layout, 1: array<string, string|bool|null>}>  $pages
     */
    public function renderPages(array $pages): string
    {
        if ($pages === []) {
            throw new RuntimeException('Keine Seite.');
        }
        $pdf = $this->blank();
        // Metadaten ohne Kindernamen (Auflage 20)
        $pdf->SetTitle($pages[0][0]['title']);
        foreach ($pages as [$layout, $values]) {
            $this->page($pdf, $layout);
            foreach ($layout['fields'] as $key => $field) {
                $value = $values[$key] ?? null;
                if ($value === null || $value === false || $value === '') {
                    continue;
                }
                match ($field['type']) {
                    'check' => $this->check($pdf, $field),
                    'area' => $this->area($pdf, $field, (string) $value),
                    'cover' => $this->cover($pdf, $field, (string) $value),
                    'coverarea' => $this->coverArea($pdf, $field, (string) $value),
                    'blank' => $this->whiteout($pdf, $field),
                    'image' => $this->image($pdf, $field, (string) $value),
                    default => $this->text($pdf, $field, (string) $value),
                };
            }
        }

        return $pdf->Output('', 'S');
    }

    /**
     * Wie ein einzeiliger Eintrag gesetzt wird: Schriftgrösse, Laufweite (Prozent), (allenfalls gekürzter) Text und
     * Breite in mm.
     *
     * @param  Field  $field
     * @return array{size: float, stretch: int, text: string, width: float}
     */
    public function fitLine(array $field, string $text): array
    {
        $pdf = $this->measure();
        $max = (float) ($field['w'] ?? 0);
        $size = (float) ($field['size'] ?? self::SIZE);
        $font = $field['font'] ?? self::FONT;
        $style = $field['style'] ?? '';
        for (; $size > self::MIN_SIZE; $size -= 0.5) {
            if (self::width($pdf, $text, $size, $font, $style) <= $max) {
                break;
            }
        }
        $size = max($size, min(self::MIN_SIZE, (float) ($field['size'] ?? self::SIZE)));
        $width = self::width($pdf, $text, $size, $font, $style);
        $stretch = $width > $max && $width > 0 ? max(self::MIN_STRETCH, (int) floor($max / $width * 100)) : 100;
        if ($stretch === self::MIN_STRETCH && $width * $stretch / 100 > $max) {
            // auch bei schmalster Laufweite zu lang: kürzen
            while ($text !== '' && self::width($pdf, $text.'…', $size, $font, $style) * $stretch / 100 > $max) {
                $text = mb_substr($text, 0, -1);
            }
            $text .= '…';
            $width = self::width($pdf, $text, $size, $font, $style);
        }

        return ['size' => $size, 'stretch' => $stretch, 'text' => $text, 'width' => $width * $stretch / 100];
    }

    /**
     * Wie ein mehrzeiliger Eintrag gesetzt wird: Schriftgrösse, (allenfalls gekürzter) Text und Höhe in mm.
     *
     * @param  Field  $field
     * @return array{size: float, text: string, height: float}
     */
    public function fitArea(array $field, string $text): array
    {
        $pdf = $this->measure();
        $w = (float) ($field['w'] ?? 0);
        $h = (float) ($field['h'] ?? 0);
        $size = (float) ($field['size'] ?? self::SIZE);
        $font = $field['font'] ?? self::FONT;
        $style = $field['style'] ?? '';
        for (; $size >= self::MIN_AREA_SIZE; $size -= 0.5) {
            $pdf->SetFont($font, $style, $size);
            $height = $pdf->getStringHeight($w, $text, false, false, null);
            if ($height <= $h) {
                return ['size' => $size, 'text' => $text, 'height' => $height];
            }
        }
        $size = self::MIN_AREA_SIZE;
        $pdf->SetFont($font, $style, $size);
        do {
            $text = rtrim(mb_substr($text, 0, max(0, mb_strlen($text) - 5)));
            $height = $pdf->getStringHeight($w, $text.'…', false, false, null);
        } while ($text !== '' && $height > $h);

        return ['size' => $size, 'text' => $text.'…', 'height' => $height];
    }

    /** @param  Layout  $layout */
    private function page(Fpdi $pdf, array $layout): void
    {
        $template = base_path($layout['template']);
        $pdf->setSourceFile($template);
        $page = $pdf->importPage($layout['page']);
        $size = $pdf->getTemplateSize($page);
        if (! is_array($size)) {
            throw new RuntimeException('Vorlage ohne Seite '.$layout['page'].'.');
        }
        $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
        $pdf->useTemplate($page, 0, 0, $size['width'], $size['height']);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetDrawColor(0, 0, 0);
    }

    private function blank(): Fpdi
    {
        $pdf = new Fpdi('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(0, 0, 0);
        $pdf->SetAutoPageBreak(false, 0);
        $pdf->setCellPaddings(0, 0, 0, 0);
        $pdf->setCellHeightRatio(1.15);
        $pdf->SetCreator('EduKSX-Registry');
        $pdf->SetAuthor('');
        $pdf->SetFont(self::FONT, '', self::SIZE);

        return $pdf;
    }

    private ?Fpdi $measure = null;

    private function measure(): Fpdi
    {
        if ($this->measure === null) {
            $this->measure = $this->blank();
            $this->measure->AddPage();
        }

        return $this->measure;
    }

    /** @param  Field  $field */
    private function text(Fpdi $pdf, array $field, string $text): void
    {
        $fit = $this->fitLine($field, $text);
        $w = (float) ($field['w'] ?? 0);
        $pdf->SetFont($field['font'] ?? self::FONT, $field['style'] ?? '', $fit['size']);
        $pdf->setFontStretching($fit['stretch']);
        $pdf->SetXY((float) $field['x'], (float) $field['y']);
        $pdf->Cell($w, (float) ($field['h'] ?? 4), $fit['text'], 0, 0, $field['align'] ?? 'L', false, '', 0, true, 'T', 'B');
        $pdf->setFontStretching(100);
    }

    /** @param  Field  $field */
    private function area(Fpdi $pdf, array $field, string $text): void
    {
        $fit = $this->fitArea($field, $text);
        $pdf->SetFont($field['font'] ?? self::FONT, $field['style'] ?? '', $fit['size']);
        $h = (float) ($field['h'] ?? 0);
        $pdf->MultiCell((float) ($field['w'] ?? 0), $h, $fit['text'], 0, 'L', false, 1, (float) $field['x'], (float) $field['y'], true, 0, false, false, $h, 'T');
    }

    /** @param  Field  $field */
    private function cover(Fpdi $pdf, array $field, string $text): void
    {
        $this->whiteout($pdf, $field);
        $this->text($pdf, $field, $text);
    }

    /** @param  Field  $field */
    private function coverArea(Fpdi $pdf, array $field, string $text): void
    {
        $this->whiteout($pdf, $field);
        $this->area($pdf, $field, $text);
    }

    /** @param  Field  $field */
    private function whiteout(Fpdi $pdf, array $field): void
    {
        $pdf->SetFillColor(255, 255, 255);
        $pdf->Rect((float) $field['x'], (float) $field['y'], (float) ($field['w'] ?? 0), (float) ($field['h'] ?? 0), 'F');
    }

    /**
     * Bild (PNG/JPEG) ins Feld eingepasst, Seitenverhältnis bleibt, Ausrichtung nach align (Vorgabe rechts).
     *
     * @param  Field  $field
     */
    private function image(Fpdi $pdf, array $field, string $path): void
    {
        $size = is_file($path) ? @getimagesize($path) : false;
        if ($size === false || $size[0] <= 0 || $size[1] <= 0) {
            return;
        }
        $w = (float) ($field['w'] ?? 0);
        $h = (float) ($field['h'] ?? 0);
        $scale = min($w / $size[0], $h / $size[1]);
        $iw = $size[0] * $scale;
        $ih = $size[1] * $scale;
        $x = (float) $field['x'] + match ($field['align'] ?? 'R') {
            'L' => 0.0,
            'C' => ($w - $iw) / 2,
            default => $w - $iw,
        };
        $pdf->Image($path, $x, (float) $field['y'], $iw, $ih);
    }

    /** Breite in mm. */
    private static function width(Fpdi $pdf, string $text, float $size, string $font = self::FONT, string $style = ''): float
    {
        return (float) $pdf->GetStringWidth($text, $font, $style, $size);
    }

    /**
     * Kreuz im Kästchen (x/y = linke obere Ecke, size = Kantenlänge).
     *
     * @param  Field  $field
     */
    private function check(Fpdi $pdf, array $field): void
    {
        $size = (float) ($field['size'] ?? 3);
        $inset = $size * 0.18;
        $x1 = (float) $field['x'] + $inset;
        $y1 = (float) $field['y'] + $inset;
        $x2 = (float) $field['x'] + $size - $inset;
        $y2 = (float) $field['y'] + $size - $inset;
        $pdf->SetLineWidth(0.35);
        $pdf->Line($x1, $y1, $x2, $y2);
        $pdf->Line($x1, $y2, $x2, $y1);
    }
}
