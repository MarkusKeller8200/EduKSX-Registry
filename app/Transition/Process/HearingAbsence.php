<?php

namespace App\Transition\Process;

/**
 * Warum vor dem Entscheid der Schulpflege keine Anhörung festgehalten ist (#830, U126). Feste Auswahl ohne Freitext, Klartext mit
 * CHECK (placement_decisions.hearing_absence).
 */
enum HearingAbsence: string
{
    case Waived = 'waived';
    case NotAttended = 'not_attended';

    public function label(): string
    {
        return match ($this) {
            self::Waived => 'Verzicht',
            self::NotAttended => 'nicht erschienen',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $c): array => ['value' => $c->value, 'label' => $c->label()], self::cases());
    }
}
