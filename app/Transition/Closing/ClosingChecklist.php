<?php

namespace App\Transition\Closing;

use App\Access\AccountRights;
use App\Models\ParentReportItem;
use App\Models\TransitionRound;
use App\Models\User;
use App\Support\Features;
use App\Transition\Parents\Access\ParentAccessService;

/**
 * Abschlusskontrolle vor «Einschulung abschliessen» (#645): fünf Punkte mit Stand und Anzahl offener Kinder bzw. Meldungen,
 * ohne Namen. Offene Punkte warnen nur; was den Abschluss sperrt, prüft TransitionRoundController::close.
 *
 * Stand: done, open, none (Bereich ist ausgeschaltet), hidden (kein Recht auf die Angabe).
 */
final class ClosingChecklist
{
    /**
     * @param  array{exportable: int, not_entering: int, without_placement: int, without_house: int, without_class: int}  $counts  PlacementExport::count
     * @param  'no_download'|'open'|'outdated'|'confirmed'  $transfer
     * @return list<array{key: string, state: 'done'|'open'|'none'|'hidden', open: int}>
     */
    public static function points(TransitionRound $round, array $counts, string $transfer, ?User $user): array
    {
        $assigned = Features::classAssignment();
        $any = $counts['exportable'] > 0;

        return [
            self::point('placement', $any && $counts['without_placement'] === 0, $counts['without_placement']),
            $assigned ? self::point('house', $any && $counts['without_house'] === 0, $counts['without_house']) : self::none('house'),
            $assigned ? self::point('class', $round->placement_completed_at !== null && $counts['without_class'] === 0, $counts['without_class']) : self::none('class'),
            self::parentReports($round, $user),
            self::point('transfer', $transfer === 'confirmed', 0),
        ];
    }

    /** @return array{key: string, state: 'done'|'open'|'none'|'hidden', open: int} */
    private static function parentReports(TransitionRound $round, ?User $user): array
    {
        if (! ParentAccessService::enabled()) {
            return self::none('parent_reports');
        }
        if (! AccountRights::has($user, 'parent_reports.write')) {
            return ['key' => 'parent_reports', 'state' => 'hidden', 'open' => 0];
        }
        $open = ParentReportItem::query()->where('transition_round_id', $round->id)->where('status', ParentReportItem::OPEN)->count();

        return self::point('parent_reports', $open === 0, $open);
    }

    /** @return array{key: string, state: 'done'|'open', open: int} */
    private static function point(string $key, bool $done, int $open): array
    {
        return ['key' => $key, 'state' => $done ? 'done' : 'open', 'open' => $open];
    }

    /** @return array{key: string, state: 'none', open: int} */
    private static function none(string $key): array
    {
        return ['key' => $key, 'state' => 'none', 'open' => 0];
    }
}
