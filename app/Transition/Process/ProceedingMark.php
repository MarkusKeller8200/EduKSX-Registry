<?php

namespace App\Transition\Process;

use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Retention\Holds;
use Carbon\CarbonImmutable;

/**
 * Kennzeichen zum Verfahren der Schulpflege in der Klasseneinteilung (#705), getrennt von den Wünschen: «Verfahren offen», solange
 * der Entscheid der Schulpflege oder des Rekurses aussteht, nicht eröffnet ist oder die Rekursfrist läuft (App\Retention\Holds),
 * und «massgebender Entscheid», wenn die Abteilung aus einem solchen Entscheid stammt. Nur mit
 * placement_decisions.read_sensitive verwenden und protokollieren (Auflage 196).
 */
final readonly class ProceedingMark
{
    /** @param  array<string, true>  $held  Kinder mit hängigem Verfahren oder laufender Rekursfrist */
    private function __construct(private array $held) {}

    public static function for(TransitionRound $round): self
    {
        return new self(Holds::appealHeld($round, CarbonImmutable::now()));
    }

    /** @return array{open: string|null, decision: string|null} */
    public function of(TransitionStudent $student): array
    {
        $stage = StudentStage::of($student, true);
        $open = $stage->needsBoard() && ($stage === StudentStage::BoardRequested || isset($this->held[$student->id]));
        $placement = EffectivePlacement::of($student);
        $decided = $placement !== null && in_array($placement->source, [EffectivePlacement::SOURCE_BOARD, EffectivePlacement::SOURCE_APPEAL], true);

        return [
            'open' => $open ? self::text($stage) : null,
            'decision' => $decided ? $placement->sourceLabel() : null,
        ];
    }

    private static function text(StudentStage $stage): string
    {
        return match ($stage) {
            StudentStage::BoardRequested => 'Entscheid der Schulpflege verlangt',
            StudentStage::BoardReferred => 'Entscheid der Schulpflege steht aus',
            StudentStage::BoardDecided => 'Entscheid der Schulpflege noch nicht eröffnet',
            StudentStage::BoardNotified => 'Rekursfrist läuft',
            StudentStage::AppealPending => 'Rekurs hängig',
            default => 'Frist nach dem Rekursentscheid läuft',
        };
    }
}
