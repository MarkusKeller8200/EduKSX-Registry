<?php

namespace App\Http\Controllers\Admin;

use App\Access\AccountRights;
use App\Access\Ident\IdentStatus;
use App\Access\RoleModel;
use App\Http\Controllers\Controller;
use App\Retention\RetentionDates;
use App\Retention\RetentionPreview;
use App\Retention\RetentionRunner;
use App\Support\Organization;
use Carbon\CarbonImmutable;
use EduKSX\Core\Backup\BackupEntry;
use EduKSX\Core\Backup\BackupFeatures;
use EduKSX\Core\Backup\BackupStore;
use EduKSX\Core\Module;
use EduKSX\Core\Platform\Health;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Administration › Einstellungen › System (#63, KONZEPT-ADMIN AD11, AD13, Auflagen 89, 90): Zustand, Warteschlange,
 * Sicherungen. Das Mail-Protokoll steht seit #315 unter Mail - Kommunikation. Lesen mit `system.read`, Bedienen (fehlgeschlagene Aufträge erneut versuchen) mit
 * `system.write`.
 *
 * - Sicherungen nur als Liste (Datum, Grösse, Status): kein Download, kein Wiederherstellen (AD13, Auflage 90). Die
 *   Sicherung selbst macht der Betrieb; die Liste kommt seit #389 aus dem Baustein des Core (`BackupStore`), der den
 *   Ordner des Betriebs nur liest (`eduksx.backups.operation_path`, bisher REGISTRY_BACKUP_PATH).
 * - Fehlgeschlagene Aufträge nur als Anzahl, nie Payload oder Fehlermeldung (können IDs und Stacktraces enthalten).
 * - Löschfristen – Vorschau (#258): je Einschulung und Kategorie nur Zahlen (fällig, bald fällig, zurückgestellt), wie
 *   `registry:loeschfristen --vorschau`; nie Namen oder Kinder-IDs (Auflage 900), nichts wird gelöscht oder protokolliert; Rekurszahlen nur mit
 *   placement_decisions.read_sensitive (Auflage 921).
 */
class SystemController extends Controller
{
    /** Zustände des Core ({@see BackupEntry}) in der Sprache der Oberfläche. */
    private const BACKUP_STATUS = [
        BackupEntry::PRESENT => 'vorhanden',
        BackupEntry::EMPTY => 'leer',
        BackupEntry::SENT => 'versandt',
        BackupEntry::DELETED => 'gelöscht',
    ];

    public function show(RetentionRunner $runner): Response
    {
        $report = Health::report();
        $checks = [];
        foreach ($report['checks'] as $name => $check) {
            $checks[] = ['name' => (string) $name, 'status' => (string) ($check['status'] ?? 'fail')];
        }

        // Kinder je Einschulung und Frist: nur mit Fachrecht (#322, Auflage 1330)
        $retentionVisible = AccountRights::granted(request()->user(), 'transition_rounds.read');

        return Inertia::render('admin/einstellungen/system', [
            'health' => ['status' => $report['status'], 'version' => Module::version(), 'checks' => $checks],
            'queue' => [
                'connection' => (string) config('queue.default'),
                'pending' => config('queue.default') === 'database' ? $this->count((string) config('queue.connections.database.table', 'jobs')) : null,
                'failed' => $this->count((string) config('queue.failed.table', 'failed_jobs')),
            ],
            'backups' => $this->backups(),
            'ident' => IdentStatus::checks(),
            'roleModel' => RoleModel::checks(),
            // erst nach dem Laden der Seite berechnet (zählt alle Einschulungen zweimal)
            ...($retentionVisible ? ['retention' => Inertia::defer(fn (): array => RetentionPreview::build($runner, CarbonImmutable::now(RetentionDates::TIMEZONE), withAppeal: AccountRights::granted(request()->user(), 'placement_decisions.read_sensitive')), 'retention', rescue: true)] : []),
            'retentionVisible' => $retentionVisible,
            'canWrite' => AccountRights::has(request()->user(), 'system.write'),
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
     * Liste der Sicherungen über den Baustein des Core (#389, KONZEPT-DATENSICHERUNG SI8), neueste zuerst (höchstens
     * `eduksx.backups.list_limit`). Nur Datum, Grösse und Status; nie Dateinamen, Pfade oder Kennungen (Auflagen 90,
     * 188). Ohne Ordner des Betriebs bzw. bei ausgeschalteter Liste: «nicht eingerichtet».
     *
     * @return array{configured: bool, readable: bool, items: list<array{date: string, size: int, status: string}>}
     */
    private function backups(): array
    {
        $directory = BackupStore::operationDirectory();
        if (! BackupFeatures::enabled(BackupFeatures::LIST) || $directory === null) {
            return ['configured' => false, 'readable' => false, 'items' => []];
        }
        if (! is_dir($directory) || ! is_readable($directory)) {
            return ['configured' => true, 'readable' => false, 'items' => []];
        }

        $entries = array_slice(BackupStore::entries(), 0, max(1, (int) config('eduksx.backups.list_limit', 30)));
        $items = array_map(fn (BackupEntry $entry): array => [
            'date' => Carbon::instance($entry->createdAt)->setTimezone((string) config('app.timezone', 'UTC'))->toIso8601String(),
            'size' => $entry->size,
            'status' => self::BACKUP_STATUS[$entry->state] ?? 'unbekannt',
        ], $entries);

        return ['configured' => true, 'readable' => true, 'items' => $items];
    }
}
