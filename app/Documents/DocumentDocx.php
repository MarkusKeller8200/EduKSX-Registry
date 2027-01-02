<?php

namespace App\Documents;

use App\Support\MemoryZip;

/**
 * Word-Datei (.docx) aus den Blöcken einer Dokumentvorlage (#579): schlankes OOXML nach ECMA-376, ohne weitere
 * Abhängigkeit, nur im Arbeitsspeicher (`MemoryZip`). A4 hoch mit den Rändern des PDF, Kopfzeile mit Logo bzw. Name der
 * Schule, Fusszeile mit Seitenzahl, echte Formatvorlagen (Titel, Überschrift 1, Aufzählungszeichen), Aufzählung über
 * `numbering.xml`, zweispaltige Zeilen als Tabelle ohne Rahmen. Jeder Text wird als XML maskiert.
 *
 * @phpstan-import-type Logo from DocumentLogo
 * @phpstan-import-type Run from DocumentPdf
 * @phpstan-import-type Block from DocumentPdf
 * @phpstan-import-type Meta from DocumentPdf
 */
final class DocumentDocx
{
    public const MIME = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

    private const NAMESPACES = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"';

    private const RELATION = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/';

    private const RED = 'B41E14';

    /** Twips je mm. */
    private const MM = 56.693;

    /** Satzbreite in Twips, aus den Rändern des Briefpapiers (#641). */
    private int $width = 9071;

    /** Linke Spalte einer zweispaltigen Zeile (48 mm). */
    private const COLUMN = 2721;

    /**
     * @param  list<Block>  $blocks
     * @param  Meta  $meta
     */
    public function render(array $blocks, array $meta): string
    {
        $paper = $meta['paper'] ?? Letterhead::plain();
        $this->width = (int) round((210 - $paper['left'] - $paper['right']) * self::MM);
        $logo = $meta['logo'] ?? null;
        $image = $logo === null ? '' : ($logo['mime'] === 'image/png' ? 'logo.png' : 'logo.jpeg');
        $zip = new MemoryZip;
        $zip->add('[Content_Types].xml', $this->contentTypes());
        $zip->add('_rels/.rels', $this->relations([
            'rId1' => ['officeDocument', 'word/document.xml'],
        ], ['rId2' => ['http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties', 'docProps/core.xml']]));
        $zip->add('docProps/core.xml', $this->properties($meta));
        $zip->add('word/_rels/document.xml.rels', $this->relations([
            'rId1' => ['styles', 'styles.xml'], 'rId2' => ['numbering', 'numbering.xml'],
            'rId3' => ['header', 'header1.xml'], 'rId4' => ['footer', 'footer1.xml'],
        ]));
        $zip->add('word/document.xml', $this->document($blocks, $meta));
        $zip->add('word/styles.xml', $this->styles());
        $zip->add('word/numbering.xml', $this->numbering());
        $zip->add('word/header1.xml', $this->header($meta));
        $zip->add('word/footer1.xml', $this->footer($meta));
        if ($logo !== null) {
            $zip->add('word/_rels/header1.xml.rels', $this->relations(['rId1' => ['image', 'media/'.$image]]));
            $zip->add('word/media/'.$image, $logo['bytes']);
        }

        return $zip->bytes();
    }

    /**
     * @param  list<Block>  $blocks
     * @param  Meta  $meta
     */
    private function document(array $blocks, array $meta): string
    {
        $paper = ['top' => DocumentPdf::contentTop($meta)] + ($meta['paper'] ?? Letterhead::plain());
        // unter einem Band über die ganze Breite beginnt die Kopfzeile erst nach dem Bild (#812)
        $band = LogoHead::band($meta['logo'] ?? null);
        $margins = implode(' ', array_map(fn (string $side): string => 'w:'.$side.'="'.(int) round($paper[$side] * self::MM).'"', ['top', 'right', 'bottom', 'left']));
        $body = '';
        $rows = '';
        foreach ($blocks as $block) {
            if ($block['type'] === DocumentMarkup::ROW) {
                $rows .= '<w:tr><w:trPr><w:cantSplit/></w:trPr>'
                    .$this->cell(self::COLUMN, $this->paragraph($block['runs'], 'Tabellentext'))
                    .$this->cell($this->width - self::COLUMN, $this->paragraph($block['right'] ?? [], 'Tabellentext')).'</w:tr>';

                continue;
            }
            if ($rows !== '') {
                $body .= $this->table([self::COLUMN, $this->width - self::COLUMN], $rows);
                $rows = '';
            }
            $body .= match ($block['type']) {
                DocumentMarkup::PAGE_BREAK => '<w:p><w:r><w:br w:type="page"/></w:r></w:p>',
                DocumentMarkup::SIGNATURES => $this->signatures($meta['parties']),
                DocumentMarkup::TITLE => $this->paragraph($block['runs'], 'Title'),
                DocumentMarkup::HEADING => $this->paragraph($block['runs'], 'Heading1'),
                DocumentMarkup::ITEM => $this->paragraph($block['runs'], 'ListBullet'),
                default => $this->paragraph($block['runs']),
            };
        }
        if ($rows !== '') {
            $body .= $this->table([self::COLUMN, $this->width - self::COLUMN], $rows).'<w:p/>';
        }

        return $this->xml('<w:document '.self::NAMESPACES.'><w:body>'.$body
            .'<w:sectPr><w:headerReference w:type="default" r:id="rId3"/><w:footerReference w:type="default" r:id="rId4"/>'
            .'<w:pgSz w:w="11906" w:h="16838"/>'
            .'<w:pgMar '.$margins.' w:header="'.($band > 0 ? (int) round(($band + 1.5) * self::MM) : 567).'" w:footer="567" w:gutter="0"/>'
            .'</w:sectPr></w:body></w:document>');
    }

    /** @param  list<Run>  $runs */
    private function paragraph(array $runs, string $style = '', string $properties = ''): string
    {
        $properties = ($style !== '' ? '<w:pStyle w:val="'.$style.'"/>' : '').$properties;
        $content = '';
        foreach ($runs as $run) {
            $content .= $this->run($run['text'], $run['bold'], $run['open'] ? self::RED : '');
        }

        return '<w:p>'.($properties !== '' ? '<w:pPr>'.$properties.'</w:pPr>' : '').$content.'</w:p>';
    }

    /** Text eines Stücks; Zeilenumbruch und Tabulator als eigene Elemente. */
    private function run(string $text, bool $bold = false, string $color = ''): string
    {
        $properties = ($bold ? '<w:b/>' : '').($color !== '' ? '<w:color w:val="'.$color.'"/>' : '');
        $content = '';
        foreach (preg_split('/([\n\t])/', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
            $content .= match ($part) {
                "\n" => '<w:br/>',
                "\t" => '<w:tab/>',
                default => '<w:t xml:space="preserve">'.$this->escape($part).'</w:t>',
            };
        }

        return '<w:r>'.($properties !== '' ? '<w:rPr>'.$properties.'</w:rPr>' : '').$content.'</w:r>';
    }

    /**
     * Tabelle ohne Rahmen mit festen Spalten.
     *
     * @param  list<int>  $widths
     */
    private function table(array $widths, string $rows): string
    {
        $none = implode('', array_map(fn (string $side): string => '<w:'.$side.' w:val="nil"/>', ['top', 'left', 'bottom', 'right', 'insideH', 'insideV']));
        $grid = implode('', array_map(fn (int $width): string => '<w:gridCol w:w="'.$width.'"/>', $widths));

        return '<w:tbl><w:tblPr><w:tblW w:w="'.array_sum($widths).'" w:type="dxa"/><w:tblBorders>'.$none.'</w:tblBorders>'
            .'<w:tblLayout w:type="fixed"/><w:tblCellMar><w:left w:w="0" w:type="dxa"/><w:right w:w="170" w:type="dxa"/></w:tblCellMar></w:tblPr>'
            .'<w:tblGrid>'.$grid.'</w:tblGrid>'.$rows.'</w:tbl>';
    }

    private function cell(int $width, string $content): string
    {
        return '<w:tc><w:tcPr><w:tcW w:w="'.$width.'" w:type="dxa"/></w:tcPr>'.$content.'</w:tc>';
    }

    /**
     * Unterschriften wie im PDF: je Partei eine Spalte mit Ort und Datum und zwei Linien.
     *
     * @param  list<array{name: string, signers?: list<string>}>  $parties
     */
    private function signatures(array $parties): string
    {
        $width = intdiv($this->width, max(1, count($parties)));
        $cells = '';
        foreach ($parties as $party) {
            $content = '<w:p><w:pPr><w:keepNext/></w:pPr>'.$this->run($party['name'], true).'</w:p>';
            foreach (['Ort, Datum', ...($party['signers'] ?? DocumentPdf::SIGNERS)] as $label) {
                $content .= '<w:p><w:pPr><w:pStyle w:val="Unterschrift"/><w:keepNext/></w:pPr>'.$this->run($label).'</w:p>';
            }
            $cells .= $this->cell($width, $content);
        }

        return $this->table(array_fill(0, count($parties), $width), '<w:tr><w:trPr><w:cantSplit/></w:trPr>'.$cells.'</w:tr>').'<w:p/>';
    }

    /** @param  Meta  $meta */
    private function header(array $meta): string
    {
        $sender = ($meta['paper'] ?? Letterhead::plain())['sender'];
        $logo = $meta['logo'] ?? null;
        $tab = '<w:r><w:tab/></w:r>';
        $draft = $meta['draft'] ? $this->run('ENTWURF', true, self::RED) : '';
        // Logo rechts oben: der Vermerk steht links davon; sonst Name bzw. Band und der Vermerk rechts
        $content = match (true) {
            $logo === null => $this->run($meta['sender']).($draft !== '' ? $tab.$draft : ''),
            LogoHead::full($logo) => $this->image($logo).($draft !== '' ? $tab.$draft : ''),
            default => $draft.$tab.$this->image($logo),
        };

        return $this->xml('<w:hdr '.self::NAMESPACES.'><w:p><w:pPr><w:pStyle w:val="Header"/></w:pPr>'.$content.'</w:p>'
            .($sender !== '' ? '<w:p><w:pPr><w:pStyle w:val="Absender"/></w:pPr>'.$this->run($sender).'</w:p>' : '').'</w:hdr>');
    }

    /**
     * Rechts oben im Text der Kopfzeile, als Band über die ganze Breite an die Seite geheftet.
     *
     * @param  Logo  $logo
     */
    private function image(array $logo): string
    {
        ['x' => $x, 'width' => $width, 'height' => $height] = LogoHead::box($logo, 0);
        $emu = fn (float $mm): int => (int) round($mm * 36000);
        $size = 'cx="'.$emu($width).'" cy="'.$emu($height).'"';
        $space = 'xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" distT="0" distB="0" distL="0" distR="0"';
        $full = LogoHead::full($logo);
        $open = $full
            ? '<wp:anchor '.$space.' simplePos="0" relativeHeight="1" behindDoc="1" locked="0" layoutInCell="1" allowOverlap="1"><wp:simplePos x="0" y="0"/>'
                .'<wp:positionH relativeFrom="page"><wp:posOffset>'.$emu($x).'</wp:posOffset></wp:positionH><wp:positionV relativeFrom="page"><wp:posOffset>0</wp:posOffset></wp:positionV>'
            : '<wp:inline '.$space.'>';

        return '<w:r><w:drawing>'.$open
            .'<wp:extent '.$size.'/>'.($full ? '<wp:effectExtent l="0" t="0" r="0" b="0"/><wp:wrapNone/>' : '').'<wp:docPr id="1" name="Logo" descr="Logo der Schule"/>'
            .'<a:graphic xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture">'
            .'<pic:pic xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:nvPicPr><pic:cNvPr id="1" name="Logo"/><pic:cNvPicPr/></pic:nvPicPr>'
            .'<pic:blipFill><a:blip r:embed="rId1"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill>'
            .'<pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext '.$size.'/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr>'
            .'</pic:pic></a:graphicData></a:graphic>'.($full ? '</wp:anchor>' : '</wp:inline>').'</w:drawing></w:r>';
    }

    /** @param  Meta  $meta */
    private function footer(array $meta): string
    {
        $field = fn (string $name): string => '<w:fldSimple w:instr=" '.$name.' "><w:r><w:t>1</w:t></w:r></w:fldSimple>';

        $lines = implode('', array_map(fn (string $line): string => '<w:p><w:pPr><w:pStyle w:val="Footer"/></w:pPr>'.$this->run($line).'</w:p>', ($meta['paper'] ?? Letterhead::plain())['footer']));

        return $this->xml('<w:ftr '.self::NAMESPACES.'>'.$lines.'<w:p><w:pPr><w:pStyle w:val="Footer"/></w:pPr>'
            .$this->run($meta['footer']).'<w:r><w:tab/></w:r>'.$this->run('Seite ').$field('PAGE').$this->run(' von ').$field('NUMPAGES')
            .'</w:p></w:ftr>');
    }

    private function styles(): string
    {
        $style = fn (string $id, string $name, string $paragraph, string $run = '', string $extra = ''): string => '<w:style w:type="paragraph" w:styleId="'.$id.'">'
            .'<w:name w:val="'.$name.'"/><w:basedOn w:val="Normal"/>'.$extra.'<w:qFormat/>'
            .($paragraph !== '' ? '<w:pPr>'.$paragraph.'</w:pPr>' : '').($run !== '' ? '<w:rPr>'.$run.'</w:rPr>' : '').'</w:style>';
        $next = '<w:next w:val="Normal"/>';
        $right = '<w:tabs><w:tab w:val="right" w:pos="'.$this->width.'"/></w:tabs><w:spacing w:after="0"/>';
        $grey = '<w:color w:val="5A5A5A"/>';

        return $this->xml('<w:styles '.self::NAMESPACES.'><w:docDefaults><w:rPrDefault><w:rPr>'
            .'<w:rFonts w:ascii="Calibri" w:hAnsi="Calibri" w:eastAsia="Calibri" w:cs="Calibri"/><w:sz w:val="21"/><w:szCs w:val="21"/><w:lang w:val="de-CH"/>'
            .'</w:rPr></w:rPrDefault><w:pPrDefault><w:pPr><w:spacing w:after="140" w:line="247" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults>'
            .'<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/><w:qFormat/></w:style>'
            .$style('Title', 'Title', '<w:keepNext/><w:spacing w:before="120" w:after="240"/><w:outlineLvl w:val="0"/>', '<w:b/><w:sz w:val="32"/><w:szCs w:val="32"/>', $next)
            .$style('Heading1', 'heading 1', '<w:keepNext/><w:spacing w:before="240" w:after="100"/><w:outlineLvl w:val="1"/>', '<w:b/><w:sz w:val="24"/><w:szCs w:val="24"/>', $next)
            .$style('ListBullet', 'List Bullet', '<w:numPr><w:numId w:val="1"/></w:numPr><w:spacing w:after="60"/>')
            .$style('Tabellentext', 'Tabellentext', '<w:spacing w:after="80"/>')
            .$style('Unterschrift', 'Unterschriftenzeile', '<w:pBdr><w:top w:val="single" w:sz="6" w:space="2" w:color="000000"/><w:between w:val="single" w:sz="6" w:space="2" w:color="000000"/></w:pBdr><w:spacing w:before="800" w:after="0"/><w:ind w:right="340"/>', '<w:sz w:val="17"/><w:szCs w:val="17"/>')
            .$style('Header', 'header', '<w:pBdr><w:bottom w:val="single" w:sz="4" w:space="6" w:color="B4B4B4"/></w:pBdr>'.$right, $grey)
            .$style('Absender', 'Absenderzeile', '<w:spacing w:before="40" w:after="0"/>', $grey.'<w:sz w:val="16"/><w:szCs w:val="16"/>')
            .$style('Footer', 'footer', $right, $grey.'<w:sz w:val="16"/><w:szCs w:val="16"/>')
            .'</w:styles>');
    }

    private function numbering(): string
    {
        return $this->xml('<w:numbering '.self::NAMESPACES.'><w:abstractNum w:abstractNumId="0"><w:multiLevelType w:val="singleLevel"/>'
            .'<w:lvl w:ilvl="0"><w:start w:val="1"/><w:numFmt w:val="bullet"/><w:pStyle w:val="ListBullet"/><w:lvlText w:val="•"/><w:lvlJc w:val="left"/>'
            .'<w:pPr><w:ind w:left="357" w:hanging="357"/></w:pPr></w:lvl></w:abstractNum>'
            .'<w:num w:numId="1"><w:abstractNumId w:val="0"/></w:num></w:numbering>');
    }

    private function contentTypes(): string
    {
        $word = 'application/vnd.openxmlformats-officedocument.wordprocessingml.';
        $parts = ['document' => 'document.main', 'styles' => 'styles', 'numbering' => 'numbering', 'header1' => 'header', 'footer1' => 'footer'];
        $overrides = implode('', array_map(fn (string $part, string $type): string => '<Override PartName="/word/'.$part.'.xml" ContentType="'.$word.$type.'+xml"/>', array_keys($parts), $parts));

        return $this->xml('<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
            .'<Default Extension="png" ContentType="image/png"/><Default Extension="jpeg" ContentType="image/jpeg"/>'
            .$overrides.'<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/></Types>');
    }

    /**
     * @param  array<string, array{0: string, 1: string}>  $office  Kurzname der Beziehung und Ziel
     * @param  array<string, array{0: string, 1: string}>  $other  ganze Art und Ziel
     */
    private function relations(array $office, array $other = []): string
    {
        $all = array_map(fn (array $relation): array => [self::RELATION.$relation[0], $relation[1]], $office) + $other;
        $xml = '';
        foreach ($all as $id => [$type, $target]) {
            $xml .= '<Relationship Id="'.$id.'" Type="'.$type.'" Target="'.$target.'"/>';
        }

        return $this->xml('<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$xml.'</Relationships>');
    }

    /**
     * Titel und Absender (Name der Schule), keine Namen von Personen.
     *
     * @param  Meta  $meta
     */
    private function properties(array $meta): string
    {
        return $this->xml('<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/">'
            .'<dc:title>'.$this->escape($meta['title']).'</dc:title><dc:creator>'.$this->escape($meta['sender']).'</dc:creator></cp:coreProperties>');
    }

    private function xml(string $root): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n".$root;
    }

    /** Als XML maskieren; in XML 1.0 nicht erlaubte Zeichen entfallen, sonst meldet Word eine beschädigte Datei. */
    private function escape(string $text): string
    {
        $text = (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', mb_scrub($text, 'UTF-8'));

        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
