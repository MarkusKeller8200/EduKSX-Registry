<?php

namespace App\Retention;

use App\Models\TransitionRound;
use App\Support\Organization;
use Carbon\CarbonImmutable;
use EduKSX\Core\Data\DataChanges;
use EduKSX\Core\Security\SecurityLog;

/**
 * Lösch-Job der Übertrittsdaten (#22, Befehl registry:loeschfristen): alle Einschulungen der Organisation inkl.
 * soft-gelöschter (Auflage 913), je Kategorie aus RetentionCatalog. Der ganze Lauf schreibt die Historie mit Quelle
 * «job». Nachweis im Sicherheitsprotokoll nur mit Einschulung, Kategorie und Zahlen, nie Namen oder Kinder-IDs
 * (Auflage 900): retention.deleted je Einschulung und Kategorie (nur mit Zahlen > 0), retention.failed mit
 * Klassennamen der Fehler (nie Meldungen, Auflage 916), retention.run je Lauf mit Summen. Die Vorschau schreibt und
 * protokolliert nichts.
 */
final class RetentionRunner
{
    /**
     * @return list<array{round_id: string|null, round: string, category: string, active: bool, count: RetentionCount}>
     */
    public function run(CarbonImmutable $asOf, bool $apply): array
    {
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
        SecurityLog::record('retention.run', Organization::id(), ['rounds' => count(array_unique(array_filter(array_column($rows, 'round_id'))))] + $total->toArray());

        return $rows;
    }

    /** @return list<array{round_id: string|null, round: string, category: string, active: bool, count: RetentionCount}> */
    private function collect(CarbonImmutable $asOf, bool $apply): array
    {
        $rows = [];
        $rounds = TransitionRound::query()->withTrashed()->orderBy('school_year_start')->orderBy('id')->get();
        foreach ($rounds as $round) {
            foreach (RetentionCatalog::roundCategories() as $category) {
                $active = RetentionCatalog::active($category->key());
                $rows[] = [
                    'round_id' => $round->id,
                    'round' => $round->name,
                    'category' => $category->key(),
                    'active' => $active,
                    'count' => $category->process($round, $asOf, $apply && $active),
                ];
            }
        }
        $active = RetentionCatalog::active('history');
        $rows[] = [
            'round_id' => null,
            'round' => '–',
            'category' => 'history',
            'active' => $active,
            'count' => (new HistoryRetention)->process($asOf, $apply && $active),
        ];

        return $rows;
    }
}
