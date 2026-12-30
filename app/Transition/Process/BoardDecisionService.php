<?php

namespace App\Transition\Process;

use App\Models\PlacementDecision;
use App\Models\TransitionStudent;
use App\Support\Organization;
use EduKSX\Core\Eloquent\StaleModel;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Entscheid der Schulpflege der Sekundarstufe und Rekurs (#66, U29, U38): Stufe 3 in placement_decisions. Nur wenn die
 * Eltern dem ZE2 nicht zugestimmt haben («Schulpflegeentscheid verlangt»), auch nach Abschluss der Einschulung (der
 * Entscheid fällt im Mai/Juni). Ohne Begründung und Akten; ein Anhörungstermin (BoardHearings, U45) wird mit dem
 * Entscheid gelöscht. Gleichzeitige Bearbeitung über lock_version der Zeile (0 = noch keine Zeile). Sicherheitsprotokoll nur mit IDs, nie mit Abteilung, Ergebnis oder Geschäftsnummer.
 */
final class BoardDecisionService
{
    public const ABSENCE_REQUIRED = 'Es ist keine Anhörung festgehalten. Bitte den Grund wählen oder zuerst das Datum der Anhörung eintragen.';

    public const RESPONSIBLE_REQUIRED = 'Bitte wählen, wer die Akten überwiesen hat.';

    public const NOT_ELIGIBLE = 'Ein Entscheid der Schulpflege lässt sich nur erfassen, wenn die Eltern dem Zuteilungsentscheid 2 nicht zugestimmt haben und das Formular abgeschlossen ist.';

    public const STALE = 'Die Angaben wurden inzwischen geändert. Bitte die Seite neu laden und erneut erfassen.';

    /** Stufe 3 eines Kindes, falls erfasst. */
    public static function decision(TransitionStudent $student): ?PlacementDecision
    {
        return $student->placementDecisions->firstWhere('stage', 3);
    }

    public static function exists(TransitionStudent $student): bool
    {
        return PlacementDecision::query()->where('transition_student_id', $student->id)->where('stage', 3)->exists();
    }

    /**
     * Überweisung, Entscheid und Eröffnung (validierte Angaben: referred_on, referral_responsible, decided_on, division, levels,
     * decision_reference, notified_on). Leere Felder werden geleert; ohne Entscheid auch die Anforderungsstufen (#124).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException nicht zulässig oder veralteter Stand
     */
    public function recordBoard(TransitionStudent $student, array $data, int $version): PlacementDecision
    {
        $purged = null;
        $decision = $this->write($student, $version, function (PlacementDecision $decision) use ($data, $student, &$purged): void {
            if ($data['decided_on'] === null && $decision->appeal_filed_on !== null) {
                throw ValidationException::withMessages(['decided_on' => 'Es ist ein Rekurs erfasst. Bitte zuerst den Rekurs entfernen.']);
            }
            if ($data['decided_on'] !== null && $decision->appeal_filed_on !== null && $data['decided_on'] > $decision->appeal_filed_on->toDateString()) {
                throw ValidationException::withMessages(['decided_on' => 'Der Entscheid liegt vor dem Rekurseingang.']);
            }
            $responsible = $data['referral_responsible'] ?? $decision->referral_responsible;
            // Überweisungen von vor #829 bleiben ohne diese Angabe bearbeitbar
            if ($responsible === null && $decision->referred_on === null) {
                throw ValidationException::withMessages(['referral_responsible' => self::RESPONSIBLE_REQUIRED]);
            }
            $held = $decision->hearing_held_on?->toDateString();
            if ($held !== null && $data['referred_on'] > $held) {
                throw ValidationException::withMessages(['referred_on' => 'Die Überweisung liegt vor der Anhörung.']);
            }
            if ($held !== null && $data['decided_on'] !== null && $data['decided_on'] < $held) {
                throw ValidationException::withMessages(['decided_on' => 'Der Entscheid liegt nach der Anhörung.']);
            }
            $absence = array_key_exists('hearing_absence', $data) ? $data['hearing_absence'] : $decision->hearing_absence;
            // Entscheid ohne festgehaltene Anhörung nur mit Grund (#830). Früher erfasste Entscheide bleiben bearbeitbar.
            $earlier = $decision->decided_on !== null && $decision->hearing_absence === null && $decision->decided_on->toDateString() === $data['decided_on'];
            if ($data['decided_on'] !== null && $held === null && $absence === null && ! $earlier) {
                throw ValidationException::withMessages(['hearing_absence' => self::ABSENCE_REQUIRED]);
            }
            $decision->forceFill([
                'referred_on' => $data['referred_on'],
                'referral_responsible' => $responsible,
                'decided_on' => $data['decided_on'],
                'division' => $data['division'],
                'levels' => $data['decided_on'] !== null && ($data['levels'] ?? []) !== [] ? $data['levels'] : null,
                'decision_reference' => $data['decision_reference'],
                'notified_on' => $data['notified_on'],
                'hearing_absence' => $data['decided_on'] !== null && $held === null ? $absence : null,
            ]);
            if ($decision->isDirty(['referred_on', 'referral_responsible'])) {
                // Nachweis (#829): Datum der Überweisung und Tag der Erfassung bleiben unterscheidbar
                $decision->forceFill(['referral_recorded_at' => now()]);
            }
            if ($data['decided_on'] !== null) {
                // Löschfrist Anhörungstermin (#203, Auflage 637): gelöscht, sobald der Entscheid erfasst ist
                $purged = BoardHearings::purgeDecided($student);
            }
        });
        SecurityLog::record('placement.board_recorded', Organization::id(), [
            'student_id' => $student->id,
            'round_id' => $student->transition_round_id,
            'decision_id' => $decision->id,
        ]);
        if ($purged !== null) {
            BoardHearings::logDecided($purged, $student);
        }

        return $decision;
    }

    /**
     * Durchgeführte Anhörung mit dem Datum festhalten oder zurücknehmen (#706, U92), ohne Inhalt. Auch nach dem Entscheid
     * möglich; der geplante Termin bleibt bis zum Entscheid bestehen (Auflage 637). Ist der Entscheid erfasst, braucht es statt des
     * Datums einen Grund (#830).
     *
     * @throws ValidationException nicht zulässig oder veralteter Stand
     */
    public function recordHearing(TransitionStudent $student, ?string $heldOn, int $version, ?HearingAbsence $absence = null): PlacementDecision
    {
        $decision = $this->write($student, $version, function (PlacementDecision $decision) use ($heldOn, $absence): void {
            if ($decision->referred_on === null) {
                throw ValidationException::withMessages(['held_on' => 'Bitte zuerst die Überweisung an die Schulpflege erfassen.']);
            }
            if ($heldOn !== null && $heldOn < $decision->referred_on->toDateString()) {
                throw ValidationException::withMessages(['held_on' => 'Die Anhörung liegt nach der Überweisung.']);
            }
            if ($heldOn !== null && $decision->decided_on !== null && $heldOn > $decision->decided_on->toDateString()) {
                throw ValidationException::withMessages(['held_on' => 'Die Anhörung liegt vor dem Entscheid.']);
            }
            if ($heldOn === null && $decision->decided_on !== null && $absence === null) {
                throw ValidationException::withMessages(['hearing_absence' => self::ABSENCE_REQUIRED]);
            }
            $decision->forceFill([
                'hearing_held_on' => $heldOn,
                'hearing_absence' => $heldOn === null && $decision->decided_on !== null ? $absence?->value : null,
            ]);
        });
        SecurityLog::record('placement.hearing_recorded', Organization::id(), [
            'student_id' => $student->id,
            'round_id' => $student->transition_round_id,
            'decision_id' => $decision->id,
        ]);

        return $decision;
    }

    /**
     * Rekurs (validierte Angaben: appeal_filed_on, appeal_decided_on, appeal_outcome, appeal_division, appeal_levels,
     * appeal_reference). Verlangt einen erfassten Entscheid der Schulpflege; neue Abteilung und Stufen nur bei
     * «geändert», dann mit einer anderen Abteilung oder mindestens einer anderen Stufe als die Schulpflege (#124).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException nicht zulässig oder veralteter Stand
     */
    public function recordAppeal(TransitionStudent $student, array $data, int $version): PlacementDecision
    {
        $decision = $this->write($student, $version, function (PlacementDecision $decision) use ($data): void {
            $filed = $data['appeal_filed_on'] !== null;
            if ($filed && $decision->decided_on === null) {
                throw ValidationException::withMessages(['appeal_filed_on' => 'Ein Rekurs lässt sich erst nach dem Entscheid der Schulpflege erfassen.']);
            }
            if ($filed && $data['appeal_filed_on'] < $decision->decided_on->toDateString()) {
                throw ValidationException::withMessages(['appeal_filed_on' => 'Der Rekurseingang liegt nach dem Entscheid der Schulpflege.']);
            }
            $outcome = $data['appeal_outcome'] !== null ? AppealOutcome::from((string) $data['appeal_outcome']) : null;
            $levels = ($data['appeal_levels'] ?? []) !== [] ? $data['appeal_levels'] : null;
            if ($outcome === AppealOutcome::Changed && $levels !== null && ($decision->levels ?? []) === []) {
                // Entscheid der Schulpflege vor #124 ohne Stufen: ohne Vergleichswert keine «Änderung» feststellbar
                throw ValidationException::withMessages(['appeal_outcome' => 'Beim Entscheid der Schulpflege fehlen die Anforderungsstufen. Bitte zuerst dort die Stufen erfassen.']);
            }
            if ($outcome === AppealOutcome::Changed && $data['appeal_division'] === $decision->division && self::sameLevels($levels, $decision->levels)) {
                throw ValidationException::withMessages(['appeal_division' => $levels === null
                    ? 'Bei «Zuteilung geändert» bitte eine andere Abteilung als die der Schulpflege wählen.'
                    : 'Bei «Zuteilung geändert» bitte eine andere Abteilung oder mindestens eine andere Anforderungsstufe als die der Schulpflege wählen.']);
            }
            $decision->forceFill([
                'appeal_filed_on' => $data['appeal_filed_on'],
                'appeal_decided_on' => $data['appeal_decided_on'],
                'appeal_outcome' => $outcome?->value,
                'appeal_division' => $outcome === AppealOutcome::Changed ? $data['appeal_division'] : null,
                'appeal_levels' => $outcome === AppealOutcome::Changed ? $levels : null,
                'appeal_reference' => $data['appeal_reference'],
            ]);
        });
        SecurityLog::record('placement.appeal_recorded', Organization::id(), [
            'student_id' => $student->id,
            'round_id' => $student->transition_round_id,
            'decision_id' => $decision->id,
        ]);

        return $decision;
    }

    /**
     * Gleiche Stufen je Fach, unabhängig von der Reihenfolge.
     *
     * @param  array<array-key, mixed>|null  $a
     * @param  array<array-key, mixed>|null  $b
     */
    private static function sameLevels(?array $a, ?array $b): bool
    {
        $a ??= [];
        $b ??= [];
        ksort($a);
        ksort($b);

        return $a === $b;
    }

    /**
     * Gemeinsamer Ablauf: Zulässigkeit am aktuellen Stand prüfen, Zeile sperren, Stand vergleichen, schreiben.
     *
     * @param  \Closure(PlacementDecision): void  $change
     */
    private function write(TransitionStudent $student, int $version, \Closure $change): PlacementDecision
    {
        try {
            return DB::transaction(function () use ($student, $version, $change): PlacementDecision {
                $student->refresh()->load(['form', 'placementDecisions']);
                if (! StudentStage::of($student, true)->needsBoard()) {
                    throw ValidationException::withMessages(['board' => self::NOT_ELIGIBLE]);
                }
                $decision = PlacementDecision::query()->where('transition_student_id', $student->id)->where('stage', 3)->lockForUpdate()->first();
                if ($decision === null) {
                    if ($version !== 0) {
                        throw ValidationException::withMessages(['lock_version' => self::STALE]);
                    }
                    $decision = new PlacementDecision;
                    // Stand 1 beim Anlegen: 0 heisst «noch keine Zeile», ein zweites Fenster mit 0 verliert
                    $decision->forceFill(['transition_student_id' => $student->id, 'stage' => 3, 'status' => 'submitted', 'lock_version' => 1]);
                } else {
                    $decision->assertLockVersion($version);
                }
                $change($decision);
                $decision->save();

                return $decision;
            });
        } catch (StaleModel|UniqueConstraintViolationException) {
            // gleichzeitig geändert bzw. gleichzeitig angelegt (zweites Fenster): Meldung statt Fehler 500
            throw ValidationException::withMessages(['lock_version' => self::STALE]);
        }
    }
}
