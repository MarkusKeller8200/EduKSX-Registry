<?php

namespace App\Retention;

use Carbon\CarbonImmutable;

/**
 * Vorschau des Lösch-Jobs (#22, #258): zählt je Einschulung und Kategorie, was jetzt bzw. in den nächsten Tagen fällig
 * ist und was zurückgestellt bleibt. Nur Zahlen, nie Namen oder Kinder-IDs (Auflage 900); schreibt und protokolliert
 * nichts. Quelle für `registry:loeschfristen --vorschau` und Administration › System. Ohne $withAppeal (Konto ohne
 * placement_decisions.read_sensitive, Auflage 921) bleibt «zurückgestellt: Rekurs» leer, und Zeilen, die nur daraus
 * bestehen, fallen weg.
 */
final class RetentionPreview
{
    /**
     * @return array{days: int, failed: int, rows: list<array{round: string, category: string, label: string, active: bool, due_now: int, due_soon: int, deferred_appeal: int|null, deferred_remote: int, deferred_archive: int, deferred_dependency: int}>}
     */
    public static function build(RetentionRunner $runner, CarbonImmutable $now, ?int $days = null, bool $withAppeal = true): array
    {
        $days ??= RetentionDates::int('preview_days', 30);
        $labels = array_map(fn (array $c): string => $c['label'], RetentionCatalog::all());
        $current = $runner->run($now, false);
        $later = $runner->run($now->addDays($days), false);
        $rows = [];
        $failed = 0;
        foreach ($current as $i => $row) {
            $next = $later[$i]['count'] ?? new RetentionCount;
            $failed += $row['count']->failed + $next->failed;
            $soon = max(0, $next->deleted - $row['count']->deleted);
            $deferred = $withAppeal ? $row['count']->deferred() : $row['count']->deferredRemote + $row['count']->deferredArchive + $row['count']->deferredDependency;
            if ($row['count']->deleted + $soon + $deferred === 0) {
                continue;
            }
            $rows[] = [
                // Kategorien ohne Einschulung (Primar-Konten, Warteschlange, Historie) gelten für die ganze Schule
                'round' => $row['round_id'] === null ? 'keine (gilt für die Schule)' : $row['round'],
                'category' => $row['category'],
                'label' => $labels[$row['category']] ?? $row['category'],
                'active' => $row['active'],
                'due_now' => $row['count']->deleted,
                'due_soon' => $soon,
                'deferred_appeal' => $withAppeal ? $row['count']->deferredAppeal : null,
                'deferred_remote' => $row['count']->deferredRemote,
                'deferred_archive' => $row['count']->deferredArchive,
                'deferred_dependency' => $row['count']->deferredDependency,
            ];
        }

        return ['days' => $days, 'failed' => $failed, 'rows' => $rows];
    }
}
