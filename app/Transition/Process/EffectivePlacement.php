<?php

namespace App\Transition\Process;

use App\Models\PlacementDecision;
use App\Models\TransitionStudent;
use App\Transition\Division;
use App\Transition\ParentConsent;

/**
 * Massgebende Zuteilung eines Kindes (#66, U30, U38): Rekursentscheid «geändert» → Entscheid der Schulpflege → ZE2
 * (einverstanden) → ZE1 (einverstanden). Ohne Einigung und ohne Entscheid der Schulpflege gibt es keine. ZE1 und ZE2
 * zählen erst nach dem Abschluss des Formulars. Liest verschlüsselte Angaben: nur mit
 * placement_decisions.read_sensitive verwenden und protokollieren (ReadLog); Statistik nur aggregiert.
 */
final readonly class EffectivePlacement
{
    public const SOURCE_APPEAL = 'appeal';

    public const SOURCE_BOARD = 'board';

    public const SOURCE_SECOND = 'ze2';

    public const SOURCE_FIRST = 'ze1';

    public function __construct(public Division $division, public string $source) {}

    public static function of(TransitionStudent $student): ?self
    {
        // «nicht eintretend» (#67, U31): keine Zuteilung in die Sek Bülach
        if ($student->not_entering_at !== null) {
            return null;
        }
        /** @var array<int, PlacementDecision> $decisions */
        $decisions = $student->placementDecisions->keyBy('stage')->all();
        $board = $decisions[3] ?? null;
        if ($board !== null) {
            $changed = $board->appeal_outcome === AppealOutcome::Changed->value ? Division::tryFrom((string) $board->appeal_division) : null;
            if ($changed !== null && $board->appeal_decided_on !== null) {
                return new self($changed, self::SOURCE_APPEAL);
            }
            $division = Division::tryFrom((string) $board->division);
            if ($division !== null && $board->decided_on !== null) {
                return new self($division, self::SOURCE_BOARD);
            }
        }
        if ($student->form?->submitted_at === null) {
            return null;
        }
        foreach ([2 => self::SOURCE_SECOND, 1 => self::SOURCE_FIRST] as $stage => $source) {
            $decision = $decisions[$stage] ?? null;
            $division = Division::tryFrom((string) $decision?->division);
            if ($decision?->parent_consent === ParentConsent::Agreed->value && $division !== null) {
                return new self($division, $source);
            }
        }

        return null;
    }

    public function sourceLabel(): string
    {
        return match ($this->source) {
            self::SOURCE_APPEAL => 'Rekursentscheid',
            self::SOURCE_BOARD => 'Entscheid der Schulpflege',
            self::SOURCE_SECOND => 'Zuteilungsentscheid 2',
            default => 'Zuteilungsentscheid 1',
        };
    }

    /** Anzeige als Text, z. B. «Abteilung B – Entscheid der Schulpflege». */
    public function label(): string
    {
        return 'Abteilung '.$this->division->value.' – '.$this->sourceLabel();
    }
}
