<?php

namespace App\Career;

use App\Support\Organization;
use EduKSX\Core\Security\SecurityLog;

/**
 * Leseprotokoll der Schullaufbahn (DB B11, wie App\Transition\ReadLog): Abteilung und Bemerkungen gelesen. Nur IDs und
 * Anzahl, nie Inhalte.
 */
final class CareerReadLog
{
    public const ACTION = 'career_events.read';

    /** @param  array<int, mixed>  $learnerIds */
    public static function sensitive(string $context, array $learnerIds): string
    {
        // subject_access: Auskunft nach § 20 IDG (#23)
        if (! in_array($context, ['detail', 'list', 'pdf', 'export', 'subject_access'], true)) {
            throw new \InvalidArgumentException("Unbekannter Zusammenhang «{$context}» (detail, list, pdf, export, subject_access).");
        }

        return SecurityLog::record(self::ACTION, Organization::id(), array_filter([
            'context' => $context,
            'count' => count($learnerIds),
            'learner_id' => count($learnerIds) === 1 ? (string) array_values($learnerIds)[0] : null,
        ], fn (mixed $value): bool => $value !== null));
    }
}
