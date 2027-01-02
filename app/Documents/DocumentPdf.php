<?php

namespace App\Documents;

use TCPDF;

/**
 * PDF aus den Blöcken einer Dokumentvorlage (#585), A4 hoch, nur im Arbeitsspeicher. Der Kopf entsteht an einer Stelle
 * (`header`) mit dem Logo der Schule (#578, #812), ohne Logo mit dem Namen; Absenderzeile, Fusszeile und Ränder aus `Letterhead` (#641). Ein Entwurf trägt den Vermerk auf jeder Seite.
 *
 * Zeilen bricht die Klasse selbst um, weil ein Absatz normale und fette Stücke mischt. Zwei Durchgänge, damit die
 * Fusszeile die Anzahl Seiten kennt. `signers` einer Partei beschriftet ihre Linien, sonst gilt `SIGNERS`.
 *
 * @phpstan-type Run array{text: string, bold: bool, open: bool}
 * @phpstan-type Party array{name: string, signers?: list<string>}
 * @phpstan-type Block array{type: string, runs: list<Run>, right?: list<Run>}
 *
 * @phpstan-import-type Logo from DocumentLogo
 * @phpstan-import-type Paper from Letterhead
 *
 * @phpstan-type Meta array{title: string, sender: string, footer: string, draft: bool, parties: list<Party>, answer?: bool, logo?: Logo|null, paper?: Paper}
 */
final class DocumentPdf
{
    private const FONT = 'dejavusans';

    private const PAGE_WIDTH = 210.0;

    private const PAGE_HEIGHT = 297.0;

    /** Unterschrift zu zweien, Namen von Hand */
    public const SIGNERS = ['Name, Funktion, Unterschrift', 'Name, Funktion, Unterschrift'];

    private const SIGNATURE_HEIGHT = 72.0;

    /** Breite der linken Spalte einer zweispaltigen Zeile; passt «15.02.2027–26.02.2027». */
    private const COLUMN = 48.0;

    /** Satzspiegel aus den Rändern des Briefpapiers (#641). */
    private float $left = 25.0;

    private float $width = 160.0;

    private float $top = 32.0;

    private float $bottom = 272.0;

    private float $y = 32.0;

    private int $page = 0;

    /**
     * @param  list<Block>  $blocks
     * @param  Meta  $meta
     */
    public function render(array $blocks, array $meta): string
    {
        return $this->renderAll([$blocks], $meta);
    }

    /**
     * Mehrere Dokumente in einer Datei, z. B. Briefe zum Drucken (#739): Jedes beginnt auf einer neuen Seite und zählt seine Seiten selbst.
     *
     * @param  list<list<Block>>  $documents
     * @param  Meta  $meta
     */
    public function renderAll(array $documents, array $meta): string
    {
        $pages = [];
        $this->build($documents, $meta, $pages);

        return $this->build($documents, $meta, $pages)->Output('', 'S');
    }

    /**
     * @param  list<list<Block>>  $documents
     * @param  Meta  $meta
     * @param  array<int, int>  $counts  Seiten je Dokument; der erste Durchgang füllt sie
     */
    private function build(array $documents, array $meta, array &$counts): TCPDF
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
        $paper = $meta['paper'] ?? Letterhead::plain();
        $this->left = (float) $paper['left'];
        $this->width = self::PAGE_WIDTH - $paper['left'] - $paper['right'];
        $this->top = self::contentTop($meta);
        $this->bottom = self::PAGE_HEIGHT - $paper['bottom'];
        foreach ($documents as $number => $blocks) {
            $this->page = 0;
            $this->blocks($pdf, $blocks, $meta, $counts[$number] ?? 0);
            $counts[$number] = $this->page;
        }

        return $pdf;
    }

    /**
     * @param  list<Block>  $blocks
     * @param  Meta  $meta
     */
    private function blocks(TCPDF $pdf, array $blocks, array $meta, int $pages): void
    {
        $this->newPage($pdf, $meta, $pages);
        foreach ($blocks as $index => $block) {
            match ($block['type']) {
                DocumentMarkup::ROW => $this->row($pdf, $block['runs'], $block['right'] ?? [], $meta, $pages,
                    ($blocks[$index + 1]['type'] ?? '') === DocumentMarkup::ROW ? 1.2 : 3),
                DocumentMarkup::PAGE_BREAK => $this->newPage($pdf, $meta, $pages),
                DocumentMarkup::SIGNATURES => $this->signatures($pdf, $meta, $pages),
                DocumentMarkup::TITLE => $this->text($pdf, $block['runs'], $meta, $pages, 15, 6, 4, true),
                DocumentMarkup::HEADING => $this->text($pdf, $block['runs'], $meta, $pages, 11, 3, 1.5, true, false,
                    ($blocks[$index + 1]['type'] ?? '') === DocumentMarkup::SIGNATURES ? self::SIGNATURE_HEIGHT + 2
                        // zwei Antworten zum Ankreuzen bleiben bei der Unterschrift (#1081)
                        : (($meta['answer'] ?? false) && ($blocks[$index + 3]['type'] ?? '') === DocumentMarkup::SIGNATURES ? self::SIGNATURE_HEIGHT + 20 : 14)),
                DocumentMarkup::ITEM => $this->text($pdf, $block['runs'], $meta, $pages, 9.5, 0,
                    ($blocks[$index + 1]['type'] ?? '') === DocumentMarkup::ITEM ? 0.8 : 2.5, false, true),
                default => $this->text($pdf, $block['runs'], $meta, $pages, 9.5, 0, 2.5),
            };
        }
    }

    /** @param  Meta  $meta */
    private function newPage(TCPDF $pdf, array $meta, int $pages): void
    {
        $pdf->AddPage();
        $this->page++;
        $this->y = $this->top;
        $this->header($pdf, $meta);
        $pdf->SetTextColor(90, 90, 90);
        $pdf->SetFont(self::FONT, '', 7.5);
        $lines = ($meta['paper'] ?? Letterhead::plain())['footer'];
        foreach ($lines as $number => $line) {
            $pdf->SetXY($this->left, 281.5 - 3.6 * (count($lines) - $number));
            $pdf->Cell($this->width, 3.6, $line, 0, 0, 'L', false, '', 1);
        }
        $pdf->SetXY($this->left, 282);
        $pdf->Cell($this->width - 25, 4, $meta['footer'], 0, 0, 'L', false, '', 1);
        $pdf->SetXY($this->left + $this->width - 25, 282);
        $pdf->Cell(25, 4, 'Seite '.$this->page.' von '.$pages, 0, 0, 'R');
        $pdf->SetTextColor(0, 0, 0);
    }

    /**
     * Beginn des Texts: der obere Rand, mit einem Band über die ganze Breite mindestens dessen Unterkante samt Kopfzeile (#812).
     *
     * @param  Meta  $meta
     */
    public static function contentTop(array $meta): float
    {
        $band = LogoHead::band($meta['logo'] ?? null);

        return max((float) ($meta['paper'] ?? Letterhead::plain())['top'], $band > 0 ? $band + 12 : 0.0);
    }

    /**
     * Kopf jeder Seite: Logo rechts oben oder über die ganze Breite, sonst der Name der Schule; beim Entwurf der Vermerk.
     *
     * @param  Meta  $meta
     */
    private function header(TCPDF $pdf, array $meta): void
    {
        $paper = $meta['paper'] ?? Letterhead::plain();
        $logo = $meta['logo'] ?? null;
        $band = LogoHead::band($logo);
        LogoHead::draw($pdf, $logo, (float) $paper['right']);
        $pdf->SetTextColor(90, 90, 90);
        if ($logo === null) {
            $pdf->SetFont(self::FONT, '', 8.5);
            $pdf->SetXY($this->left, 14);
            $pdf->Cell(100, 5, $meta['sender'], 0, 0, 'L', false, '', 1);
        }
        if ($meta['draft']) {
            $pdf->SetTextColor(180, 30, 20);
            $pdf->SetFont(self::FONT, 'B', 10);
            // neben dem Logo ist links Platz, sonst rechts
            $beside = $logo !== null && $band === 0.0;
            $pdf->SetXY($beside ? $this->left : $this->left + $this->width - 40, $band > 0 ? $band + 1.5 : 14);
            $pdf->Cell(40, 5, 'ENTWURF', 0, 0, $beside ? 'L' : 'R');
        }
        if ($band === 0.0) {
            $pdf->SetDrawColor(180, 180, 180);
            $pdf->Line($this->left, 21, $this->left + $this->width, 21);
        }
        if ($paper['sender'] !== '') {
            $pdf->SetTextColor(90, 90, 90);
            $pdf->SetFont(self::FONT, '', 7.5);
            $pdf->SetXY($this->left, $band > 0 ? $band + 2 : 22);
            $pdf->Cell($this->width - ($band > 0 && $meta['draft'] ? 42 : 0), 4, $paper['sender'], 0, 0, 'L', false, '', 1);
        }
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
        $lines = $this->lines($pdf, $runs, $size, $this->width - $indent, $heading);
        $this->y += $this->y > $this->top ? $before : 0;
        if ($heading && $this->y + count($lines) * $height + $keep > $this->bottom) {
            $this->newPage($pdf, $meta, $pages);
        }
        foreach ($lines as $number => $line) {
            if ($this->y + $height > $this->bottom) {
                $this->newPage($pdf, $meta, $pages);
            }
            if ($item && $number === 0) {
                $pdf->SetFont(self::FONT, '', $size);
                $pdf->SetXY($this->left + 1, $this->y);
                $pdf->Cell(4, $height, '•');
            }
            $this->line($pdf, $line, $this->left + $indent, $size, $height);
            $this->y += $height;
        }
        $this->y += $after;
    }

    /**
     * Zeile einer zweispaltigen Liste ohne Rahmen; bleibt auf einer Seite, wenn sie auf eine passt.
     *
     * @param  list<Run>  $left
     * @param  list<Run>  $right
     * @param  Meta  $meta
     */
    private function row(TCPDF $pdf, array $left, array $right, array $meta, int $pages, float $after): void
    {
        $size = 9.5;
        $height = round($size * 0.53, 2);
        $columns = [
            [$this->left, $this->lines($pdf, $left, $size, self::COLUMN - 3, false)],
            [$this->left + self::COLUMN, $this->lines($pdf, $right, $size, $this->width - self::COLUMN, false)],
        ];
        $count = max(count($columns[0][1]), count($columns[1][1]));
        if ($this->y + $count * $height > $this->bottom && $count * $height < $this->bottom - $this->top) {
            $this->newPage($pdf, $meta, $pages);
        }
        for ($number = 0; $number < $count; $number++) {
            if ($this->y + $height > $this->bottom) {
                $this->newPage($pdf, $meta, $pages);
            }
            foreach ($columns as [$x, $lines]) {
                $this->line($pdf, $lines[$number] ?? [], $x, $size, $height);
            }
            $this->y += $height;
        }
        $this->y += $after;
    }

    /** @param  list<array{text: string, bold: bool, open: bool, width: float}>  $line */
    private function line(TCPDF $pdf, array $line, float $x, float $size, float $height): void
    {
        foreach ($line as $piece) {
            $pdf->SetFont(self::FONT, $piece['bold'] ? 'B' : '', $size);
            $piece['open'] ? $pdf->SetTextColor(180, 30, 20) : $pdf->SetTextColor(0, 0, 0);
            $pdf->SetXY($x, $this->y);
            $pdf->Cell($piece['width'] + 1, $height, $piece['text']);
            $x += $piece['width'];
        }
        $pdf->SetTextColor(0, 0, 0);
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
        if ($this->y + self::SIGNATURE_HEIGHT > $this->bottom) {
            $this->newPage($pdf, $meta, $pages);
        }
        $top = $this->y + 3;
        $width = ($this->width - 12) / 2;
        foreach ($meta['parties'] as $index => $party) {
            $x = $this->left + $index * ($width + 12);
            $pdf->SetFont(self::FONT, 'B', 9.5);
            $pdf->MultiCell($width, 10, $party['name'], 0, 'L', false, 1, $x, $top, true, 0, false, true, 10, 'T', true);
            $pdf->SetDrawColor(0, 0, 0);
            $pdf->SetFont(self::FONT, '', 7.5);
            foreach (['Ort, Datum', ...($party['signers'] ?? self::SIGNERS)] as $line => $label) {
                $offset = 22 + $line * 20;
                $pdf->Line($x, $top + $offset, $x + $width, $top + $offset);
                $pdf->MultiCell($width, 8, $label, 0, 'L', false, 1, $x, $top + $offset + 0.8, true, 0, false, true, 8, 'T', true);
            }
        }
        $this->y = $top + self::SIGNATURE_HEIGHT;
    }
}
