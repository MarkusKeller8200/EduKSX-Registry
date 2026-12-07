<?php

namespace App\Transition;

/**
 * Grund für das Wiederöffnen eines abgeschlossenen Formulars durch die Verwaltung (D4, #19, #86, Auflage 139): feste
 * Auswahl statt Freitext, damit keine Gesundheits- oder sonderpädagogischen Angaben in der Begründung landen.
 */
enum ReopenReason: string
{
    case IncorrectData = 'incorrect_data';
    case SpecialNeedsMissing = 'special_needs_missing';
    case ParentsChanged = 'parents_changed';
    case Signature = 'signature';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::IncorrectData => 'Angaben fehlerhaft oder unvollständig',
            self::SpecialNeedsMissing => 'Rückseite ergänzen',
            self::ParentsChanged => 'Elternentscheid geändert',
            self::Signature => 'Unterschrift fehlt oder neu nötig',
            self::Other => 'Anderer Grund',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $r): array => ['value' => $r->value, 'label' => $r->label()], self::cases());
    }
}
