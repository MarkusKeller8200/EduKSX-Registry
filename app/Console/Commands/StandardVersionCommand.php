<?php

namespace App\Console\Commands;

use App\Standards\StandardVersion;
use Illuminate\Console\Command;

/** Nach einer Änderung am Standard die Fassung erhöhen (#969); der Test `StandardPackageTest` verlangt es. */
final class StandardVersionCommand extends Command
{
    protected $signature = 'registry:standard-fassung';

    protected $description = 'Fassung des mitgelieferten Standards erhöhen, wenn er sich geändert hat (Entwicklung)';

    public function handle(): int
    {
        $sha256 = StandardVersion::computed();
        if (hash_equals(StandardVersion::checksum(), $sha256)) {
            $this->info('Standard unverändert: '.StandardVersion::label(StandardVersion::current()).'.');

            return self::SUCCESS;
        }
        $version = StandardVersion::next();
        file_put_contents(StandardVersion::file(), json_encode(['version' => $version, 'sha256' => $sha256], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT)."\n");
        $this->info('Neue Fassung: '.StandardVersion::label($version).'.');

        return self::SUCCESS;
    }
}
