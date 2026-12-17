<?php

namespace App\Transition;

use App\Career\TransitionTakeover;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Retention\Holds;
use App\Support\Features;
use App\Support\Organization;
use Carbon\CarbonImmutable;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Carbon;

/**
 * Übertrittsdaten einer Einschulung von Hand löschen, wenn die Schullaufbahn ruht (#363, Auflage 1251): Ohne Übernahme
 * fehlt der Löschvorschlag nach R9, und der Lösch-Job stellt Kinder mit Zuteilungsentscheid zurück (Archivpflicht offen,
 * #255). Vorgeschlagen ab Beginn des Sek-Schuljahrs + 30 Tage, wie nach der Übernahme. Zurückgestellt bleiben Kinder mit
 * Rekurs-Sperre und mit einem Dokument, das beim Signaturdienst noch nicht gelöscht ist (wie Auflagen 91 und 222).
 * Die Frist selbst bleibt Vorschlag; entschieden wird sie mit #22 und #255.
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
        return ! now('Europe/Zurich')->lt(self::proposedOn($round));
    }

    public static function count(TransitionRound $round): int
    {
        return TransitionStudent::query()->where('transition_round_id', $round->id)->count();
    }

    /**
     * Kaskade wie beim Löschvorschlag nach der Übernahme: Formular, Eltern, Rückseite, Entscheide, Unterschriften mit
     * signierten Dokumenten.
     *
     * @return array{deleted: int, appeal: int, remote: int}
     */
    public static function delete(TransitionRound $round): array
    {
        if (! self::offered() || ! self::due($round)) {
            throw new \LogicException('Der Löschvorschlag gilt nicht.');
        }
        $asOf = CarbonImmutable::now();
        $counts = ['deleted' => 0, 'appeal' => 0, 'remote' => 0];
        TransitionStudent::query()->where('transition_round_id', $round->id)
            ->lazyById()->each(function (TransitionStudent $student) use (&$counts, $asOf): void {
                if (Holds::appealPending($student->id, $asOf)) {
                    $counts['appeal']++;

                    return;
                }
                if (Holds::remotePending($student->id)) {
                    $counts['remote']++;

                    return;
                }
                $student->delete();
                $counts['deleted']++;
            });
        // nur Zahlen, keine Namen
        SecurityLog::record('transition_students.round_data_deleted', Organization::id(), ['transition_round_id' => $round->id] + $counts);

        return $counts;
    }
}
