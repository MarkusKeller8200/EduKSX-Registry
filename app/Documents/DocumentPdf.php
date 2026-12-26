<?php

namespace App\Documents;

use TCPDF;

/**
 * PDF aus den Blöcken einer Dokumentvorlage (#585), A4 hoch, nur im Arbeitsspeicher. Der Kopf entsteht an einer Stelle
 * (`header`); dort kommt später das Logo der Schule hin (#578). Ein Entwurf trägt den Vermerk auf jeder Seite.
 *
 * Zeilen bricht die Klasse selbst um, weil ein Absatz normale und fette Stücke mischt. Zwei Durchgänge, damit die
 * Fusszeile die Anzahl Seiten kennt.
 *
 * @phpstan-type Run array{text: string, bold: bool, open: bool}
 * @phpstan-type Party array{name: string}
 * @phpstan-type Meta array{title: string, sender: string, footer: string, draft: bool, parties: list<Party>}
 */
final class DocumentPdf
{
    private const FONT = 'dejavusans';

    private const LEFT = 25.0;

    private const WIDTH = 160.0;

    private const TOP = 32.0;

    private const BOTTOM = 272.0;

    private const SIGNATURE_HEIGHT = 72.0;

    private float $y = self::TOP;

    private int $page = 0;

    /**
     * @param  list<array{type: string, runs: list<Run>}>  $blocks
     * @param  Meta  $meta
     */
    public function render(array $blocks, array $meta): string
    {
        $this->build($blocks, $meta, 0);

        return $this->build($blocks, $meta, $this->page)->Output('', 'S');
    }

    /**
     * @param  list<array{type: string, runs: list<Run>}>  $blocks
     * @param  Meta  $meta
     */
    private function build(array $blocks, array $meta, int $pages): TCPDF
    {
        $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(0, 0, 0);
        $pdf->SetAutoPageBreak(false, 0);
        $pdf->setCellPaddings(0, 0, 0, 0);
        $pdf->SetCreator('EduKSX-Registry');
        $pdf->SetAuthor($meta['sender']);
        $pdf->SetTitle($meta['title']);
        $this->page = 0;
        $this->newPage($pdf, $meta, $pages);
        foreach ($blocks as $index => $block) {
            match ($block['type']) {
                DocumentMarkup::PAGE_BREAK => $this->newPage($pdf, $meta, $pages),
                DocumentMarkup::SIGNATURES => $this->signatures($pdf, $meta, $pages),
                DocumentMarkup::TITLE => $this->text($pdf, $block['runs'], $meta, $pages, 15, 6, 4, true),
                DocumentMarkup::HEADING => $this->text($pdf, $block['runs'], $meta, $pages, 11, 3, 1.5, true, false,
                    ($blocks[$index + 1]['type'] ?? '') === DocumentMarkup::SIGNATURES ? self::SIGNATURE_HEIGHT + 2 : 14),
                DocumentMarkup::ITEM => $this->text($pdf, $block['runs'], $meta, $pages, 9.5, 0,
                    ($blocks[$index + 1]['type'] ?? '') === DocumentMarkup::ITEM ? 0.8 : 2.5, false, true),
                default => $this->text($pdf, $block['runs'], $meta, $pages, 9.5, 0, 2.5),
            };
        }

        return $pdf;
    }

    /** @param  Meta  $meta */
    private function newPage(TCPDF $pdf, array $meta, int $pages): void
    {
        $pdf->AddPage();
        $this->page++;
        $this->y = self::TOP;
        $this->header($pdf, $meta);
        $pdf->SetTextColor(90, 90, 90);
        $pdf->SetFont(self::FONT, '', 7.5);
        $pdf->SetXY(self::LEFT, 282);
        $pdf->Cell(self::WIDTH - 25, 4, $meta['footer'], 0, 0, 'L', false, '', 1);
        $pdf->SetXY(self::LEFT + self::WIDTH - 25, 282);
        $pdf->Cell(25, 4, 'Seite '.$this->page.' von '.$pages, 0, 0, 'R');
        $pdf->SetTextColor(0, 0, 0);
    }

    /**
     * Kopf jeder Seite: Name der Schule (hier folgt das Logo, #578), beim Entwurf der Vermerk.
     *
     * @param  Meta  $meta
     */
    private function header(TCPDF $pdf, array $meta): void
    {
        $pdf->SetTextColor(90, 90, 90);
        $pdf->SetFont(self::FONT, '', 8.5);
        $pdf->SetXY(self::LEFT, 14);
        $pdf->Cell(100, 5, $meta['sender'], 0, 0, 'L', false, '', 1);
        if ($meta['draft']) {
            $pdf->SetTextColor(180, 30, 20);
            $pdf->SetFont(self::FONT, 'B', 10);
            $pdf->SetXY(self::LEFT + 100, 14);
            $pdf->Cell(self::WIDTH - 100, 5, 'ENTWURF', 0, 0, 'R');
        }
        $pdf->SetDrawColor(180, 180, 180);
        $pdf->Line(self::LEFT, 21, self::LEFT + self::WIDTH, 21);
    }

    /**
     * Absatz, Überschrift oder Punkt setzen. Überschriften stehen nie allein am Seitenende: `$keep` ist der
     * Platz, der darunter frei bleiben muss.
     *
     * @param  list<Run>  $runs
     * @param  Meta  $meta
     */
    private function text(TCPDF $pdf, array $runs, array $meta, int $pages, float $size, float $before, float $after, bool $heading = false, bool $item = false, float $keep = 14): void
    {
        $height = round($size * 0.53, 2);
        $indent = $item ? 5.0 : 0.0;
        $lines = $this->lines($pdf, $runs, $size, self::WIDTH - $indent, $heading);
        $this->y += $this->y > self::TOP ? $before : 0;
        if ($heading && $this->y + count($lines) * $height + $keep > self::BOTTOM) {
            $this->newPage($pdf, $meta, $pages);
        }
        foreach ($lines as $number => $line) {
            if ($this->y + $height > self::BOTTOM) {
                $this->newPage($pdf, $meta, $pages);
            }
            if ($item && $number === 0) {
                $pdf->SetFont(self::FONT, '', $size);
                $pdf->SetXY(self::LEFT + 1, $this->y);
                $pdf->Cell(4, $height, '•');
            }
            $x = self::LEFT + $indent;
            foreach ($line as $piece) {
                $pdf->SetFont(self::FONT, $piece['bold'] ? 'B' : '', $size);
                $piece['open'] ? $pdf->SetTextColor(180, 30, 20) : $pdf->SetTextColor(0, 0, 0);
                $pdf->SetXY($x, $this->y);
                $pdf->Cell($piece['width'] + 1, $height, $piece['text']);
                $x += $piece['width'];
            }
            $pdf->SetTextColor(0, 0, 0);
            $this->y += $height;
        }
        $this->y += $after;
    }

    /**
     * Zeilen umbrechen; ein Wort, das länger ist als die Zeile, wird getrennt.
     *
     * @param  list<Run>  $runs
     * @return list<list<array{text: string, bold: bool, open: bool, width: float}>>
     */
    private function lines(TCPDF $pdf, array $runs, float $size, float $max, bool $bold): array
    {
        $lines = [[]];
        $used = 0.0;
        foreach ($runs as $run) {
            $run['bold'] = $run['bold'] || $bold;
            $style = $run['bold'] ? 'B' : '';
            foreach (preg_split('/(\n|[ \t]+)/u', $run['text'], -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
                if ($word === "\n") {
                    $lines[] = [];
                    $used = 0.0;

                    continue;
                }
                $space = trim($word, " \t") === '';
                $word = $space ? ' ' : $word;
                $parts = $pdf->GetStringWidth($word, self::FONT, $style, $size) > $max ? mb_str_split($word) : [$word];
                foreach ($parts as $part) {
                    $width = (float) $pdf->GetStringWidth($part, self::FONT, $style, $size);
                    if ($used + $width > $max && ! $space) {
                        $lines[] = [];
                        $used = 0.0;
                    }
                    if ($space && $used === 0.0) {
                        continue;
                    }
                    $current = array_key_last($lines);
                    $last = array_key_last($lines[$current]);
                    if ($last !== null && $lines[$current][$last]['bold'] === $run['bold'] && $lines[$current][$last]['open'] === $run['open']) {
                        $lines[$current][$last]['text'] .= $part;
                        $lines[$current][$last]['width'] += $width;
                    } else {
                        $lines[$current][] = ['text' => $part, 'bold' => $run['bold'], 'open' => $run['open'], 'width' => $width];
                    }
                    $used += $width;
                }
            }
        }

        return $lines;
    }

    /**
     * Unterschriften: je Partei eine Spalte mit Ort und Datum und zwei Linien (Unterschrift zu zweien); bleibt auf einer
     * Seite.
     *
     * @param  Meta  $meta
     */
    private function signatures(TCPDF $pdf, array $meta, int $pages): void
    {
        if ($this->y + self::SIGNATURE_HEIGHT > self::BOTTOM) {
            $this->newPage($pdf, $meta, $pages);
        }
        $top = $this->y + 3;
        $width = (self::WIDTH - 12) / 2;
        foreach ($meta['parties'] as $index => $party) {
            $x = self::LEFT + $index * ($width + 12);
            $pdf->SetFont(self::FONT, 'B', 9.5);
            $pdf->MultiCell($width, 10, $party['name'], 0, 'L', false, 1, $x, $top, true, 0, false, true, 10, 'T', true);
            $pdf->SetDrawColor(0, 0, 0);
            $pdf->SetFont(self::FONT, '', 7.5);
            foreach (['Ort, Datum' => 22, 'Name, Funktion, Unterschrift' => 42, 'Name, Funktion, Unterschrift ' => 62] as $label => $offset) {
                $pdf->Line($x, $top + $offset, $x + $width, $top + $offset);
                $pdf->SetXY($x, $top + $offset + 0.8);
                $pdf->Cell($width, 4, trim($label));
            }
        }
        $this->y = $top + self::SIGNATURE_HEIGHT;
    }
}
