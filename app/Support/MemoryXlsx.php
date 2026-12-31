<?php

namespace App\Support;

use DateTimeImmutable;

/**
 * Excel-Datei mit einem Blatt, nur im Arbeitsspeicher (#1029, Auflage 2638): OpenSpout schreibt Zwischendateien auf die Platte. Text
 * steht immer als Text in der Zelle, nie als Formel. Kopfzeile fett, fixiert und mit Filter; Metadaten ohne Person.
 */
final class MemoryXlsx
{
    private const HEAD = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';

    private const MAIN = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"';

    private const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const TYPE = 'application/vnd.openxmlformats-officedocument.spreadsheetml.';

    public const MIME = self::TYPE.'sheet';

    /**
     * @param  list<array{label: string, type: string}>  $columns  Typ «date»: ISO-Datum als Datum, «number»: Zahl, sonst Text
     * @param  list<list<string|int|null>>  $rows
     */
    public static function bytes(string $sheet, array $columns, array $rows): string
    {
        $zip = new MemoryZip;
        $zip->add('[Content_Types].xml', self::HEAD.'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="'.self::TYPE.'sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="'.self::TYPE.'worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="'.self::TYPE.'styles+xml"/></Types>');
        $zip->add('_rels/.rels', self::relations(['officeDocument' => 'xl/workbook.xml']));
        $zip->add('xl/workbook.xml', self::HEAD.'<workbook '.self::MAIN.' xmlns:r="'.self::REL.'"><sheets><sheet name="'.self::escape($sheet).'" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->add('xl/_rels/workbook.xml.rels', self::relations(['worksheet' => 'worksheets/sheet1.xml', 'styles' => 'styles.xml']));
        // 0 = Text, 1 = Kopfzeile, 2 = Datum
        $zip->add('xl/styles.xml', self::HEAD.'<styleSheet '.self::MAIN.'><numFmts count="1"><numFmt numFmtId="164" formatCode="dd\.mm\.yyyy"/></numFmts>'
            .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            .'<borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs>'
            .'<cellXfs count="3"><xf/><xf fontId="1" applyFont="1"/><xf numFmtId="164" applyNumberFormat="1"/></cellXfs></styleSheet>');
        $zip->add('xl/worksheets/sheet1.xml', self::sheet($columns, $rows));

        return $zip->bytes();
    }

    /**
     * @param  list<array{label: string, type: string}>  $columns
     * @param  list<list<string|int|null>>  $rows
     */
    private static function sheet(array $columns, array $rows): string
    {
        $widths = $cells = '';
        foreach ($columns as $i => $column) {
            $longest = max(array_map(mb_strlen(...), [$column['label'], ...array_map(fn (array $row): string => (string) ($row[$i] ?? ''), $rows)]));
            $widths .= '<col min="'.($i + 1).'" max="'.($i + 1).'" width="'.min(50, $longest + 3).'" customWidth="1"/>';
            $cells .= self::text(self::name($i).'1', $column['label'], 1);
        }
        $data = '<row r="1">'.$cells.'</row>';
        foreach ($rows as $n => $row) {
            $cells = '';
            foreach ($columns as $i => $column) {
                $cells .= self::cell(self::name($i).($n + 2), $row[$i] ?? null, $column['type']);
            }
            $data .= '<row r="'.($n + 2).'">'.$cells.'</row>';
        }

        return self::HEAD.'<worksheet '.self::MAIN.'><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            .'<cols>'.$widths.'</cols><sheetData>'.$data.'</sheetData><autoFilter ref="A1:'.self::name(count($columns) - 1).(count($rows) + 1).'"/></worksheet>';
    }

    private static function cell(string $ref, string|int|null $value, string $type): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        if ($type === 'date' && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string) $value, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) && (int) $m[1] >= 1901) {
            // Tage seit 30.12.1899
            return '<c r="'.$ref.'" s="2"><v>'.(int) (new DateTimeImmutable('1899-12-30 UTC'))->diff(new DateTimeImmutable($value.' UTC'))->days.'</v></c>';
        }

        return $type === 'number' && is_int($value) ? '<c r="'.$ref.'"><v>'.$value.'</v></c>' : self::text($ref, (string) $value, 0);
    }

    private static function text(string $ref, string $value, int $style): string
    {
        return '<c r="'.$ref.'" s="'.$style.'" t="inlineStr"><is><t xml:space="preserve">'.self::escape($value).'</t></is></c>';
    }

    /** Steuerzeichen sind in XML nicht erlaubt; Zellen fassen höchstens 32 767 Zeichen. */
    private static function escape(string $value): string
    {
        return htmlspecialchars(mb_substr((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value), 0, 32000), ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** 0 → A, 26 → AA */
    private static function name(int $index): string
    {
        return ($index >= 26 ? self::name(intdiv($index, 26) - 1) : '').chr(65 + $index % 26);
    }

    /** @param  array<string, string>  $targets  Art → Datei */
    private static function relations(array $targets): string
    {
        $xml = '';
        $n = 0;
        foreach ($targets as $type => $target) {
            $xml .= '<Relationship Id="rId'.(++$n).'" Type="'.self::REL.'/'.$type.'" Target="'.$target.'"/>';
        }

        return self::HEAD.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$xml.'</Relationships>';
    }
}
