<?php

namespace App\Transition\Process;

/**
 * Grund eines Einteilungsgesuchs (#746): aus dieser festen Liste; dazu dürfen die Eltern im Elternzugang
 * einen kurzen Hinweis schreiben (`reason_note`, Auflage 1997). Zu «nicht mit
 * Kind» gibt es keinen Grund, auch nicht in der Datenbank.
 */
enum WishReason: string
{
    case Siblings = 'siblings';
    case SchoolRoute = 'school_route';
    case CarePlace = 'care_place';
    case Friendship = 'friendship';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Siblings => 'Geschwister',
            self::SchoolRoute => 'Schulweg',
            self::CarePlace => 'Betreuungsort',
            self::Friendship => 'Bestehende Freundschaft',
            self::Other => 'Anderer Grund (die Schule fragt nach)',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $reason): array => ['value' => $reason->value, 'label' => $reason->label()], self::cases());
    }
}
