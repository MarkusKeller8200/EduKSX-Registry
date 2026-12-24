<?php

namespace App\Transition;

/**
 * Grund für das Wiederöffnen einer abgeschlossenen Einschulung (#510, Entscheid 24.12.2026): feste, neutrale Auswahl statt Freitext, damit
 * keine Angaben zu Kindern ins Protokoll gelangen.
 */
enum RoundReopenReason: string
{
    case Correction = 'correction';
    case LateChange = 'late_change';
    case ClosedByMistake = 'closed_by_mistake';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Correction => 'Angaben korrigieren',
            self::LateChange => 'Nachträgliche Änderung (z. B. Zuzug oder Entscheid)',
            self::ClosedByMistake => 'Irrtümlich abgeschlossen',
            self::Other => 'Anderer Grund',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $r): array => ['value' => $r->value, 'label' => $r->label()], self::cases());
    }
}
