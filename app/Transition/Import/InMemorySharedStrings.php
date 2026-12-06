<?php

namespace App\Transition\Import;

use OpenSpout\Reader\Exception\SharedStringNotFoundException;
use OpenSpout\Reader\XLSX\Manager\SharedStringsCaching\CachingStrategyFactoryInterface;
use OpenSpout\Reader\XLSX\Manager\SharedStringsCaching\CachingStrategyInterface;

/**
 * Geteilte Texte einer Excel-Datei immer im Speicher halten: openspout würde sie bei grossen Dateien sonst in
 * Zwischendateien im Temp-Ordner schreiben, und dort lägen Namen im Klartext (Datenschutz-Auflage 22). Damit der
 * Speicher nicht überläuft, bricht das Lesen ab einer festen Menge Text mit einer Meldung ab (Auflage 134).
 */
final class InMemorySharedStrings implements CachingStrategyFactoryInterface, CachingStrategyInterface
{
    /** @var array<int, string> */
    private array $strings = [];

    private int $bytes = 0;

    private bool $closed = false;

    public function __construct(private readonly int $maxBytes = 8 * 1024 * 1024) {}

    public function createBestCachingStrategy(?int $sharedStringsUniqueCount, string $tempFolder): CachingStrategyInterface
    {
        $this->clearCache();

        return $this;
    }

    public function addStringForIndex(string $sharedString, int $sharedStringIndex): void
    {
        if ($this->closed) {
            return;
        }
        $this->bytes += strlen($sharedString) + 64;
        if ($this->bytes > $this->maxBytes) {
            $this->clearCache();

            throw new ImportFileException(XlsxReader::TOO_LARGE);
        }
        $this->strings[$sharedStringIndex] = $sharedString;
    }

    public function closeCache(): void
    {
        $this->closed = true;
    }

    public function getStringAtIndex(int $sharedStringIndex): string
    {
        return $this->strings[$sharedStringIndex]
            ?? throw new SharedStringNotFoundException('Shared string not found.');
    }

    public function clearCache(): void
    {
        $this->strings = [];
        $this->bytes = 0;
        $this->closed = false;
    }
}
