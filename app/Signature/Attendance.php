<?php

namespace App\Signature;

use App\Models\PlacementDecision;
use App\Models\TransitionStudent;
use App\Transition\Form\DocumentCodes;
use App\Transition\Form\ProcessFields;
use App\Transition\Process\TalkWaiver;

/**
 * Anwesenheit der Eltern je Gespräch (#831, Entscheid U129, Auflagen 2243–2249): Es unterschreibt, wer am Gespräch dabei war.
 *
 * - Gespeichert wird nur bei zwei erfassten Personen und nur die Position (`placement_decisions.guardians_present`), ohne Grund.
 *   Einziger Zweck: festlegen, wessen Unterschrift ein Dokument braucht. Keine Auswertung, kein Export, nicht im Elternzugang.
 * - Unbekannt (leer, Korrespondenzweg, frühere Formulare): Es braucht wie bisher die Unterschriften aller erfassten Personen.
 * - Berücksichtigt nur erziehungsberechtigte Personen (#877), sagt nichts über deren Sorgerecht und ersetzt nie die Erklärung der Eltern (`parent_consent`).
 */
final class Attendance
{
    /** Zusatz zur Information der Eltern (Auflage 2248), nur wenn etwas gespeichert ist */
    public const PARENT_INFO = 'Wir halten fest, wer am Gespräch war, nur um die nötigen Unterschriften zu bestimmen.';

    public const NOTE_UNKNOWN = 'Es ist nicht festgehalten, wer am Gespräch dabei war. Darum braucht es die Unterschriften beider Personen.';

    public const NOTE_WAIVED = 'Die Eltern haben auf das Gespräch verzichtet: Es braucht die Unterschriften beider Personen.';

    public const NOTE_CORRESPONDENCE = 'Einigung auf dem Korrespondenzweg: Es braucht die Unterschriften beider Personen.';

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

    /** Hinweis beim Dokument, wenn es bei zwei erfassten Personen beide Unterschriften braucht, weil keine Anwesenheit feststeht. */
    public static function note(TransitionStudent $student, string $document): ?string
    {
        if (count(self::recorded($student)) < 2 || self::known($student, $document) !== null) {
            return null;
        }

        $first = $student->placementDecisions->firstWhere('stage', 1);

        return match (true) {
            ! in_array(1, self::stages($student, $document), true) || ! ProcessFields::withoutTalk($first) => self::NOTE_UNKNOWN,
            TalkWaiver::chosen($first) => self::NOTE_WAIVED,
            default => self::NOTE_CORRESPONDENCE,
        };
    }

    /**
     * Anwesenheit vergessen, wenn eine Person wegfällt, den Namen oder die Berechtigung wechselt (Auflage 2247): Die Position steht dann vielleicht für
     * jemand anderen. Sind alle Dokumente zu diesem Gespräch schon vor Ort vollständig unterschrieben, bleibt es dabei. Eine neue Person
     * braucht das nicht: Gespeichert wird nur bei zwei Personen, und beim Wegfall der früheren ist die Angabe schon gelöscht.
     */
    public static function forget(string $studentId): void
    {
        $decisions = PlacementDecision::query()->where('transition_student_id', $studentId)->whereNotNull('guardians_present')->get();
        if ($decisions->isEmpty()) {
            return;
        }
        $student = TransitionStudent::query()->with(['form', 'guardians', 'placementDecisions', 'round'])->find($studentId);
        $signed = [];
        foreach ($student !== null ? array_keys(OnsiteSignatures::documents($student)) : [] as $document) {
            $complete = OnsiteSignatures::completedAt($student, $document) !== null;
            foreach (self::stages($student, $document) as $stage) {
                $signed[$stage] = ($signed[$stage] ?? true) && $complete;
            }
        }
        foreach ($decisions as $decision) {
            if (! ($signed[$decision->stage] ?? false)) {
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
