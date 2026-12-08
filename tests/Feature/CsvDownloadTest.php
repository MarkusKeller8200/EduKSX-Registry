<?php

namespace Tests\Feature;

use App\Support\CsvDownload;
use Tests\TestCase;

/**
 * CSV-Download (#116, Auflage 275): BOM, «;», Schutz vor Formeln, eine Zeile je Datensatz, Kopfzeilen. Liegt unter
 * tests/Feature, weil phpunit.xml nur diese Testsammlung kennt.
 */
final class CsvDownloadTest extends TestCase
{
    public function test_formel_praefixe_und_zeilenumbrueche(): void
    {
        foreach (['=SUMME(A1)', '+41', '-2', '@cmd', "\tTab", ' =1+1', '  @cmd', "\n=1+1", "\r\n-2", " \t=1"] as $value) {
            $this->assertStringStartsWith("'", CsvDownload::cell($value), $value);
        }
        // zuerst Zeilenumbrüche ersetzen, dann prüfen: Formel nach Umbruch bzw. Leerzeichen wird entschärft
        $this->assertSame("' =1+1", CsvDownload::cell("\n=1+1"));
        $this->assertSame("'   @SUMME(1)", CsvDownload::cell(" \r\n @SUMME(1)"));
        $this->assertSame(' CR', CsvDownload::cell("\rCR"));
        $this->assertSame('Anna-Lena', CsvDownload::cell('Anna-Lena'));
        $this->assertSame("'=1+1", CsvDownload::cell('=1+1'));
        $this->assertSame('Zeile 1 Zeile 2 Zeile 3', CsvDownload::cell("Zeile 1\r\nZeile 2\nZeile 3"));
        $this->assertSame('Bärtschi', CsvDownload::cell('Bärtschi'));
        $this->assertSame('2015-03-12', CsvDownload::cell('2015-03-12'));
        $this->assertSame('', CsvDownload::cell(null));
        $this->assertSame('650', CsvDownload::cell(650));
    }

    public function test_datei_mit_bom_semikolon_und_kopfzeilen(): void
    {
        $response = CsvDownload::stream('test.csv', [['A', 'B'], ['x;y', '=HYPERLINK("http://boese.example")'], ["eins\nzwei", '']]);
        ob_start();
        $response->sendContent();
        $content = (string) ob_get_clean();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $lines = explode("\n", rtrim(substr($content, 3), "\n"));
        $this->assertSame(['A;B', '"x;y";"\'=HYPERLINK(""http://boese.example"")"', '"eins zwei";'], $lines);
        $this->assertSame('text/csv; charset=UTF-8', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('attachment; filename=test.csv', (string) $response->headers->get('Content-Disposition'));
    }
}
