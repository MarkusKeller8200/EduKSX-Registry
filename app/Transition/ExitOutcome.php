<?php

namespace App\Transition;

/**
 * Resultat nach dem Abschluss des Übertrittsformulars (#324, U66): von der Sek-Verwaltung erfasst, ohne das Formular
 * wieder zu öffnen. Ausser «nicht bestanden» bedeutet jeder Wert einen Eintritt an eine andere Schule: das Kind ist
 * «nicht einzuteilen» (Klasseneinteilung, Zuteilung, Übernahme). Den Wert sehen nur Personen mit
 * transition_rounds.write oder placement_decisions.read_sensitive (Auflage 1233), sonst nur «nicht einzuteilen».
 */
enum ExitOutcome: string
{
    case GymnasiumPassed = 'gymnasium_passed';
    case GymnasiumFailed = 'gymnasium_failed';
    case SportSchool = 'sport_school';
    case PrivateSchool = 'private_school';

    /** Hinweis in Listen ohne Einblick in den Wert (Auflage 1233). */
    public const NOT_PLACED_LABEL = 'nicht einzuteilen';

    public function label(): string
    {
        return match ($this) {
            self::GymnasiumPassed => 'Gymiprüfung bestanden – Eintritt Gymnasium',
            self::GymnasiumFailed => 'Gymiprüfung nicht bestanden – tritt in die Sekundarschule ein',
            self::SportSchool => 'Eintritt Sportschule',
            self::PrivateSchool => 'Eintritt Privatschule',
        };
    }

    /** Tritt an eine andere Schule über und wird nicht eingeteilt. */
    public function leaves(): bool
    {
        return $this !== self::GymnasiumFailed;
    }

    /** @return list<string> Werte, die «nicht einzuteilen» bedeuten */
    public static function leavingValues(): array
    {
        return array_values(array_map(fn (self $o): string => $o->value, array_filter(self::cases(), fn (self $o): bool => $o->leaves())));
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $o): array => ['value' => $o->value, 'label' => $o->label()], self::cases());
    }
}
