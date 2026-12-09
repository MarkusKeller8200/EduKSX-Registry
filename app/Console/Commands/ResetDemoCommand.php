<?php

namespace App\Console\Commands;

use App\Demo\DemoMailbox;
use App\Demo\DemoMode;
use App\Models\SendingMunicipality;
use App\Testing\TestMode;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;

/**
 * Demo zurücksetzen (#162, Entscheid 3): Datenbank neu aufbauen, Demo-Postfach und Cache leeren, Datenbank als
 * Testinstanz markieren, erfundene Primarschulgemeinden und Testpersonen anlegen. Nur auf der Demo-Instanz
 * (DemoMode::enabled); läuft jede Nacht über den Zeitplan. Danach sind alle Demo-Sitzungen beendet.
 */
class ResetDemoCommand extends Command
{
    /** Erfundene Primarschulgemeinden der Demo (passend zu den Beispieldateien): Name → Reihenfolge. */
    public const MUNICIPALITIES = [
        'Primarschule Ahorn' => 10,
        'Primarschule Linde' => 20,
    ];

    protected $signature = 'registry:demo-zuruecksetzen {--force : Ohne Rückfrage}';

    protected $description = 'Demo-Instanz auf den Ausgangsstand setzen (nur Demo-Modus): alle Eingaben und Mails löschen';

    public function handle(): int
    {
        if (! DemoMode::enabled()) {
            $this->error('Nur auf der Demo-Instanz (REGISTRY_DEMO=true, Umgebung demo, Demo-Host).');

            return self::FAILURE;
        }
        if (! $this->option('force') && ! $this->confirm('Alle Daten der Demo löschen und neu anlegen?')) {
            $this->warn('Abgebrochen.');

            return self::FAILURE;
        }

        if (Artisan::call('migrate:fresh', ['--force' => true]) !== self::SUCCESS) {
            $this->error('Neuaufbau der Datenbank fehlgeschlagen; Demo nicht zurückgesetzt.');

            return self::FAILURE;
        }
        DemoMailbox::clear();
        // Sitzungen als Dateien (falls SESSION_DRIVER=file) mit löschen; in der Datenbank leert sie migrate:fresh (Auflage 454)
        if (config('session.driver') === 'file') {
            File::cleanDirectory((string) config('session.files'));
        }
        Cache::flush();
        TestMode::markInstance(true, true);
        foreach (self::MUNICIPALITIES as $name => $order) {
            SendingMunicipality::query()->firstOrNew(['name' => $name])->forceFill(['sort_order' => $order])->save();
        }
        TestMode::personas();

        $this->info('Demo zurückgesetzt.');

        return self::SUCCESS;
    }
}
