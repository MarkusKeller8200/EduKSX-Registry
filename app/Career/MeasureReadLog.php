<?php

namespace App\Career;

use App\Support\Organization;
use EduKSX\Core\Security\SecurityLog;

/**
 * Lese- und Schreibprotokoll der sonderpädagogischen Massnahmen in der Schullaufbahn (#83, DB B11, Auflage 221): jede
 * Anzeige mit Recht – auch ohne Einträge – und jede Änderung. Nur IDs und Anzahl, nie Inhalte.
 */
final class MeasureReadLog
{
    /** @param  'detail'|'subject_access'  $context  subject_access: Auskunft nach § 20 IDG (#23) */
    public static function read(string $learnerId, int $count, string $context = 'detail'): string
    {
        return SecurityLog::record('career_measures.read', Organization::id(), [
            'context' => $context, 'learner_id' => $learnerId, 'count' => $count,
        ]);
    }

    public static function written(string $action, string $learnerId, string $measureId): string
    {
        if (! in_array($action, ['created', 'updated', 'deleted'], true)) {
            throw new \InvalidArgumentException("Unbekannte Aktion «{$action}».");
        }

        return SecurityLog::record('career_measures.'.$action, Organization::id(), [
            'learner_id' => $learnerId, 'measure_id' => $measureId,
        ]);
    }
}
