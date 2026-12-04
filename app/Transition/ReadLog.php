<?php

namespace App\Transition;

use App\Support\Organization;
use EduKSX\Core\Security\SecurityLog;

/**
 * Leseprotokoll für Zuteilungsentscheide (DB B11, Datenschutz-Auflage 14): jeder Lesezugriff auf Detail, Listen mit
 * Zuteilung, PDF und Export kommt ins Sicherheitsprotokoll – nur IDs und Anzahl, nie Inhalte. Genutzt ab Teil B.
 */
final class ReadLog
{
    public const ACTION = 'placement_decisions.read';

    public const CONTEXTS = ['detail', 'list', 'pdf', 'export'];

    /**
     * @param  list<string>  $studentIds
     * @return string event_id
     */
    public static function placementDecisions(string $context, array $studentIds, ?string $roundId = null): string
    {
        if (! in_array($context, self::CONTEXTS, true)) {
            throw new \InvalidArgumentException("Unbekannter Zusammenhang «{$context}» (detail, list, pdf, export).");
        }

        return SecurityLog::record(self::ACTION, Organization::id(), array_filter([
            'context' => $context,
            'round_id' => $roundId,
            'count' => count($studentIds),
            // bei Einzelzugriffen die ID des Kindes, bei Listen nur die Anzahl
            'student_id' => count($studentIds) === 1 ? $studentIds[0] : null,
        ], fn (mixed $value): bool => $value !== null));
    }
}
