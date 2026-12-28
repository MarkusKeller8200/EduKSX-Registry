<?php

namespace App\Retention;

use App\Models\TransitionRound;
use App\Statistics\StatisticsArchive;
use App\Support\Organization;
use Carbon\CarbonImmutable;
use Closure;
use EduKSX\Core\Data\DataChanges;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Lösch-Job der Übertrittsdaten (#22, Befehl registry:loeschfristen): alle Einschulungen der Organisation inkl.
 * soft-gelöschter (Auflage 913), je Kategorie aus RetentionCatalog. Der ganze Lauf schreibt die Historie mit Quelle
 * «job»; danach die Kategorien ohne Einschulung (Primar-Konten, Warteschlange, #257) und die Historie. Nachweis im Sicherheitsprotokoll nur mit Einschulung, Kategorie und Zahlen, nie Namen oder Kinder-IDs
 * (Auflage 900): retention.deleted je Einschulung und Kategorie (nur mit Zahlen > 0), retention.failed mit
 * Klassennamen der Fehler (nie Meldungen, Auflage 916), retention.run je Lauf mit Summen. Die Vorschau schreibt und
 * protokolliert nichts. Fehler einer ganzen Kategorie (z. B. in der Abfrage der Kandidaten) werden je Einschulung und
 * Kategorie abgefangen und gezählt; der Lauf geht weiter und endet mit Fehlercode.
 *
 * Bevor die ersten Angaben der Statistik gelöscht werden, hält der Lauf sie als Zahlen fest (StatisticsArchive, 1629).
 * Scheitert das, läuft die Löschung trotzdem: Die Frist geht der Statistik vor; der Lauf endet mit Fehlercode.
 */
final class RetentionRunner
{
    /**
     * @return list<array{round_id: string|null, round: string, category: string, active: bool, count: RetentionCount}>
     */
    public function run(CarbonImmutable $asOf, bool $apply): array
    {
        if ($apply) {
            try {
                RestrictionHold::reconcile();   // vor dem ersten Löschen (#506); scheitert es, wird nichts gelöscht
            } catch (Throwable $e) {
                SecurityLog::record('retention.failed', Organization::id(), ['round_id' => null, 'category' => 'restriction_periods', 'failed' => 1, 'errors' => [class_basename($e)]]);

                throw $e;
            }
        }
        $rows = DataChanges::withSource('job', fn (): array => $this->collect($asOf, $apply));
        if (! $apply) {
            return $rows;
        }
        $total = new RetentionCount;
        foreach ($rows as $row) {
            $total->add($row['count']);
            if ($row['count']->any()) {
                SecurityLog::record('retention.deleted', Organization::id(), [
                    'round_id' => $row['round_id'],
                    'category' => $row['category'],
                    'active' => $row['active'],
                ] + $row['count']->toArray());
            }
            if ($row['count']->failed > 0) {
                SecurityLog::record('retention.failed', Organization::id(), [
                    'round_id' => $row['round_id'],
                    'category' => $row['category'],
                    'failed' => $row['count']->failed,
                    'errors' => array_keys($row['count']->errors),
                ]);
            }
        }
        SecurityLog::record('retention.run', Organization::id(), ['rounds' => count(array_unique(array_filter(array_column($rows, 'round_id'))))] + $total->toArray() + ['deferred_restricted' => $total->deferredRestricted]);

        return $rows;
    }

    /** @return list<array{round_id: string|null, round: string, category: string, active: bool, count: RetentionCount}> */
    private function collect(CarbonImmutable $asOf, bool $apply): array
    {
        $rows = [];
        $rounds = TransitionRound::query()->withTrashed()->orderBy('school_year_start')->orderBy('id')->get();
        foreach ($rounds as $round) {
            if ($apply && ! $round->trashed() && $asOf->gte(StatisticsArchive::due($round))) {
                $count = self::guarded(function () use ($round): RetentionCount {
                    StatisticsArchive::freeze($round);

                    return new RetentionCount;
                });
                if ($count->failed > 0) {
                    $rows[] = ['round_id' => $round->id, 'round' => $round->name, 'category' => 'statistics', 'active' => true, 'count' => $count];
                }
            }
            foreach (RetentionCatalog::roundCategories() as $category) {
                $active = RetentionCatalog::active($category->key());
                $rows[] = [
                    'round_id' => $round->id,
                    'round' => $round->name,
                    'category' => $category->key(),
                    'active' => $active,
                    'count' => self::guarded(fn (): RetentionCount => $category->process($round, $asOf, $apply && $active)),
                ];
            }
        }
        foreach (RetentionCatalog::organizationCategories() as $category) {
            $active = RetentionCatalog::active($category->key());
            $rows[] = [
                'round_id' => null,
                'round' => '–',
                'category' => $category->key(),
                'active' => $active,
                'count' => self::guarded(fn (): RetentionCount => $category->process($asOf, $apply && $active)),
            ];
        }
        $active = RetentionCatalog::active('history');
        $rows[] = [
            'round_id' => null,
            'round' => '–',
            'category' => 'history',
            'active' => $active,
            'count' => self::guarded(fn (): RetentionCount => (new HistoryRetention)->process($asOf, $apply && $active)),
        ];

        return $rows;
    }

    /**
     * Kategorie je Einschulung ausführen; ein Fehler ausserhalb der Kinder-Transaktionen (z. B. in der Abfrage der
     * Kandidaten) zählt als ein Fehler nur mit Klassennamen (Auflage 916), der Lauf geht mit der nächsten Kategorie weiter.
     *
     * @param  Closure(): RetentionCount  $process
     */
    private static function guarded(Closure $process): RetentionCount
    {
        try {
            // In einer äusseren Transaktion (z. B. Tests, Aufruf aus einer Transaktion) per Sicherungspunkt, sonst bricht
            // PostgreSQL nach einer fehlerhaften Abfrage die ganze Transaktion ab (SQLSTATE 25P02).
            return DB::transactionLevel() > 0 ? DB::transaction(fn (): RetentionCount => $process()) : $process();
        } catch (Throwable $e) {
            $count = new RetentionCount;
            $count->failed = 1;
            $count->errors[class_basename($e)] = true;

            return $count;
        }
    }
}
