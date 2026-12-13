<?php

namespace App\Support;

use DateTimeInterface;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use LogicException;

/**
 * ZIP-Archiv nur im Arbeitsspeicher (#259, Auflage 1008): Einträge ohne Kompression (Methode «stored»), kein ZIP64.
 * Braucht weder ext-zip noch eine temporäre Datei – ZipArchive schreibt nur in Dateien, entschlüsselte Kopien
 * lägen sonst kurz unverschlüsselt auf der Platte. PDF-Dateien sind ohnehin komprimiert; die Grösse begrenzt der
 * Aufrufer (unter 4 GB, höchstens 65 535 Einträge).
 */
final class MemoryZip
{
    private const MAX_BYTES = 0xFFFFFFFF;

    private const MAX_ENTRIES = 0xFFFF;

    /** Bit 11: Dateinamen in UTF-8 */
    private const FLAGS = 0x0800;

    private string $data = '';

    private string $directory = '';

    private int $count = 0;

    private bool $closed = false;

    /** @var array<string, true> */
    private array $names = [];

    private readonly int $dosTime;

    private readonly int $dosDate;

    public function __construct(?DateTimeInterface $time = null)
    {
        $t = Carbon::instance($time ?? now())->setTimezone('Europe/Zurich');
        $this->dosTime = ($t->hour << 11) | ($t->minute << 5) | intdiv($t->second, 2);
        $this->dosDate = ((max(1980, $t->year) - 1980) << 9) | ($t->month << 5) | $t->day;
    }

    /** Eintrag anhängen; Name mit «/» für Ordner, ohne führenden Schrägstrich und ohne «..». */
    public function add(string $name, string $bytes): void
    {
        $this->assertOpen();
        if ($name === '' || str_starts_with($name, '/') || str_contains($name, '\\') || in_array('..', explode('/', $name), true)) {
            throw new InvalidArgumentException('Ungültiger Name im ZIP.');
        }
        if (isset($this->names[$name])) {
            throw new InvalidArgumentException('Name im ZIP doppelt.');
        }
        $offset = strlen($this->data);
        $size = strlen($bytes);
        if ($this->count >= self::MAX_ENTRIES || $offset + $size + strlen($this->directory) > self::MAX_BYTES - 0xFFFF) {
            throw new InvalidArgumentException('ZIP zu gross.');
        }
        $crc = crc32($bytes);

        $this->data .= pack('VvvvvvVVVvv', 0x04034B50, 20, self::FLAGS, 0, $this->dosTime, $this->dosDate, $crc, $size, $size, strlen($name), 0)
            .$name;
        $this->data .= $bytes; // einzeln anhängen: keine Zwischenkopie aus Kopf und Inhalt
        $this->directory .= pack('VvvvvvvVVVvvvvvVV', 0x02014B50, 20, 20, self::FLAGS, 0, $this->dosTime, $this->dosDate, $crc, $size, $size,
            strlen($name), 0, 0, 0, 0, 0, $offset).$name;
        $this->names[$name] = true;
        $this->count++;
    }

    public function count(): int
    {
        return $this->count;
    }

    /**
     * Fertiges Archiv als Zeichenkette, nur einmal abrufbar: Inhaltsverzeichnis und Abschluss werden an die Daten
     * angehängt und die Daten übergeben, ohne zweite Vollkopie im Speicher (bei 50 MB Kopien zählt jede Kopie).
     * Danach ist das Objekt leer und nimmt nichts mehr an.
     */
    public function bytes(): string
    {
        $this->assertOpen();
        $this->closed = true;
        $size = strlen($this->directory);
        $offset = strlen($this->data);
        $this->data .= $this->directory;
        $this->directory = '';
        $this->data .= pack('VvvvvVVv', 0x06054B50, 0, 0, $this->count, $this->count, $size, $offset, 0);
        $bytes = $this->data;
        $this->data = '';
        $this->names = [];

        return $bytes;
    }

    private function assertOpen(): void
    {
        if ($this->closed) {
            throw new LogicException('ZIP ist bereits abgeschlossen.');
        }
    }
}
