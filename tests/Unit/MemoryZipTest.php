<?php

namespace Tests\Unit;

use App\Support\MemoryZip;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use ZipArchive;

/**
 * ZIP im Arbeitsspeicher für die Auskunft mit Kopien (#259, Auflage 1008). Nur erfundene Inhalte.
 */
final class MemoryZipTest extends TestCase
{
    public function test_eintraege_lassen_sich_ohne_ext_zip_lesen(): void
    {
        $zip = new MemoryZip;
        $zip->add('auskunft.json', '{"erfunden":true}');
        $zip->add('Kopien/scan-formular-2026-11-03.pdf', "%PDF-1.4\nERFUNDEN\n");
        $zip->add('Kopien/leer.pdf', '');
        $this->assertSame(3, $zip->count());
        $this->assertSame([
            'auskunft.json' => '{"erfunden":true}',
            'Kopien/scan-formular-2026-11-03.pdf' => "%PDF-1.4\nERFUNDEN\n",
            'Kopien/leer.pdf' => '',
        ], self::unzip($zip->bytes()));
    }

    public function test_leeres_archiv_und_ungueltige_namen(): void
    {
        $this->assertSame([], self::unzip((new MemoryZip)->bytes()));
        foreach (['', '/abs.pdf', 'Kopien/../x.pdf', 'a\\b.pdf'] as $name) {
            try {
                (new MemoryZip)->add($name, 'x');
                $this->fail('Name angenommen: '.$name);
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        $zip = new MemoryZip;
        $zip->add('a.pdf', 'x');
        $this->expectException(InvalidArgumentException::class);
        $zip->add('a.pdf', 'y');
    }

    public function test_archiv_ist_nur_einmal_abrufbar(): void
    {
        $zip = new MemoryZip;
        $zip->add('a.pdf', 'ERFUNDEN');
        $this->assertSame(['a.pdf' => 'ERFUNDEN'], self::unzip($zip->bytes()));
        foreach ([fn () => $zip->bytes(), fn () => $zip->add('b.pdf', 'x')] as $call) {
            try {
                $call();
                $this->fail('Abgeschlossenes ZIP nimmt noch etwas an.');
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /** Gegenprobe mit ZipArchive (ext-zip: im Image und in der CI vorhanden, lokal ohne ext-zip übersprungen). */
    #[RequiresPhpExtension('zip')]
    public function test_zip_archive_liest_das_archiv(): void
    {
        $zip = new MemoryZip;
        $zip->add('auskunft-kind.pdf', "%PDF-1.4\nERFUNDENE-AUSKUNFT\n");
        $zip->add('Kopien/signiert-formular-2026-11-05.pdf', str_repeat('ERFUNDEN ', 1000));
        $path = (string) tempnam(sys_get_temp_dir(), 'zip-test');
        try {
            file_put_contents($path, $zip->bytes());
            $archive = new ZipArchive;
            $this->assertTrue($archive->open($path, ZipArchive::RDONLY | ZipArchive::CHECKCONS));
            $this->assertSame(2, $archive->numFiles);
            $this->assertSame("%PDF-1.4\nERFUNDENE-AUSKUNFT\n", $archive->getFromName('auskunft-kind.pdf'));
            $this->assertSame(str_repeat('ERFUNDEN ', 1000), $archive->getFromName('Kopien/signiert-formular-2026-11-05.pdf'));
            $archive->close();
        } finally {
            @unlink($path);
        }
    }

    /**
     * Einträge eines ZIP mit Methode «stored» lesen (Prüfung der CRC und des Inhaltsverzeichnisses), ohne ext-zip.
     *
     * @return array<string, string>
     */
    public static function unzip(string $bytes): array
    {
        $end = strrpos($bytes, pack('V', 0x06054B50));
        self::assertNotFalse($end, 'Ende des Inhaltsverzeichnisses fehlt');
        /** @var array{entries: int, size: int, offset: int} $eocd */
        $eocd = unpack('Vsig/vdisk/vcdisk/vdiskentries/ventries/Vsize/Voffset', $bytes, $end);
        $files = [];
        $pos = $eocd['offset'];
        for ($i = 0; $i < $eocd['entries']; $i++) {
            /** @var array<string, int> $cd */
            $cd = unpack('Vsig/vmade/vneed/vflags/vmethod/vtime/vdate/Vcrc/Vcsize/Vusize/vnamelen/vextralen/vcommentlen/vdisk/vint/Vext/Voffset', $bytes, $pos);
            self::assertSame(0x02014B50, $cd['sig']);
            self::assertSame(0, $cd['method']);
            $name = substr($bytes, $pos + 46, $cd['namelen']);
            /** @var array<string, int> $local */
            $local = unpack('Vsig/vneed/vflags/vmethod/vtime/vdate/Vcrc/Vcsize/Vusize/vnamelen/vextralen', $bytes, $cd['offset']);
            self::assertSame(0x04034B50, $local['sig']);
            $data = substr($bytes, $cd['offset'] + 30 + $local['namelen'] + $local['extralen'], $cd['csize']);
            self::assertSame($cd['crc'], crc32($data) & 0xFFFFFFFF);
            $files[$name] = $data;
            $pos += 46 + $cd['namelen'] + $cd['extralen'] + $cd['commentlen'];
        }
        self::assertSame($eocd['offset'] + $eocd['size'], $end);

        return $files;
    }
}
