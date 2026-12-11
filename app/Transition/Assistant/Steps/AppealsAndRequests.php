<?php

namespace App\Transition\Assistant\Steps;

use App\Models\PlacementWish;
use App\Transition\Assistant\BaseStep;
use App\Transition\Assistant\RoundSnapshot;
use App\Transition\Assistant\StepState;
use Illuminate\Support\Carbon;

/**
 * Schritt 10: Rekurse und Ein-/Umteilungswünsche auswerten (#115). Stand aus den Wünschen (bearbeitet = Ergebnis
 * gesetzt); Zahl der Wünsche nur mit placement_wishes.write, Totale zu Schulpflege und Rekurs nur mit
 * placement_decisions.read_sensitive (Auflagen 242, 266).
 */
final class AppealsAndRequests extends BaseStep
{
    public function key(): string
    {
        return 'appeals_and_requests';
    }

    public function order(): int
    {
        return 100;
    }

    public function label(): string
    {
        return 'Rekurse und Ein-/Umteilungswünsche auswerten';
    }

    public function office(): string
    {
        return 'Verwaltung Sek';
    }

    public function state(RoundSnapshot $snapshot): StepState
    {
        $wishes = self::wishes($snapshot);

        return self::fromCounts($wishes['total'] - $wishes['open'], $wishes['total']);
    }

    public function progress(RoundSnapshot $snapshot): ?string
    {
        $parts = [];
        $counts = $snapshot->sensitiveCounts();
        if ($counts !== null) {
            $parts[] = $counts['board'].' an die Schulpflege überwiesen, '.$counts['appeals'].' Rekurse';
        }
        if ($snapshot->can('placement_wishes.write')) {
            $wishes = self::wishes($snapshot);
            $parts[] = $wishes['total'].' Wünsche, davon '.$wishes['open'].' offen';
        }

        return $parts === [] ? null : implode('; ', $parts);
    }

    public function link(RoundSnapshot $snapshot): ?array
    {
        return $snapshot->can('placement_wishes.write')
            ? ['href' => '/verwaltung/einschulungen/'.$snapshot->round->id.'/rekurse-wuensche', 'label' => 'Rekurse und Wünsche']
            : null;
    }

    /**
     * Wünsche der eintretenden Kinder der Einschulung, gesamt und offen (eine Abfrage). Ohne
     * placement_decisions.read_sensitive ohne «nicht mit Kind» (#204, Auflagen 642, 643): Zahl und Stand verraten sonst,
     * dass es negative Wünsche gibt.
     *
     * @return array{total: int, open: int}
     */
    private static function wishes(RoundSnapshot $snapshot): array
    {
        $sensitive = $snapshot->can('placement_decisions.read_sensitive');

        return $snapshot->remember('placement_wishes'.($sensitive ? '_sensitive' : ''), function () use ($snapshot, $sensitive): array {
            $row = PlacementWish::query()->visibleTo($sensitive)
                ->join('transition_students', fn ($j) => $j->on('transition_students.organization_id', '=', 'placement_wishes.organization_id')
                    ->on('transition_students.id', '=', 'placement_wishes.transition_student_id'))
                ->where('transition_students.transition_round_id', $snapshot->round->id)
                ->whereNull('transition_students.not_entering_at')
                ->selectRaw("count(*) as total, sum(case when placement_wishes.outcome = 'open' then 1 else 0 end) as open")
                ->toBase()->first();

            return ['total' => (int) ($row->total ?? 0), 'open' => (int) ($row->open ?? 0)];
        });
    }

    public function deadline(RoundSnapshot $snapshot): ?Carbon
    {
        return $snapshot->round->placement_requests_due_on;
    }

    public function note(RoundSnapshot $snapshot): string
    {
        return 'Schulpflege und Rekurs erfassen Sie beim Kind, Wünsche beim Kind oder in der Übersicht.';
    }
}
