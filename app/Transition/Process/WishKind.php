<?php

namespace App\Transition\Process;

/**
 * Art eines Zuteilungswunsches der Eltern (#115, erweitert #204 Z9, Entscheid D5 = U46). Klartext in
 * placement_wishes.kind (Auflage 265).
 *
 * - Schulhaus: Auswahl aus den Sek-Schulhäusern (#31); bestehende Wünsche mit Freitext bleiben gültig
 * - mit Kind / nicht mit Kind: Auswahl eines Kindes derselben Einschulung (KLP: nur eigene Klasse); «nicht mit» nur mit
 *   placement_decisions.read_sensitive bzw. für die KLP die selbst erfassten (Auflagen 640, 642)
 * - bei Lehrperson: Name der Sek-Lehrperson (höchstens 100 Zeichen, es gibt keine Liste); kein «nicht bei Lehrperson»
 * - Klasse und «Mit wem»: bisherige Freitext-Arten (#115), nur noch lesen, Ergebnis setzen und löschen
 */
enum WishKind: string
{
    case SchoolHouse = 'school_house';
    case WithStudent = 'with_student';
    case NotWithStudent = 'not_with_student';
    case WithTeacher = 'with_teacher';
    case ClassName = 'class';
    case Companion = 'companion';

    public function label(): string
    {
        return match ($this) {
            self::SchoolHouse => 'Schulhaus',
            self::WithStudent => 'Mit Kind',
            self::NotWithStudent => 'Nicht mit Kind',
            self::WithTeacher => 'Bei Lehrperson',
            self::ClassName => 'Klasse (bisheriger Freitext)',
            self::Companion => 'Mit wem (bisheriger Freitext)',
        };
    }

    /** Negativer Wunsch: nur mit placement_decisions.read_sensitive bzw. für die KLP die selbst erfassten (Auflage 642). */
    public function isNegative(): bool
    {
        return $this === self::NotWithStudent;
    }

    /** Bisherige Freitext-Art: nicht mehr neu erfassen. */
    public function isLegacy(): bool
    {
        return $this === self::ClassName || $this === self::Companion;
    }

    public function needsStudent(): bool
    {
        return $this === self::WithStudent || $this === self::NotWithStudent;
    }

    /**
     * Arten zum Erfassen; «nicht mit Kind» nur, wenn die Person negative Wünsche sehen darf.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function options(bool $negative): array
    {
        $kinds = array_filter(self::cases(), fn (self $kind): bool => ! $kind->isLegacy() && ($negative || ! $kind->isNegative()));

        return array_values(array_map(fn (self $kind): array => ['value' => $kind->value, 'label' => $kind->label()], $kinds));
    }

    /** @return list<string> Werte zum Erfassen */
    public static function selectable(bool $negative): array
    {
        return array_column(self::options($negative), 'value');
    }
}
