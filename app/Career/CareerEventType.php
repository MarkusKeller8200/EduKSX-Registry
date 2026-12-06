<?php

namespace App\Career;

/** Art eines Ereignisses der Schullaufbahn (#32, Konzept registry §2). */
enum CareerEventType: string
{
    case Entry = 'entry';
    case Transfer = 'transfer';
    case Promotion = 'promotion';
    case Repetition = 'repetition';
    case Change = 'change';
    case Exit = 'exit';

    public function label(): string
    {
        return match ($this) {
            self::Entry => 'Eintritt',
            self::Transfer => 'Übertritt',
            self::Promotion => 'Promotion',
            self::Repetition => 'Repetition',
            self::Change => 'Wechsel',
            self::Exit => 'Austritt',
        };
    }

    /** Austritt ohne Stufe und Jahrgang; alle anderen Ereignisse halten fest, wo die Person danach steht. */
    public function needsLevel(): bool
    {
        return $this !== self::Exit;
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $type): array => ['value' => $type->value, 'label' => $type->label()], self::cases());
    }
}
