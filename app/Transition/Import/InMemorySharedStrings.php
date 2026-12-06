<?php

namespace App\Transition\Import;

use OpenSpout\Reader\XLSX\Manager\SharedStringsCaching\CachingStrategyFactoryInterface;
use OpenSpout\Reader\XLSX\Manager\SharedStringsCaching\CachingStrategyInterface;
use OpenSpout\Reader\XLSX\Manager\SharedStringsCaching\InMemoryStrategy;

/**
 * Geteilte Texte einer Excel-Datei immer im Speicher halten: openspout würde sie bei grossen Dateien sonst in
 * Zwischendateien im Temp-Ordner schreiben, und dort lägen Namen im Klartext (Datenschutz-Auflage 22). Die Grösse ist
 * durch die Upload-Grenze und die Prüfung in {@see XlsxReader} begrenzt.
 */
final class InMemorySharedStrings implements CachingStrategyFactoryInterface
{
    public function createBestCachingStrategy(?int $sharedStringsUniqueCount, string $tempFolder): CachingStrategyInterface
    {
        return new InMemoryStrategy;
    }
}
