<?php

namespace App\Transition\Assistant\Steps;

use App\Models\TransitionStudent;
use App\Transition\Assistant\BaseStep;
use App\Transition\Assistant\RoundSnapshot;
use App\Transition\Assistant\StepState;
use App\Transition\Process\SecondTalkPlanning;
use Illuminate\Support\Carbon;

/**
 * Schritt 9: ZE2 mit Sek-LP planen (#114). Fälle = Kinder mit ZE1 «nicht einverstanden» (auch Entwurf), erledigt =
 * Planung mitgeteilt und seither unverändert (Termin optional, den legt die Klassenlehrperson fest, #215). Zahlen und Stand nur mit placement_decisions.read_sensitive (Auflagen
 * 242, 261): ohne das Recht neutral «offen» ohne Zahl und ohne «überfällig».
 */
final class PlanSecondDecision extends BaseStep
{
    public function key(): string
    {
        return 'plan_second_decision';
    }

    public function order(): int
    {
        return 90;
    }

    public function label(): string
    {
        return 'ZE2 planen';
    }

    public function office(): string
    {
        return 'Schulleitung Sek, Sek-Lehrpersonen';
    }

    public function state(RoundSnapshot $snapshot): StepState
    {
        $counts = self::counts($snapshot);

        return $counts === null ? StepState::Open : self::fromCounts($counts['notified'], $counts['cases']);
    }

    public function known(RoundSnapshot $snapshot): bool
    {
        return $snapshot->sensitive();
    }

    public function progress(RoundSnapshot $snapshot): string
    {
        $counts = self::counts($snapshot);

        return $counts === null ? 'Den Stand sieht die Schulleitung.'
            : $counts['cases'].($counts['cases'] === 1 ? ' ZE2-Fall (Eltern' : ' ZE2-Fälle (Eltern').' im ZE1 nicht einverstanden), '.$counts['planned'].' mit Lehrperson, '.$counts['notified'].' mitgeteilt';
    }

    public function measure(RoundSnapshot $snapshot): ?array
    {
        $counts = self::counts($snapshot);

        return $counts === null ? null : [
            'done' => $counts['notified'],
            'total' => $counts['cases'],
            'text' => $counts['cases'] === 0 ? '0 Fälle' : $counts['notified'].' von '.$counts['cases'].($counts['cases'] === 1 ? ' Fall' : ' Fällen').' mitgeteilt',
        ];
    }

    public function attention(RoundSnapshot $snapshot): ?string
    {
        $counts = self::counts($snapshot);
        $missing = $counts === null ? 0 : $counts['cases'] - $counts['planned'];

        return match (true) {
            $missing <= 0 => null,
            $missing === 1 => '1 Fall ohne Lehrperson der Sek',
            default => $missing.' Fälle ohne Lehrperson der Sek',
        };
    }

    public function deadline(RoundSnapshot $snapshot): ?Carbon
    {
        // Frist nur mit read_sensitive: «überfällig» verriete sonst, dass es ZE2-Fälle gibt (Auflage 242). Mit dem Zeitplan
        // für Gespräche ohne Einigung (#213) muss die Lehrperson vor den Zweitgesprächen zugeteilt sein.
        $round = $snapshot->round;

        return $snapshot->sensitive() ? ($round->second_talks_from_on ?? $round->second_submission_due_on) : null;
    }

    public function link(RoundSnapshot $snapshot): ?array
    {
        return $snapshot->sensitive() && $snapshot->can('second_talks.write')
            ? ['href' => '/verwaltung/einschulungen/'.$snapshot->round->id.'/ze2', 'label' => 'Zweitgespräche & ZE2']
            : null;
    }

    /** Stammdaten, die hier zum ersten Mal gebraucht werden; der Hinweis gilt unabhängig davon, ob es Fälle gibt (242). */
    public function note(RoundSnapshot $snapshot): string
    {
        return 'Vorher erfassen: Schulhäuser der Sekundarschule mit Schulleitung, Lehrpersonen für Zweitgespräche und je Schulhaus der Schulgemeinden die Schulleitung.';
    }

    /**
     * Fälle, geplante (mit Termin) und mitgeteilte (seither unverändert) Gespräche; null ohne read_sensitive.
     *
     * @return array{cases: int, planned: int, notified: int}|null
     */
    private static function counts(RoundSnapshot $snapshot): ?array
    {
        if (! $snapshot->sensitive()) {
            return null;
        }

        return $snapshot->remember('second_talks', function () use ($snapshot): array {
            $cases = SecondTalkPlanning::students($snapshot->round, $snapshot->sight('placement_decisions.read_sensitive'))->filter(fn (TransitionStudent $s): bool => SecondTalkPlanning::applies($s));
            // zugeteilt = Lehrperson Sek zugeteilt; den Termin legt die Klassenlehrperson fest (#215)
            $planned = $cases->filter(fn (TransitionStudent $s): bool => $s->secondTalkPlan !== null);

            return [
                'cases' => $cases->count(),
                'planned' => $planned->count(),
                'notified' => $planned->filter(fn (TransitionStudent $s): bool => $s->secondTalkPlan?->notified_at !== null
                    && ! $s->secondTalkPlan->changedSinceNotice())->count(),
            ];
        });
    }
}
