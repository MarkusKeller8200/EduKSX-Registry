<?php

namespace App\Signature;

use App\Models\SignatureRequest;
use App\Transition\Form\FormPdf;

/**
 * Unterschriftsfelder je Rolle (#16): Die Connectors-API nimmt je Person genau eine Position. registry gibt jeder
 * Person das erste passende Feld aus FormPdf::FORM_SIGNATURES bzw. SPECIAL_NEEDS_SIGNATURES. Teilen sich mehrere
 * Personen ein Feld (zwei Erziehungsberechtigte), wird es in der Breite gleichmässig aufgeteilt.
 * ZU PRÜFEN (Connectors Z3): Einheit und Nullpunkt der Positionen bei Deepsign; Umrechnung im Treiber.
 */
final class SignatureFields
{
    /** Rolle → Felder in der Reihenfolge der Wahl. */
    private const ROLE_FIELDS = [
        SignatureRequest::KIND_FORM => [
            'teacher' => ['teacher_ze1', 'teacher_conversation', 'teacher_ze2'],
            'guardian' => ['parents_conversation', 'parents_ze2'],
            'secondary_teacher' => ['secondary_teacher_ze2'],
            'school_head' => ['school_head_ze2'],
        ],
        SignatureRequest::KIND_SPECIAL_NEEDS => [
            'teacher' => ['teacher_special_needs', 'teacher_remarks'],
            'guardian' => ['parents_completeness', 'parents_records_access'],
        ],
    ];

    /** Erstes passendes Feld für eine Rolle; null = Rolle unterschreibt dieses Dokument nicht. */
    public static function field(string $kind, string $role, bool $withSecondStage = false): ?string
    {
        $available = self::available($kind, $withSecondStage);
        foreach (self::ROLE_FIELDS[$kind][$role] ?? [] as $field) {
            if (isset($available[$field])) {
                return $field;
            }
        }

        return null;
    }

    /**
     * Positionen in Millimetern für die Felder der Unterzeichnenden (gleiche Reihenfolge wie $fields).
     *
     * @param  array<int, string>  $fields
     * @return list<SignaturePosition>
     */
    public static function positions(string $kind, array $fields, bool $withSecondStage = false): array
    {
        $available = self::available($kind, $withSecondStage);
        $counts = array_count_values($fields);
        $seen = [];
        $positions = [];
        foreach ($fields as $field) {
            $box = $available[$field];
            $share = $counts[$field];
            $index = $seen[$field] = ($seen[$field] ?? -1) + 1;
            $width = $box['width'] / $share;
            $positions[] = new SignaturePosition($box['page'], $box['x'] + $index * $width, $box['y'], $width, $box['height']);
        }

        return $positions;
    }

    /** @return array<string, array{label: string, page: int, x: int, y: int, width: int, height: int, stage?: int}> */
    private static function available(string $kind, bool $withSecondStage): array
    {
        return $kind === SignatureRequest::KIND_SPECIAL_NEEDS
            ? FormPdf::SPECIAL_NEEDS_SIGNATURES
            : FormPdf::formSignatures($withSecondStage);
    }
}
