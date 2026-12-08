<?php

namespace App\Transition;

/**
 * Grund für das Wiederöffnen eines abgeschlossenen Formulars durch die Verwaltung (D4, #19, #86, Auflage 139): feste
 * Auswahl statt Freitext, damit keine Gesundheits- oder sonderpädagogischen Angaben in der Begründung landen. Neutral
 * benannt (kein Hinweis auf die Rückseite K4, Auflage 171). In der Verwaltung lesbar nur mit
 * placement_decisions.read_sensitive (ohne dieses Recht kein Grund, Auflage 171); die Klassenlehrperson der eigenen
 * Klasse sieht den Grund bei jedem Wiederöffnen auf der Seite des Kindes, auch ohne Rückfrage (Auflage 240, OFFEN).
 */
enum ReopenReason: string
{
    case IncorrectData = 'incorrect_data';
    case Supplement = 'supplement';
    case ParentsChanged = 'parents_changed';
    case Signature = 'signature';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::IncorrectData => 'Angaben fehlerhaft oder unvollständig',
            self::Supplement => 'Angaben ergänzen',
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
