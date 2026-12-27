<?php

namespace App\Transition\Provisional;

use App\Models\PlacementDecision;
use App\Models\ProvisionalPlacement;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Support\Organization;
use App\Transition\Deadline;
use App\Transition\Parents\Info\ClassParentInfos;
use App\Transition\RoundLock;
use App\Transition\SchoolModel;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Provisorische Zuteilung der Klassenlehrperson (#288, Paket L2, Auflagen 1100–1105):
 *
 * - Je Kind ein Vorschlag (Abteilung, Stufe je Niveaufach) aus dem Sek-Modell der Einschulung; nur die KLP der eigenen
 *   Klasse liest und schreibt ihn (BOLA im Controller, Auflage 1102).
 * - Keine Rechtswirkung: im Schritt ZE1 nur als Angebot «In den ZE1 übernehmen»; ein ZE1 entsteht erst, wenn die KLP
 *   übernimmt und speichert (Auflage 1104). Sobald der ZE1 mit Abteilung gespeichert ist, wird der Vorschlag gelöscht
 *   (PlacementDecision::saved, Auflage 1103), ebenso bei «nicht eintretend», beim Abschluss der Einschulung und mit
 *   K2 im Lösch-Job (TransitionDataEraser).
 * - Bearbeitbar nur, solange das Formular offen, die Frist nicht abgelaufen, die Einschulung nicht abgeschlossen und der
 *   ZE1 ohne Abteilung ist; wechselt das Kind die Klasse, wird der Vorschlag gelöscht (TransitionStudent::booted).
 */
final class ProvisionalPlacements
{
    /** Darf die KLP den Vorschlag (noch) ändern? */
    public static function editable(TransitionStudent $student, ?PlacementDecision $first): bool
    {
        return $student->not_entering_at === null
            && $student->form?->submitted_at === null
            && ! $student->round->isClosed()
            && ! Deadline::passed(Deadline::forStudent($student))
            && $first?->division === null;
    }

    /**
     * Vorschlag speichern; leere Werte löschen die Zeile (Rückgabe null).
     *
     * @param  array<string, string|null>  $levels
     *
     * @throws ValidationException
     */
    public function save(TransitionStudent $student, ?string $division, array $levels, int $lockVersion): ?ProvisionalPlacement
    {
        $model = SchoolModel::fromRound($student->round);
        if ($division !== null && ! in_array($division, $model->divisionValues(), true)) {
            throw ValidationException::withMessages(['division' => 'Diese Abteilung führt die Schule nicht.']);
        }
        $clean = [];
        foreach ($levels as $subject => $level) {
            if ($level === null || $level === '') {
                continue;
            }
            if (! in_array($subject, $model->subjectValues(), true) || ! in_array($level, $model->levelValues(), true)) {
                throw ValidationException::withMessages(['levels' => 'Diese Stufe führt die Schule nicht.']);
            }
            $clean[$subject] = $level;
        }
        $first = PlacementDecision::query()->where('transition_student_id', $student->id)->where('stage', 1)->first();
        if (! self::editable($student, $first)) {
            throw ValidationException::withMessages(['division' => 'Die Zuteilung lässt sich nicht mehr ändern: Der ZE1 ist erfasst, das Formular abgeschlossen oder die Frist abgelaufen.']);
        }

        $write = fn () => DB::transaction(function () use ($student, $division, $clean, $lockVersion): ?ProvisionalPlacement {
            RoundLock::assertAccessible($student->transition_round_id, 'division');
            $row = ProvisionalPlacement::query()->where('transition_student_id', $student->id)->lockForUpdate()->first();
            if ($row !== null && $row->lock_version !== $lockVersion) {
                throw self::conflict();
            }
            if ($division === null && $clean === []) {
                $row?->delete();

                return null;
            }
            $row ??= new ProvisionalPlacement;
            $row->forceFill([
                'transition_round_id' => $student->transition_round_id,
                'transition_student_id' => $student->id,
                'division' => $division,
                'levels' => $clean === [] ? null : $clean,
            ])->save();

            return $row;
        });
        try {
            $saved = $write();
        } catch (UniqueConstraintViolationException) {
            // gleichzeitig zweimal angelegt: Zeile besteht jetzt
            throw self::conflict();
        }
        // ohne Inhalt (Auflage 1101)
        SecurityLog::record('provisional_placement.saved', Organization::id(), ['student_id' => $student->id]);

        return $saved;
    }

    private static function conflict(): ValidationException
    {
        return ValidationException::withMessages(['lock_version' => 'Die Zuteilung wurde inzwischen geändert. Bitte die Seite neu laden.']);
    }

    /** Vorschlag eines Kindes löschen (ZE1 gespeichert, «nicht eintretend», Lösch-Job); Anzahl. */
    public static function forgetStudent(TransitionStudent|string $student): int
    {
        $id = $student instanceof TransitionStudent ? $student->id : $student;
        $count = 0;
        foreach (ProvisionalPlacement::query()->where('transition_student_id', $id)->get() as $row) {
            $row->delete();
            $count++;
        }

        return $count;
    }

    /** Vorschläge einer Einschulung löschen (Abschluss); Anzahl. */
    public static function forgetRound(TransitionRound $round): int
    {
        $count = 0;
        foreach (ProvisionalPlacement::query()->where('transition_round_id', $round->id)->get() as $row) {
            $row->delete();
            $count++;
        }

        return $count;
    }

    /**
     * Provisorische Zuteilung für die Eltern (#294 L8, Entscheid F1, Auflagen 1110–1112): nur mit Elternzugang,
     * Systemschalter in den Haupteinstellungen UND Freigabe der KLP für die Klasse; nur Abteilung und Stufen, nie
     * nach erfasstem ZE1 mit Abteilung (dann ist der Vorschlag ohnehin gelöscht) und nie für Kinder «nicht eintretend».
     *
     * @return array{division: string, levels: string}|null
     */
    public static function forParents(TransitionStudent $student): ?array
    {
        if ($student->not_entering_at !== null || ! ClassParentInfos::provisionalReleasedFor($student)) {
            return null;
        }
        $first = PlacementDecision::query()->where('transition_student_id', $student->id)->where('stage', 1)->first();
        if ($first?->division !== null) {
            return null;
        }
        /** @var ProvisionalPlacement|null $placement */
        $placement = ProvisionalPlacement::query()->where('transition_student_id', $student->id)->first();
        if ($placement === null || ($placement->division === null && ($placement->levels ?? []) === [])) {
            return null;
        }

        return [
            'division' => (string) $placement->division,
            'levels' => SchoolModel::describe($placement->levels),
        ];
    }
}
