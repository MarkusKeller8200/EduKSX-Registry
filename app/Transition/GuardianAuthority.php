<?php

namespace App\Transition;

/**
 * Berechtigung einer Person (#877, U130): Erziehungsberechtigte unterschreiben, melden und nehmen an Gesprächen teil. Wer nur
 * informationsberechtigt ist, sieht den Elternzugang, ohne etwas zu melden. Wer keines von beiden ist, erhält nichts.
 */
enum GuardianAuthority: string
{
    case Parental = 'parental';
    case Information = 'information';
    case None = 'none';

    /** Antwort auf «Erziehungsberechtigt» */
    public function label(): string
    {
        return match ($this) {
            self::Parental => 'Ja',
            self::Information => 'Nein, nur informationsberechtigt',
            self::None => 'Nein',
        };
    }

    /** Gibt weniger Rechte als $other */
    public function below(self $other): bool
    {
        return array_search($this, self::cases(), true) > array_search($other, self::cases(), true);
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $case): array => ['value' => $case->value, 'label' => $case->label()], self::cases());
    }
}
