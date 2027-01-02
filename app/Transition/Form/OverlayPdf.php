<?php

namespace App\Transition\Form;

use App\Documents\DocumentLogo;
use RuntimeException;

/**
 * Overlay auf eine Vorlagen-PDF (U26): Vorlage als Hintergrund (TemplatePdf), Einträge an festen Koordinaten (TCPDF).
 * Layouts liegen in resources/forms/*.php (Feld → Millimeter ab der linken oberen Ecke). Einträge laufen nie über ihr
 * Feld hinaus: einzeilige Felder werden verkleinert (bis MIN_SIZE) und danach schmaler gesetzt, Textfelder verkleinert
 * und zuletzt mit «…» gekürzt (#65). Das PDF ist hell (schwarze Schrift auf der Vorlage) und wird nie gespeichert.
 *
 * Feldarten: text (eine Zeile, unten bündig), area (mehrzeilig), check (Kreuz im Kästchen), cover (Vorlagentext
 * weiss abdecken und durch eine Zeile ersetzen), coverarea (abdecken und mehrzeilig ersetzen), blank (nur abdecken),
 * line (waagrechte Linie)
 * und image (Bilddatei, Wert = Pfad, ins Feld eingepasst). Platzhalter der Schule (Kopf, Hinweise) nutzen font
 * «helvetica» (Metrik wie Arial der Vorlage) und style «B» für fett.
 *
 * @phpstan-type Field array{type: 'text'|'area'|'check'|'box'|'cover'|'coverarea'|'blank'|'image'|'logo'|'line', x: float|int, y: float|int, w?: float|int, h?: float|int, size?: float|int, align?: 'L'|'C'|'R', font?: string, style?: string, dash?: bool, color?: array{int, int, int}}
 * @phpstan-type Signature array{label: string, page?: int, x: float|int, y: float|int, width: float|int, height: float|int}
 * @phpstan-type CodeSpot array{qr: array{x: float|int, y: float|int, size: float|int}, text: array{x: float|int, y: float|int, rotate?: 0|90}, size?: float, label?: bool, page?: bool}
 * @phpstan-type Layout array{template: string, sha256: string, page: int, title: string, fields: array<string, Field>, signatures?: array<string, Signature>, code?: CodeSpot, style?: string, dash?: bool, logo?: Logo|null, source?: \Closure(): string, printed?: array<string, Field>, labels?: list<array{for: string, page: int, x: float, y: float, w: float, h: float}>}
 * @phpstan-type Options array{preview?: bool, placeholders?: 'visible'|'hidden'|null}
 * @phpstan-type Page array{0: Layout, 1: array<string, string|bool|null>, 2?: string|null, 3?: list<Mark>, 4?: Options}
 * @phpstan-type Mark array{x: float, y: float, width: float, height: float, image: string|null, text: string|null, page?: int}
 *
 * @phpstan-import-type Logo from DocumentLogo
 *
 * Formulare V8 (#825): `style` des Layouts gilt für alle Einträge ohne eigenen Stil (fett), `dash` setzt für einen vorhandenen,
 * aber leeren Wert «-»; ein fehlender Wert bleibt leer. Die Feldart box zeichnet das Kästchen immer und das Kreuz nach Wert.
 * Mit `preview` trägt jede Seite den Vermerk der Vorschau; `placeholders` setzt den Platzhalter von DeepSign in die
 * Unterschriftsfelder, sichtbar in der Vorschau, unsichtbar in der Datei zum Hochladen (Auflagen 2196, 2199).
 * Eingesetzte Werte können keinen Befehl von DeepSign auslösen (Auflage 2195).
 *
 * Eigene Übertrittsformulare (#933): `source` liefert das PDF des Hintergrunds statt `template`; `printed` nennt die Felder, deren
 * Beschriftung auf dem Hintergrund steht, `labels` die Beschriftungen auf dem Hintergrund einer neuen Ausgabe (FormsV8::offered).
 *
 * Dokumentcode (#199, Z5): Mit einem Code setzt render() auf jede Seite «Dokumentcode (für die Verwaltung):
 * XXXX-XXXX-XXXX» in Monospace (CODE_SIZE) und einen QR-Code nur mit dem Code an die Stelle «code» des Layouts – auf
 * freien Rand der Vorlage, nie über Felder (Test FormPdfTest). Liegt kein Rand unten frei, steht der Text senkrecht im
 * rechten Rand (rotate 90, von unten nach oben).
 *
 * Unterschrift vor Ort (#201, Z4): Mit Marken setzt render() je unterschreibende Person das Bild (Graustufen-PNG aus
 * App\Signature\SignatureImage, nur aus dem Speicher, ohne temporäre Datei) bzw. den eingetippten Namen in das
 * Unterschriftsfeld der Vorlage (Feld aus SignatureFields, unten bündig, Seitenverhältnis bleibt).
 *
 * PDF an die Eltern (#205, Z6): Mit Passwort verschlüsselt render() das ganze PDF mit AES-256 (Revision 6, PDF 2.0;
 * ENCRYPTION_MODE), Metadaten eingeschlossen; Ändern und Zusammenstellen gesperrt, Drucken und Kopieren erlaubt. Das
 * Passwort wird nirgends gespeichert.
 */
final class OverlayPdf
{
    public const FONT = 'dejavusans';

    public const SIZE = 9.0;

    public const MIN_SIZE = 6.0;

    public const MIN_AREA_SIZE = 5.0;

    /** schmalste Laufweite einzeiliger Felder in Prozent */
    public const MIN_STRETCH = 40;

    /** Dokumentcode: Schrift (Monospace) und Grösse in Punkt (#199, ≥ 11 pt) */
    public const CODE_FONT = 'dejavusansmono';

    public const CODE_SIZE = 11.0;

    /** Platzhalter von DeepSign für ein Unterschriftsfeld, ohne Adresse (Auflage 2196) */
    public const PLACEHOLDER = '#deepsign#';

    public const PREVIEW = 'VORSCHAU – nicht unterschreiben';

    /** Eintrag für «nicht erfasst» (Formulare V8) */
    public const DASH = '-';

    /** Text vor dem Code auf jeder Seite */
    public const CODE_LABEL = 'Dokumentcode (für die Verwaltung):';

    /** Verschlüsselung mit Passwort (#205): 4 = AES-256 Revision 6 (tc-lib-pdf-encrypt) */
    public const ENCRYPTION_MODE = 4;

    /** gesperrte Rechte im verschlüsselten PDF (TCPDF: Liste der gesperrten Rechte) */
    public const BLOCKED_PERMISSIONS = ['modify', 'assemble'];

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
     * Mit $code (kompakt, DocumentCode) zusätzlich der Dokumentcode auf jeder Seite; mit $marks die Unterschriften vor
     * Ort (#201).
     *
     * @param  Layout  $layout
     * @param  array<string, string|bool|null>  $values
     * @param  list<Mark>  $marks
     */
    public function render(array $layout, array $values, ?string $code = null, array $marks = [], #[\SensitiveParameter] ?string $password = null): string
    {
        return $this->renderPages([[$layout, $values, $code, $marks]], $password);
    }

    /**
     * Mehrere Seiten in einem PDF (z. B. leere Vorlage mit Vorder- und Rückseite); Titel aus dem ersten Layout. Dritter
     * Eintrag je Seite: Dokumentcode oder null, vierter: Unterschriften vor Ort.
     *
     * Mit $password wird das PDF verschlüsselt (#205).
     *
     * @param  list<array{0: Layout, 1: array<string, string|bool|null>, 2?: string|null, 3?: list<Mark>, 4?: Options}>  $pages
     */
    public function renderPages(array $pages, #[\SensitiveParameter] ?string $password = null): string
    {
        if ($pages === []) {
            throw new RuntimeException('Keine Seite.');
        }
        if ($password === '') {
            throw new RuntimeException('Leeres Passwort.');
        }
        $pdf = $this->blank($password);
        // Metadaten ohne Kindernamen (Auflage 20)
        $pdf->SetTitle($pages[0][0]['title']);
        foreach ($pages as $entry) {
            [$layout, $values] = $entry;
            $this->page($pdf, $layout);
            foreach ($layout['fields'] as $key => $field) {
                $value = $values[$key] ?? null;
                if ($field['type'] === 'box') {
                    $this->box($pdf, $field, $value === true);

                    continue;
                }
                if ($field['type'] === 'logo') {
                    $this->logo($pdf, $field, $layout['logo'] ?? null);

                    continue;
                }
                if ($field['type'] === 'line') {
                    $pdf->SetDrawColor(...($field['color'] ?? [0, 0, 0]));
                    $pdf->SetLineWidth(0.2);
                    $pdf->Line((float) $field['x'], (float) $field['y'], (float) $field['x'] + (float) ($field['w'] ?? 0), (float) $field['y']);
                    $pdf->SetDrawColor(0, 0, 0);

                    continue;
                }
                if ($value === null || $value === false || trim((string) $value) === '') {
                    if (! ($layout['dash'] ?? false) || ! ($field['dash'] ?? true) || ! array_key_exists($key, $values)) {
                        continue;
                    }
                    $value = self::DASH;
                }
                $field += ['style' => $layout['style'] ?? ''];
                $value = is_string($value) ? self::defused($value) : $value;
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
            foreach ($entry[3] ?? [] as $mark) {
                $this->mark($pdf, $mark);
            }
            $code = $entry[2] ?? null;
            if ($code !== null) {
                $this->code($pdf, $layout, $code);
            }
            $options = $entry[4] ?? [];
            if (($options['placeholders'] ?? null) !== null) {
                $this->placeholders($pdf, $layout, $options['placeholders'] === 'visible');
            }
            if ($options['preview'] ?? false) {
                $this->previewNote($pdf);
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
    private function page(TemplatePdf $pdf, array $layout): void
    {
        $source = isset($layout['source']) ? $pdf->setSourceData(($layout['source'])()) : $pdf->setSourceFile(base_path($layout['template']));
        $template = $pdf->importTemplatePage($source, $layout['page']);
        $size = $pdf->templateSize($template);
        $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
        $pdf->useTemplatePage($template, 0, 0, $size['width'], $size['height']);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetDrawColor(0, 0, 0);
    }

    private function blank(#[\SensitiveParameter] ?string $password = null): TemplatePdf
    {
        $pdf = new TemplatePdf('P', 'mm', 'A4', true, 'UTF-8', false);
        if ($password !== null) {
            // vor allen Seiten und Schriften: TCPDF 7 baut die Engine dafür neu auf
            $pdf->setProtection(self::BLOCKED_PERMISSIONS, $password, null, self::ENCRYPTION_MODE);
        }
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

    private ?TemplatePdf $measure = null;

    private function measure(): TemplatePdf
    {
        if ($this->measure === null) {
            $this->measure = $this->blank();
            $this->measure->AddPage();
        }

        return $this->measure;
    }

    /** @param  Field  $field */
    private function text(TemplatePdf $pdf, array $field, string $text): void
    {
        $fit = $this->fitLine($field, $text);
        $w = (float) ($field['w'] ?? 0);
        $pdf->SetFont($field['font'] ?? self::FONT, $field['style'] ?? '', $fit['size']);
        $pdf->setFontStretching($fit['stretch']);
        $pdf->SetTextColor(...($field['color'] ?? [0, 0, 0]));
        $pdf->SetXY((float) $field['x'], (float) $field['y']);
        $pdf->Cell($w, (float) ($field['h'] ?? 4), $fit['text'], 0, 0, $field['align'] ?? 'L', false, '', 0, true, 'T', 'B');
        $pdf->setFontStretching(100);
        $pdf->SetTextColor(0, 0, 0);
    }

    /** @param  Field  $field */
    private function area(TemplatePdf $pdf, array $field, string $text): void
    {
        $fit = $this->fitArea($field, $text);
        $pdf->SetFont($field['font'] ?? self::FONT, $field['style'] ?? '', $fit['size']);
        $h = (float) ($field['h'] ?? 0);
        $pdf->SetTextColor(...($field['color'] ?? [0, 0, 0]));
        $pdf->MultiCell((float) ($field['w'] ?? 0), $h, $fit['text'], 0, 'L', false, 1, (float) $field['x'], (float) $field['y'], true, 0, false, false, $h, 'T');
        $pdf->SetTextColor(0, 0, 0);
    }

    /** @param  Field  $field */
    private function cover(TemplatePdf $pdf, array $field, string $text): void
    {
        $this->whiteout($pdf, $field);
        $this->text($pdf, $field, $text);
    }

    /** @param  Field  $field */
    private function coverArea(TemplatePdf $pdf, array $field, string $text): void
    {
        $this->whiteout($pdf, $field);
        $this->area($pdf, $field, $text);
    }

    /** @param  Field  $field */
    private function whiteout(TemplatePdf $pdf, array $field): void
    {
        $pdf->SetFillColor(255, 255, 255);
        $pdf->Rect((float) $field['x'], (float) $field['y'], (float) ($field['w'] ?? 0), (float) ($field['h'] ?? 0), 'F');
    }

    /**
     * Bild (PNG/JPEG) ins Feld eingepasst, Seitenverhältnis bleibt, Ausrichtung nach align (Vorgabe rechts).
     *
     * @param  Field  $field
     */
    private function image(TemplatePdf $pdf, array $field, string $path): void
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

    /**
     * Unterschrift vor Ort im Feld: Bild eingepasst (Seitenverhältnis, unten links bündig) oder der eingetippte Name.
     *
     * @param  Mark  $mark
     */
    private function mark(TemplatePdf $pdf, array $mark): void
    {
        $png = $mark['image'];
        if ($png !== null) {
            // Abmessungen aus dem Kopf des (selbst kodierten) PNG; kein getimagesize, keine Datei
            $size = unpack('Nwidth/Nheight', substr($png, 16, 8));
            if (! is_array($size) || (int) $size['width'] <= 0 || (int) $size['height'] <= 0) {
                return;
            }
            $scale = min($mark['width'] / (int) $size['width'], $mark['height'] / (int) $size['height']);
            $w = (int) $size['width'] * $scale;
            $h = (int) $size['height'] * $scale;
            $pdf->Image('@'.$png, $mark['x'], $mark['y'] + $mark['height'] - $h, $w, $h, 'PNG');

            return;
        }
        if ($mark['text'] !== null && $mark['text'] !== '') {
            $this->text($pdf, ['type' => 'text', 'x' => $mark['x'], 'y' => $mark['y'], 'w' => $mark['width'], 'h' => $mark['height'], 'size' => 11.0, 'style' => 'I'], self::defused($mark['text']));
        }
    }

    /**
     * Dokumentcode an der Stelle «code» des Layouts: Zeile in Monospace und QR-Code (Fehlerkorrektur M) nur mit dem
     * Code, ohne URL und ohne Namen (Auflage 614).
     *
     * @param  Layout  $layout
     */
    private function code(TemplatePdf $pdf, array $layout, string $code): void
    {
        $spot = $layout['code'] ?? throw new RuntimeException('Layout ohne Stelle für den Dokumentcode.');
        $size = $spot['size'] ?? self::CODE_SIZE;
        $line = (($spot['label'] ?? true) ? self::CODE_LABEL.' ' : '').DocumentCode::format($code);
        $qr = $spot['qr'];
        // mehrseitige Dokumente: Seitenzahl nur im QR-Code, damit der Scan beide Seiten zusammenführt (Auflage 2200)
        $pdf->write2DBarcode(($spot['page'] ?? false) ? DocumentCode::withPage($code, $layout['page']) : $code, 'QRCODE,M', (float) $qr['x'], (float) $qr['y'], (float) $qr['size'], (float) $qr['size'], [
            'border' => false,
            'padding' => 0,
            'fgcolor' => [0, 0, 0],
            'bgcolor' => false,
        ], 'N');
        $pdf->SetFont(self::CODE_FONT, '', $size);
        $pdf->setFontStretching(100);
        $x = (float) $spot['text']['x'];
        $y = (float) $spot['text']['y'];
        $width = self::width($pdf, $line, $size, self::CODE_FONT);
        if (($spot['text']['rotate'] ?? 0) === 90) {
            // senkrecht von unten nach oben: (x, y) ist der Anfang der Zeile unten links
            $pdf->StartTransform();
            $pdf->Rotate(90, $x, $y);
            $pdf->SetXY($x, $y);
            $pdf->Cell($width, self::codeHeight(), $line, 0, 0, 'L', false, '', 0, false, 'T', 'T');
            $pdf->StopTransform();

            return;
        }
        $pdf->SetXY($x, $y);
        $pdf->Cell($width, self::codeHeight(), $line, 0, 0, 'L', false, '', 0, false, 'T', 'T');
    }

    /**
     * Freitext kann Befehle von DeepSign enthalten (Beobachter, Signaturstufe): das Rautezeichen davor trennen (Auflage 2195).
     */
    public static function defused(string $text): string
    {
        return (string) preg_replace('/#(?=\s*deepsign)/iu', '# ', $text);
    }

    /** @param  Layout  $layout */
    private function placeholders(TemplatePdf $pdf, array $layout, bool $visible): void
    {
        $pdf->SetFont('helvetica', '', 10);
        $pdf->SetTextColor(0, 88, 130);
        // unsichtbar: Der Text steht in der Datei, wird aber nicht gezeichnet
        $pdf->setTextRenderingMode(0, $visible, false);
        foreach ($layout['signatures'] ?? [] as $field) {
            $pdf->SetXY((float) $field['x'] + 2, (float) $field['y'] + 2);
            $pdf->Cell((float) $field['width'] - 4, 5, self::PLACEHOLDER, 0, 0, 'L', false, '', 0, false, 'T', 'T');
        }
        $pdf->setTextRenderingMode(0, true, false);
        $pdf->SetTextColor(0, 0, 0);
    }

    private function previewNote(TemplatePdf $pdf): void
    {
        $width = $pdf->getPageWidth();
        $height = $pdf->getPageHeight();
        $pdf->StartTransform();
        $pdf->setAlpha(0.16);
        $pdf->SetFont('helvetica', 'B', 34);
        $pdf->SetTextColor(160, 0, 0);
        $pdf->Rotate(52, $width / 2, $height / 2);
        // nie links vom Rand: negative Werte zählt TCPDF von rechts
        $pdf->SetXY(0, $height / 2 - 10);
        $pdf->Cell($width, 20, self::PREVIEW, 0, 0, 'C', false, '', 0, false, 'T', 'M');
        $pdf->setAlpha(1);
        $pdf->StopTransform();
        $pdf->SetTextColor(0, 0, 0);
    }

    /** Höhe der Code-Zeile in mm. */
    public static function codeHeight(): float
    {
        return round(self::CODE_SIZE * 25.4 / 72 * 1.15, 2);
    }

    /** Breite der Code-Zeile in mm (für Tests und Layouts). */
    public function codeWidth(): float
    {
        return self::width($this->measure(), self::CODE_LABEL.' XXXX-XXXX-XXXX', self::CODE_SIZE, self::CODE_FONT);
    }

    /** Breite in mm. */
    private static function width(TemplatePdf $pdf, string $text, float $size, string $font = self::FONT, string $style = ''): float
    {
        return (float) $pdf->GetStringWidth($text, $font, $style, $size);
    }

    /**
     * Kästchen mit oder ohne Kreuz.
     *
     * @param  Field  $field
     */
    private function box(TemplatePdf $pdf, array $field, bool $checked): void
    {
        $size = (float) ($field['size'] ?? 3);
        $pdf->SetLineWidth(0.25);
        $pdf->SetDrawColor(61, 87, 107);
        $pdf->Rect((float) $field['x'], (float) $field['y'], $size, $size);
        $pdf->SetDrawColor(0, 0, 0);
        if ($checked) {
            $this->check($pdf, $field, 0.7);
        }
    }

    /**
     * Logo der Schule, links bündig ins Feld eingepasst.
     *
     * @param  Field  $field
     * @param  Logo|null  $logo
     */
    private function logo(TemplatePdf $pdf, array $field, ?array $logo): void
    {
        if ($logo === null) {
            return;
        }
        $scale = min((float) ($field['w'] ?? 0) / max(1, $logo['width']), (float) ($field['h'] ?? 0) / max(1, $logo['height']));
        $pdf->Image('@'.$logo['bytes'], (float) $field['x'], (float) $field['y'], $logo['width'] * $scale, $logo['height'] * $scale, $logo['mime'] === 'image/png' ? 'PNG' : 'JPEG');
    }

    /**
     * Kreuz im Kästchen (x/y = linke obere Ecke, size = Kantenlänge).
     *
     * @param  Field  $field
     */
    private function check(TemplatePdf $pdf, array $field, float $line = 0.35): void
    {
        $size = (float) ($field['size'] ?? 3);
        $inset = $size * 0.18;
        $x1 = (float) $field['x'] + $inset;
        $y1 = (float) $field['y'] + $inset;
        $x2 = (float) $field['x'] + $size - $inset;
        $y2 = (float) $field['y'] + $size - $inset;
        $pdf->SetLineWidth($line);
        $pdf->Line($x1, $y1, $x2, $y2);
        $pdf->Line($x1, $y2, $x2, $y1);
    }
}
