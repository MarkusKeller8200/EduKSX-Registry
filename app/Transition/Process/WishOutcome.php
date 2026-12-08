<?php

namespace App\Transition\Process;

/**
 * Ergebnis eines Einteilungswunsches (#115). Klartext in placement_wishes.outcome (Auflage 265); setzen und den Grund
 * lesen nur mit placement_decisions.read_sensitive (Auflage 266).
 */
enum WishOutcome: string
{
    case Open = 'open';
    case Considered = 'considered';
    case NotConsidered = 'not_considered';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Offen',
            self::Considered => 'Berücksichtigt',
            self::NotConsidered => 'Nicht berücksichtigt',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $outcome): array => ['value' => $outcome->value, 'label' => $outcome->label()], self::cases());
    }
}
