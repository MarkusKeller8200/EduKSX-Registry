<?php

namespace App\Transition;

use App\Career\TransitionTakeover;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Retention\Holds;
use App\Retention\RestrictionHold;
use App\Statistics\StatisticsArchive;
use App\Support\Features;
use App\Support\Organization;
use App\Transition\ClassAssignment\ClassAssignmentVariants;
use App\Transition\ClassAssignment\ClassTeachers;
use App\Transition\Legal\LegalBases;
use App\Transition\Planning\PlanningChecklist;
use App\Transition\Process\RoundSchedule;
use Carbon\CarbonImmutable;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Übertrittsdaten einer Einschulung von Hand löschen, wenn die Schullaufbahn ruht (#363, Auflage 1251): Ohne Übernahme
 * fehlt der Löschvorschlag nach R9. Der Lösch-Job löscht spätestens 3 Monate nach dem Stichtag (`ChildCategory`), der Knopf
 * früher. Vorgeschlagen ab Beginn des Sek-Schuljahrs + 30 Tage, wie nach der Übernahme. Zurückgestellt bleiben Kinder mit
 * Rekurs-Sperre und mit einem Dokument, das beim Signaturdienst noch nicht gelöscht ist (wie Auflagen 91 und 222).
 * Nur bei abgeschlossener Einschulung. Je Kind eine Transaktion mit Zeilensperre, die Sperren werden darin erneut
 * geprüft (wie der Lösch-Job, `StudentCategory::process`); das Sicherheitsereignis entsteht auch bei einem Abbruch.
 * Weil der Knopf früher löscht als der Job, braucht er die Bestätigung, dass die Daten in der Schulverwaltungsanwendung liegen (Auflage 1253, wie 977).
 */
final class RoundDataDeletion
{
    /** Nur bei ruhender Schullaufbahn: sonst gilt der Weg über die Übernahme. */
    public static function offered(): bool
    {
        return ! Features::career();
    }

    public static function proposedOn(TransitionRound $round): Carbon
    {
        return TransitionTakeover::schoolYearBegin($round)->addDays(TransitionTakeover::DELETE_AFTER_DAYS);
    }

    public static function due(TransitionRound $round): bool
    {
        return $round->isClosed() && ! now('Europe/Zurich')->lt(self::proposedOn($round));
    }

    public static function count(TransitionRound $round): int
    {
        return TransitionStudent::query()->where('transition_round_id', $round->id)->count();
    }

    /**
     * Kaskade wie beim Löschvorschlag nach der Übernahme: Formular, Eltern, Rückseite, Entscheide, Unterschriften mit
     * signierten Dokumenten. Dazu die Hinweise je Termin und die Personenangaben der Planung (#571) und die
     * vorgesehenen Klassenlehrpersonen (Auflage 1923) der Einschulung.
     *
     * @return array{deleted: int, deferred: int, failed: int}
     */
    public static function delete(TransitionRound $round): array
    {
        if (! self::offered() || ! self::due($round)) {
            throw new \LogicException('Der Löschvorschlag gilt nicht.');
        }
        $asOf = CarbonImmutable::now();
        $due = self::proposedOn($round);
        // zuerst die Zahlen der Statistik (1629); scheitert das, wird nichts gelöscht: Der Knopf lässt sich wiederholen
        StatisticsArchive::freeze($round);
        $counts = ['deleted' => 0, 'appeal' => 0, 'remote' => 0, 'failed' => 0];
        $restricted = 0;   // nie einzeln nennen: Eine 1 wäre oft ein bestimmtes Kind (#506)
        try {
            $ids = TransitionStudent::query()->where('transition_round_id', $round->id)->orderBy('id')->pluck('id')->all();
            foreach ($ids as $id) {
                try {
                    $result = DB::transaction(function () use ($id, $asOf, $due): ?string {
                        /** @var TransitionStudent|null $student */
                        $student = TransitionStudent::query()->whereKey($id)->lockForUpdate()->first();
                        if ($student === null) {
                            return null;
                        }
                        if (RestrictionHold::pending(RestrictionHold::STUDENTS, $student->id, $asOf, $due)) {
                            return 'restricted';
                        }
                        if (Holds::appealPending($student->id, $asOf)) {
                            return 'appeal';
                        }
                        if (Holds::remotePending($student->id)) {
                            return 'remote';
                        }
                        $student->delete();

                        return 'deleted';
                    });
                    if ($result === 'restricted') {
                        $restricted++;
                    } elseif ($result !== null) {
                        $counts[$result]++;
                    }
                } catch (Throwable) {
                    // nie die Meldung: QueryException enthält Parameter (Auflage 916)
                    $counts['failed']++;
                }
            }
            // Hinweise je Termin (Auflage 1570) sind Arbeitsdaten: sofort leeren, auch wenn Kinder zurückgestellt bleiben
            RoundSchedule::clearNotes($round);
            PlanningChecklist::clearPersons($round);
            LegalBases::clearPersons($round);
            ClassTeachers::clear($round);
            ClassAssignmentVariants::clear($round, RestrictionHold::held(RestrictionHold::STUDENTS, $asOf, $due));
        } finally {
            // nur Zahlen, keine Namen; auch bei einem Abbruch
            SecurityLog::record('transition_students.round_data_deleted', Organization::id(), ['transition_round_id' => $round->id] + $counts);
        }

        return ['deleted' => $counts['deleted'], 'deferred' => $counts['appeal'] + $counts['remote'] + $restricted, 'failed' => $counts['failed']];
    }
}
