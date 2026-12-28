<?php

namespace App\Transition\Closing;

use App\Access\AccountRights;
use App\Access\HouseSight;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Retention\Holds;
use App\Support\Features;
use App\Transition\Assistant\TeacherChecklist;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\Reports\ParentReports;
use App\Transition\Reminders;
use Carbon\CarbonImmutable;

/**
 * Abschlusskontrolle vor «Einschulung abschliessen» (#645): sieben Punkte mit Stand und Anzahl offener Kinder bzw. Meldungen,
 * ohne Namen. Offene Punkte warnen nur; was den Abschluss sperrt, prüft TransitionRoundController::close.
 *
 * Stand: done, open, none (Bereich ist ausgeschaltet), hidden (kein Recht auf die Angabe).
 */
final class ClosingChecklist
{
    /**
     * @param  array{exportable: int, not_entering: int, without_placement: int, without_house: int, without_class: int, without_teacher: int}  $counts  PlacementExport::count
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
            self::signatures($round),
            self::proceedings($round, $user),
            self::parentReports($round, $user),
            self::point('transfer', $transfer === 'confirmed', 0),
        ];
    }

    /**
     * Fehlende Unterschriften der Eltern, nur als Anzahl; die Klassen dazu stehen in der Übersicht «Zuteilung» (#326).
     * Kinder ohne Klasse kommen dort nicht vor und zählen hier dazu. Die Rückseite zählt nicht (Auflage 1977).
     *
     * @return array{key: string, state: 'done'|'open'|'none'|'hidden', open: int}
     */
    private static function signatures(TransitionRound $round): array
    {
        $counts = app(Reminders::class)->missingSignatures($round, HouseSight::everyone());
        $unassigned = $round->students()->placeable()->whereNull('transition_class_id')
            ->with(['form', 'placementDecisions', 'signatureRequests', 'onsiteSignatures', 'round'])->get();
        $open = array_sum(array_column($counts, 'missing'))
            + $unassigned->reject(fn (TransitionStudent $s): bool => TeacherChecklist::signed($s))->count();
        $total = array_sum(array_column($counts, 'total')) + $unassigned->count();

        return self::point('signatures', $open === 0 && $total > 0, $open);
    }

    /**
     * Hängige Verfahren und laufende Rekursfristen, nur als Anzahl. Entscheide lassen sich auch nach dem Abschluss
     * erfassen (Block «Prozess nach VSA» in routes/web.php).
     *
     * @return array{key: string, state: 'done'|'open'|'none'|'hidden', open: int}
     */
    private static function proceedings(TransitionRound $round, ?User $user): array
    {
        if (! AccountRights::has($user, 'placement_decisions.read_sensitive')) {
            return ['key' => 'proceedings', 'state' => 'hidden', 'open' => 0];
        }
        $open = count(Holds::appealHeld($round, CarbonImmutable::now()));

        return self::point('proceedings', $open === 0, $open);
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
        $open = ParentReports::openCount($round);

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
