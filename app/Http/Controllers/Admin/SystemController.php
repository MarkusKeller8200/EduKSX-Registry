<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Retention\RetentionDates;
use App\Retention\RetentionPreview;
use App\Retention\RetentionRunner;
use App\Support\Organization;
use Carbon\CarbonImmutable;
use EduKSX\Core\Module;
use EduKSX\Core\Platform\Health;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Administration › Einstellungen › System (#63, KONZEPT-ADMIN AD11, AD13, Auflagen 89, 90): Zustand, Warteschlange,
 * Sicherungen. Das Mail-Protokoll steht seit #315 unter Mail - Kommunikation. Lesen mit `system.read`, Bedienen (fehlgeschlagene Aufträge erneut versuchen) mit
 * `system.write`.
 *
 * - Sicherungen nur als Liste (Datum, Grösse, Status): kein Download, kein Wiederherstellen (AD13, Auflage 90). Die
 *   Sicherung selbst macht der Betrieb; die Registry liest nur die Dateiliste aus REGISTRY_BACKUP_PATH.
 * - Fehlgeschlagene Aufträge nur als Anzahl, nie Payload oder Fehlermeldung (können IDs und Stacktraces enthalten).
 * - Löschfristen – Vorschau (#258): je Einschulung und Kategorie nur Zahlen (fällig, bald fällig, zurückgestellt), wie
 *   `registry:loeschfristen --vorschau`; nie Namen oder Kinder-IDs (Auflage 900), nichts wird gelöscht oder protokolliert; Rekurszahlen nur mit
 *   placement_decisions.read_sensitive (Auflage 921).
 */
class SystemController extends Controller
{
    public function show(RetentionRunner $runner): Response
    {
        $report = Health::report();
        $checks = [];
        foreach ($report['checks'] as $name => $check) {
            $checks[] = ['name' => (string) $name, 'status' => (string) ($check['status'] ?? 'fail')];
        }

        return Inertia::render('admin/einstellungen/system', [
            'health' => ['status' => $report['status'], 'version' => Module::version(), 'checks' => $checks],
            'queue' => [
                'connection' => (string) config('queue.default'),
                'pending' => config('queue.default') === 'database' ? $this->count((string) config('queue.connections.database.table', 'jobs')) : null,
                'failed' => $this->count((string) config('queue.failed.table', 'failed_jobs')),
            ],
            'backups' => $this->backups(),
            // erst nach dem Laden der Seite berechnet (zählt alle Einschulungen zweimal)
            'retention' => Inertia::defer(fn (): array => RetentionPreview::build($runner, CarbonImmutable::now(RetentionDates::TIMEZONE), withAppeal: Gate::allows('placement_decisions.read_sensitive')), 'retention', rescue: true),
            'canWrite' => Gate::allows('system.write'),
        ]);
    }

    /** Fehlgeschlagene Aufträge erneut in die Warteschlange stellen (system.write). */
    public function retryFailedJobs(): RedirectResponse
    {
        $count = $this->count((string) config('queue.failed.table', 'failed_jobs'));
        if ($count === 0) {
            return redirect()->route('admin.system')->with('status', 'Keine fehlgeschlagenen Aufträge.');
        }
        Artisan::call('queue:retry', ['id' => ['all']]);
        SecurityLog::record('system.failed_jobs_retried', Organization::id(), ['count' => $count]);

        return redirect()->route('admin.system')->with('status', "{$count} Aufträge erneut in die Warteschlange gestellt.");
    }

    private function count(string $table): ?int
    {
        try {
            return DB::table($table)->count();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Dateien der Sicherungsablage, neueste zuerst (höchstens 30). Status «leer», wenn die Datei 0 Byte hat.
     *
     * @return array{configured: bool, readable: bool, items: list<array{date: string, size: int, status: string}>}
     */
    private function backups(): array
    {
        $path = (string) config('registry.backups.path', '');
        if ($path === '') {
            return ['configured' => false, 'readable' => false, 'items' => []];
        }
        if (! is_dir($path) || ! is_readable($path)) {
            return ['configured' => true, 'readable' => false, 'items' => []];
        }

        $items = [];
        foreach (scandir($path) ?: [] as $name) {
            $file = $path.DIRECTORY_SEPARATOR.$name;
            if ($name[0] === '.' || ! is_file($file)) {
                continue;
            }
            $size = (int) filesize($file);
            $items[] = ['time' => (int) filemtime($file), 'size' => $size];
        }
        usort($items, fn (array $a, array $b): int => $b['time'] <=> $a['time']);
        $items = array_map(fn (array $item): array => [
            'date' => Carbon::createFromTimestamp($item['time'])->toIso8601String(),
            'size' => $item['size'],
            'status' => $item['size'] > 0 ? 'vorhanden' : 'leer',
        ], array_slice($items, 0, 30));

        // Dateinamen werden nicht ausgeliefert (können Hostnamen oder Pfade enthalten)
        return ['configured' => true, 'readable' => true, 'items' => $items];
    }
}
