<?php

namespace App\Transition;

/** Beziehung der erziehungsberechtigten Person zum Kind (Formular: Vater, Mutter). */
enum RelationshipType: string
{
    case Mother = 'mother';
    case Father = 'father';
    case Guardian = 'guardian';

    public function label(): string
    {
        return match ($this) {
            self::Mother => 'Mutter',
            self::Father => 'Vater',
            self::Guardian => 'Erziehungsberechtigte Person',
        };
    }
}
