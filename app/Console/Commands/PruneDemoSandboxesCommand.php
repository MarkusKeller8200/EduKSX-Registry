<?php

namespace App\Console\Commands;

use App\Demo\DemoBusyException;
use App\Demo\DemoMode;
use App\Demo\DemoSandbox;
use App\Support\Quantity;
use Illuminate\Console\Command;

/**
 * Spielwiesen ohne Nutzung löschen (#240, Auflage 826): Spielwiese und Postfach eines Besuchs, der seit
 * `registry.demo.idle_hours` Stunden (Vorgabe 4) nichts mehr geöffnet hat. Stündlich über den Zeitplan, nur auf der
 * Demo-Instanz.
 */
class PruneDemoSandboxesCommand extends Command
{
    protected $signature = 'registry:demo-spielwiesen-aufraeumen';

    protected $description = 'Spielwiesen der Demo nach Inaktivität löschen (nur Demo-Modus)';

    public function handle(): int
    {
        if (! DemoMode::enabled()) {
            $this->error('Nur auf der Demo-Instanz (REGISTRY_DEMO=true, Umgebung demo, Demo-Host).');

            return self::FAILURE;
        }
        try {
            $deleted = DemoSandbox::pruneInactive((int) config('registry.demo.idle_hours', 4));
        } catch (DemoBusyException) {
            $this->warn('Sperre der Demo belegt; nächste Stunde erneut.');

            return self::SUCCESS;
        }
        $this->info(Quantity::of($deleted, 'Spielwiese', 'Spielwiesen').' gelöscht.');

        return self::SUCCESS;
    }
}
