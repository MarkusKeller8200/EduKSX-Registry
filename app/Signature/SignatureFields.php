<?php

namespace App\Signature;

use App\Models\SignatureRequest;
use App\Transition\Form\FormPdf;

/**
 * Unterschriftsfelder je Rolle (#16): Die Connectors-API nimmt je Person genau eine Position. registry gibt jeder
 * Person das erste passende Feld aus FormPdf::FORM_SIGNATURES bzw. SPECIAL_NEEDS_SIGNATURES. Teilen sich mehrere
 * Personen ein Feld (zwei Erziehungsberechtigte), wird es in der Breite gleichmässig aufgeteilt.
 *
 * Ohne eigenes Formular der Schule (#124, M6, Entscheid A) ist das Dokument «form» der VSA-Zuteilungsentscheid 1 (bei
 * Nichteinigung mit ZE2); die Felder stehen dann in den Layouts ze1/ze2 (FormPdf::placementDecisionSignatures).
 * Lehrperson Sekundarschule und Schulleitung unterschreiben nur auf dem ZE2 (Auflage 337).
 * ZU PRÜFEN (Connectors Z3): Einheit und Nullpunkt der Positionen bei Deepsign; Umrechnung im Treiber.
 */
final class SignatureFields
{
    /** Rolle → Felder in der Reihenfolge der Wahl (Formular der Sekundarschule bzw. Rückseite). */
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

    /** Rolle → Felder auf den VSA-Zuteilungsentscheiden (Dokument «form» ohne Formular der Sekundarschule). */
    private const PLACEMENT_DECISION_ROLE_FIELDS = [
        'teacher' => ['ze1_teacher', 'ze2_teacher'],
        'guardian' => ['ze1_parents', 'ze2_parents'],
        'secondary_teacher' => ['ze2_secondary_teacher'],
        'school_head' => ['ze2_school_head'],
    ];

    /** Erstes passendes Feld für eine Rolle; null = Rolle unterschreibt dieses Dokument nicht. */
    public static function field(string $kind, string $role, bool $withSecondStage = false, bool $schoolForm = true): ?string
    {
        $available = self::available($kind, $withSecondStage, $schoolForm);
        $candidates = $kind === SignatureRequest::KIND_FORM && ! $schoolForm
            ? self::PLACEMENT_DECISION_ROLE_FIELDS[$role] ?? []
            : self::ROLE_FIELDS[$kind][$role] ?? [];
        foreach ($candidates as $field) {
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
    public static function positions(string $kind, array $fields, bool $withSecondStage = false, bool $schoolForm = true): array
    {
        $available = self::available($kind, $withSecondStage, $schoolForm);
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

    /** @return array<string, array{label: string, page: int, x: float|int, y: float|int, width: float|int, height: float|int, stage?: int}> */
    public static function available(string $kind, bool $withSecondStage, bool $schoolForm = true): array
    {
        return match (true) {
            $kind === SignatureRequest::KIND_SPECIAL_NEEDS => FormPdf::SPECIAL_NEEDS_SIGNATURES,
            $schoolForm => FormPdf::formSignatures($withSecondStage),
            default => FormPdf::placementDecisionSignatures($withSecondStage),
        };
    }
}
