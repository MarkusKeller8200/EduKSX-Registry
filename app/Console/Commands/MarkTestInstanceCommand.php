<?php

namespace App\Console\Commands;

use App\Testing\TestMode;
use Illuminate\Console\Command;

/**
 * Datenbank als «Testinstanz» markieren (KONZEPT-ADMIN AD23, Datenschutz-Auflage 116): Erst mit dieser Markierung läuft
 * der Testmodus. Markieren geht nur auf dem dev-System mit REGISTRY_TEST_MODE=true (Umgebung und Host, Auflage 115);
 * eine Datenbank aus Produktion trägt die Markierung deshalb nie. Mit --entfernen wird die Markierung gelöscht.
 * Mit Rückfrage «nur erfundene Daten» (ohne Rückfrage nur mit --force). Nur über die Konsole, nie über die Oberfläche.
 */
class MarkTestInstanceCommand extends Command
{
    protected $signature = 'registry:testinstanz {--entfernen : Markierung «Testinstanz» entfernen} {--force : Ohne Rückfrage markieren}';

    protected $description = 'Datenbank als Testinstanz markieren (Voraussetzung für den Testmodus, nur dev)';

    public function handle(): int
    {
        if ($this->option('entfernen')) {
            TestMode::markInstance(false);
            $this->info('Markierung «Testinstanz» entfernt. Der Testmodus ist aus.');

            return self::SUCCESS;
        }

        if (! TestMode::configured()) {
            $this->error('Nur auf dem dev-System mit REGISTRY_TEST_MODE=true (Umgebung local, staging oder testing und dev-Host).');

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm('Diese Datenbank enthält nur erfundene Daten und keine Daten aus Produktion?')) {
            $this->warn('Abgebrochen, nichts markiert.');

            return self::FAILURE;
        }

        TestMode::markInstance(true, (bool) $this->option('force'));
        $this->info('Datenbank als Testinstanz markiert. Der Testmodus ist eingeschaltet.');

        return self::SUCCESS;
    }
}
