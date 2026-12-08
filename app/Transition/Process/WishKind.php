<?php

namespace App\Transition\Process;

/** Art eines Ein- oder Umteilungswunsches der Eltern (#115). Klartext in placement_wishes.kind (Auflage 265). */
enum WishKind: string
{
    case SchoolHouse = 'school_house';
    case ClassName = 'class';
    case Companion = 'companion';

    public function label(): string
    {
        return match ($this) {
            self::SchoolHouse => 'Schulhaus',
            self::ClassName => 'Klasse',
            self::Companion => 'Mit wem',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $kind): array => ['value' => $kind->value, 'label' => $kind->label()], self::cases());
    }
}
