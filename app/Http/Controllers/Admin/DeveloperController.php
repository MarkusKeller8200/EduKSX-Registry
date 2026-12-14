<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Testing\TestMode;
use EduKSX\Core\Module;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Administration › Einstellungen › Entwickler (#63, KONZEPT-ADMIN AD12, Auflage 89): technische Angaben ohne
 * Rohprotokolle, ohne Hostnamen, Zugangsdaten oder Pfade (Hostnamen und Pfade nur auf «Umgebungsvariablen», #311). Recht `developer.read` (Rolle admin, Entscheid
 * 2026-12-07); in Produktion für alle gesperrt (Gate::before in AppServiceProvider).
 */
class DeveloperController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('admin/einstellungen/entwickler', [
            'runtime' => [
                ['label' => 'Modul', 'value' => Module::key().' '.Module::version()],
                ['label' => 'Umgebung', 'value' => (string) app()->environment()],
                ['label' => 'PHP', 'value' => PHP_VERSION],
                ['label' => 'Laravel', 'value' => Application::VERSION],
                ['label' => 'Debug-Modus', 'value' => config('app.debug') ? 'an' : 'aus'],
                ['label' => 'Zeitzone', 'value' => (string) config('app.timezone')],
            ],
            'drivers' => [
                ['label' => 'Datenbank', 'value' => (string) DB::connection()->getDriverName()],
                ['label' => 'Warteschlange', 'value' => (string) config('queue.default')],
                ['label' => 'Cache', 'value' => (string) config('cache.default')],
                ['label' => 'Sitzung', 'value' => (string) config('session.driver')],
                ['label' => 'Mail', 'value' => (string) config('mail.default')],
                ['label' => 'Unterschrift', 'value' => (string) config('registry.signature.driver')],
                ['label' => 'Escola', 'value' => (string) config('registry.escola.driver')],
            ],
            'features' => [
                ['label' => 'Lokale Anmeldung', 'value' => config('eduksx.auth.local') ? 'an' : 'aus'],
                ['label' => 'Testmodus', 'value' => TestMode::configured() ? 'an' : 'aus'],
                ['label' => 'Glossar-Einbindung', 'value' => config('registry.glossary.enabled') ? 'an' : 'aus'],
            ],
            'migrations' => $this->migrations(),
        ]);
    }

    /** @return array{ran: int|null, pending: int|null} */
    private function migrations(): array
    {
        try {
            $files = collect(File::files(database_path('migrations')))
                ->map(fn ($file): string => $file->getFilenameWithoutExtension())
                ->all();
            $ran = DB::table('migrations')->pluck('migration')->all();

            return ['ran' => count($ran), 'pending' => count(array_diff($files, $ran))];
        } catch (Throwable) {
            return ['ran' => null, 'pending' => null];
        }
    }
}
