<?php

namespace App\Transition;

/**
 * Kenntnisnahme «Einsicht in Abklärungsakten» (Auflage 48): eine Information, keine Einwilligung. Erfasst wird nur, ob
 * die Eltern das Papier unterschrieben haben; keine Akten-Uploads.
 */
enum RecordsAccessStatus: string
{
    case Signed = 'signed';
    case NotSigned = 'not_signed';
    case Refused = 'refused';

    public function label(): string
    {
        return match ($this) {
            self::Signed => 'auf Papier unterschrieben',
            self::NotSigned => 'nicht unterschrieben',
            self::Refused => 'Unterschrift verweigert',
        };
    }
}
