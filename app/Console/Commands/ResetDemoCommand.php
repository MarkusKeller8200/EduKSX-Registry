<?php

namespace App\Console\Commands;

use App\Demo\DemoData;
use App\Demo\DemoMode;
use App\Demo\DemoSandbox;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;

/**
 * Demo zurücksetzen (#162, #240, Auflage 826): alle Spielwiesen und ihre Postfächer löschen, Datei-Sitzungen und Cache
 * leeren und die Vorlage mit neuen Zufallsdaten (DemoData) aufbauen. Nur auf der Demo-Instanz (DemoMode::enabled);
 * läuft jede Nacht um 00:00 Europe/Zurich über den Zeitplan und bei jedem Start über das Startskript
 * (`--nur-wenn-fehlt`, prüft die konfigurierte Ablage REGISTRY_DEMO_STORAGE): dort nur, wenn die Vorlage fehlt oder nach
 * einem Update nicht mehr zum Datenbankstand passt. Danach sind alle Besuche beendet.
 *
 * Ablauf ohne Lücke (DemoSandbox::reset): neue Vorlage zuerst unter einem Zwischennamen bauen, dann unter der
 * exklusiven Sperre löschen und die Vorlage atomar ersetzen; solange antwortet der Einstieg «Demo wird vorbereitet».
 */
class ResetDemoCommand extends Command
{
    protected $signature = 'registry:demo-zuruecksetzen
        {--force : Ohne Rückfrage}
        {--seed= : Fester Startwert der Zufallsdaten (gleicher Bestand bei gleichem Wert)}
        {--kinder= : Zahl der Kinder (Vorgabe '.DemoData::DEFAULT_CHILDREN.')}
        {--nur-wenn-fehlt : Nur, wenn die Vorlage fehlt oder nicht zum Datenbankstand passt (Start)}';

    protected $description = 'Demo-Instanz auf den Ausgangsstand setzen (nur Demo-Modus): alle Spielwiesen löschen, Vorlage neu erzeugen';

    public function handle(): int
    {
        if (! DemoMode::enabled()) {
            $this->error('Nur auf der Demo-Instanz (REGISTRY_DEMO=true, Umgebung demo, Demo-Host).');

            return self::FAILURE;
        }
        if ($this->option('nur-wenn-fehlt') && DemoSandbox::templateCurrent()) {
            $this->info('Vorlage der Demo vorhanden und aktuell; nichts zu tun.');

            return self::SUCCESS;
        }
        if (! $this->option('force') && ! $this->confirm('Alle Spielwiesen der Demo löschen und die Vorlage neu erzeugen?')) {
            $this->warn('Abgebrochen.');

            return self::FAILURE;
        }

        $seed = $this->option('seed');
        $children = $this->option('kinder');
        try {
            DemoSandbox::reset(
                function (): void {
                    // Sitzungen als Dateien mit löschen (Spielwiese steht nur in der Sitzung)
                    if (config('session.driver') === 'file' && is_dir((string) config('session.files'))) {
                        File::cleanDirectory((string) config('session.files'));
                    }
                    Cache::flush();
                },
                is_numeric($seed) ? (int) $seed : null,
                is_numeric($children) ? (int) $children : DemoData::DEFAULT_CHILDREN,
            );
        } catch (\Throwable $e) {
            report($e);
            $this->error('Demo nicht vollständig zurückgesetzt: '.$e::class);

            return self::FAILURE;
        }

        $this->info('Demo zurückgesetzt: Spielwiesen gelöscht, Vorlage mit neuen Zufallsdaten erzeugt.');

        return self::SUCCESS;
    }
}
