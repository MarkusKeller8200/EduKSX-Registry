<?php

namespace App\Signature;

use App\Models\FormTemplate;
use App\Models\SignatureRequest;
use App\Transition\Form\DocumentCodes;
use App\Transition\Form\FormPdf;
use App\Transition\Form\FormsV8;

/**
 * Unterschriftsfelder je Rolle (#16): Die Connectors-API nimmt je Person genau eine Position. registry gibt jeder
 * Person das erste passende Feld aus FormPdf::FORM_SIGNATURES bzw. SPECIAL_NEEDS_SIGNATURES. Teilen sich mehrere
 * Personen ein Feld (zwei Erziehungsberechtigte), wird es in der Breite gleichmässig aufgeteilt.
 *
 * Ohne eigenes Formular der Schule (#124, M6, Entscheid A, Entscheid 08.12.2026 14:32) ist das Dokument «form» nur der
 * VSA-Zuteilungsentscheid 1 (Klassenlehrperson und Eltern); bei Nichteinigung folgt der Zuteilungsentscheid 2 als
 * eigenes Dokument «ze2» (Klassenlehrperson, Eltern, Lehrperson Sekundarschule, Schulleitung). Die Felder stehen in den
 * Layouts ze1/ze2 (FormPdf::placementDecisionSignatures). Lehrperson Sekundarschule und Schulleitung unterschreiben nur
 * auf dem ZE2 (Auflage 337).
 * Formulare V8 (#825): ZE1, ZE2 und Fördermassnahmen haben je erziehungsberechtigte Person ein eigenes Feld (Schlüssel mit «_2»
 * für die zweite Person), auf zwei Seiten verteilt (FormsV8::signatures).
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

    /** Rolle → Feld auf den VSA-Zuteilungsentscheiden (ohne Formular der Sekundarschule): ZE1 bzw. ZE2. */
    private const PLACEMENT_DECISION_ROLE_FIELDS = [
        SignatureRequest::KIND_FORM => [
            'teacher' => ['ze1_teacher'],
            'guardian' => ['ze1_parents'],
        ],
        SignatureRequest::KIND_SECOND_DECISION => [
            'teacher' => ['ze2_teacher'],
            'guardian' => ['ze2_parents'],
            'secondary_teacher' => ['ze2_secondary_teacher'],
            'school_head' => ['ze2_school_head'],
        ],
    ];

    /**
     * Erstes passendes Feld für eine Rolle; null = Rolle unterschreibt dieses Dokument nicht. $position: erste oder zweite
     * erziehungsberechtigte Person (nur V8 mit eigenen Feldern).
     */
    public static function field(string $kind, string $role, bool $withSecondStage = false, bool $schoolForm = true, bool $v8 = false, int $position = 1): ?string
    {
        $available = self::available($kind, $withSecondStage, $schoolForm, $v8);
        $candidates = match (true) {
            $kind === SignatureRequest::KIND_SECOND_DECISION,
            $kind === SignatureRequest::KIND_FORM && ! $schoolForm => self::PLACEMENT_DECISION_ROLE_FIELDS[$kind][$role] ?? [],
            default => self::ROLE_FIELDS[$kind][$role] ?? [],
        };
        foreach ($candidates as $field) {
            if ($v8 && $role === 'guardian' && $position > 1 && isset($available[$field.'_'.$position])) {
                return $field.'_'.$position;
            }
            if (isset($available[$field])) {
                return $field;
            }
        }

        return null;
    }

    /**
     * Positionen in Millimetern für die Felder der Unterzeichnenden (gleiche Reihenfolge wie $fields); $template = Fassung des Blatts (#933).
     *
     * @param  array<int, string>  $fields
     * @return list<SignaturePosition>
     */
    public static function positions(string $kind, array $fields, bool $withSecondStage = false, bool $schoolForm = true, bool $v8 = false, ?FormTemplate $template = null): array
    {
        $available = self::available($kind, $withSecondStage, $schoolForm, $v8, $template);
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
    public static function available(string $kind, bool $withSecondStage, bool $schoolForm = true, bool $v8 = false, ?FormTemplate $template = null): array
    {
        if ($v8) {
            return FormsV8::signatures(self::document($kind), $template);
        }

        return match (true) {
            $kind === SignatureRequest::KIND_SPECIAL_NEEDS => FormPdf::SPECIAL_NEEDS_SIGNATURES,
            $kind === SignatureRequest::KIND_SECOND_DECISION => FormPdf::placementDecisionSignatures(2),
            $schoolForm => FormPdf::formSignatures($withSecondStage),
            default => FormPdf::placementDecisionSignatures(1),
        };
    }

    /** Dokument V8 zur Art des Auftrags. */
    public static function document(string $kind): string
    {
        return match ($kind) {
            SignatureRequest::KIND_SPECIAL_NEEDS => DocumentCodes::SPECIAL_NEEDS,
            SignatureRequest::KIND_SECOND_DECISION => DocumentCodes::SECOND_DECISION,
            default => DocumentCodes::FIRST_DECISION,
        };
    }
}
