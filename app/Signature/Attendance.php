<?php

namespace App\Signature;

use App\Models\PlacementDecision;
use App\Models\TransitionStudent;
use App\Transition\Form\DocumentCodes;

/**
 * Anwesenheit der Eltern je Gespräch (#831, Entscheid U129, Auflagen 2243–2249): Es unterschreibt, wer am Gespräch dabei war.
 *
 * - Gespeichert wird nur bei zwei erfassten Personen und nur die Position (`placement_decisions.guardians_present`), ohne Grund.
 *   Einziger Zweck: festlegen, wessen Unterschrift ein Dokument braucht. Keine Auswertung, kein Export, nicht im Elternzugang.
 * - Unbekannt (leer, Korrespondenzweg, frühere Formulare): Es braucht wie bisher die Unterschriften aller erfassten Personen.
 * - Sagt nichts über die Erziehungsberechtigung und ersetzt nie die Erklärung der Eltern (`parent_consent`).
 */
final class Attendance
{
    /**
     * Positionen der erfassten Personen mit Namen.
     *
     * @return list<int>
     */
    public static function recorded(TransitionStudent $student): array
    {
        return array_values(array_filter([1, 2], fn (int $position): bool => OnsiteSignatures::guardian($student, $position) !== null));
    }

    /**
     * Anwesende eines Gesprächs; null = nicht festgehalten.
     *
     * @return list<int>|null
     */
    public static function present(?PlacementDecision $decision): ?array
    {
        $value = (string) $decision?->guardians_present;

        return $value === '' ? null : array_map(intval(...), explode(',', $value));
    }

    /**
     * Wert für die Datenbank aus der Auswahl des Formulars.
     *
     * @param  array<array-key, mixed>  $positions
     */
    public static function value(array $positions): ?string
    {
        $clean = array_values(array_intersect([1, 2], array_map(intval(...), $positions)));

        return $clean === [] ? null : implode(',', $clean);
    }

    /**
     * Anwesende, die ein Dokument unterschreiben: ZE2 das zweite Gespräch, Formular mit ZE2 beide Gespräche, sonst das erste
     * (auch die Beilage «Fördermassnahmen»). Null, wenn eines der Gespräche unbekannt ist oder nur eine Person erfasst ist.
     *
     * @return list<int>|null
     */
    public static function known(TransitionStudent $student, string $document): ?array
    {
        $recorded = self::recorded($student);
        if (count($recorded) < 2) {
            return null;
        }
        $positions = [];
        foreach (self::stages($student, $document) as $stage) {
            $present = self::present($student->placementDecisions->firstWhere('stage', $stage));
            if ($present === null) {
                return null;
            }
            $positions = [...$positions, ...$present];
        }

        return array_values(array_intersect($recorded, $positions));
    }

    /**
     * Positionen, deren Unterschrift das Dokument braucht; unbekannt = alle erfassten Personen.
     *
     * @return list<int>
     */
    public static function required(TransitionStudent $student, string $document): array
    {
        return self::known($student, $document) ?? self::recorded($student);
    }

    /**
     * Anwesenheit vergessen, wenn eine Person dazukommt, wegfällt oder den Namen wechselt (Auflage 2247): Die Position steht dann
     * vielleicht für jemand anderen. Beim blossen Namenswechsel bleibt ein schon vollständig vor Ort unterschriebenes Dokument, wie es ist.
     */
    public static function forget(string $studentId, bool $keepSigned = false): void
    {
        $decisions = PlacementDecision::query()->where('transition_student_id', $studentId)->whereNotNull('guardians_present')->get();
        if ($decisions->isEmpty()) {
            return;
        }
        $keep = [];
        $student = $keepSigned ? TransitionStudent::query()->with(['form', 'guardians', 'placementDecisions', 'round'])->find($studentId) : null;
        foreach ($student !== null ? array_keys(OnsiteSignatures::documents($student)) : [] as $document) {
            if (OnsiteSignatures::completedAt($student, $document) !== null) {
                $keep = [...$keep, ...self::stages($student, $document)];
            }
        }
        foreach ($decisions as $decision) {
            if (! in_array($decision->stage, $keep, true)) {
                $decision->forceFill(['guardians_present' => null])->save();
            }
        }
    }

    /** @return list<int> Gespräche, auf die sich ein Dokument stützt */
    private static function stages(TransitionStudent $student, string $document): array
    {
        return match (true) {
            $document === DocumentCodes::SECOND_DECISION => [2],
            OnsiteSignatures::withSecondTalk($student, $document) => [1, 2],
            default => [1],
        };
    }
}
