<?php

namespace App\Retention\Categories;

use App\Models\PlacementDecision;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Retention\Holds;
use App\Retention\RetentionDates;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * K1 nicht übernommener Kinder (ohne Übernahme in die Schullaufbahn, auch «nicht eintretend»): Kind löschen, C + 6
 * Monate (A3, U59 Variante A, «Vorschlag – Bestätigung Markus vor Echtbetrieb»). Mit dem Kind gehen über den
 * Fremdschlüssel alle abhängigen Zeilen. Zurückgestellt: Kind mit Zuteilungsentscheid (Archivpflicht ZU PRÜFEN, A4,
 * Auflage 904), Rekurs (915), Dokument beim Signaturdienst (903). Übernommene Kinder löscht der Knopf der
 * Schullaufbahn (R9, #81).
 */
final class UnplacedK1Category extends StudentCategory
{
    public function key(): string
    {
        return 'unplaced_k1';
    }

    protected function due(TransitionRound $round): CarbonImmutable
    {
        return RetentionDates::personalDue($round);
    }

    protected function candidates(Builder $query): Builder
    {
        return $query->whereNull('career_transferred_at');
    }

    protected function hold(TransitionStudent $student, CarbonImmutable $asOf): ?string
    {
        if ($student->career_transferred_at !== null) {
            return 'archive';
        }
        if (Holds::appealPending($student->id, $asOf)) {
            return 'appeal';
        }
        if (PlacementDecision::query()->where('transition_student_id', $student->id)->exists()) {
            return 'archive';
        }

        return Holds::remotePending($student->id) ? 'remote' : null;
    }

    protected function erase(TransitionStudent $student, CarbonImmutable $asOf): void
    {
        // Eloquent: Historie «deleted» ohne Werte; Kinder-Tabellen über den Fremdschlüssel (cascade)
        $student->delete();
    }
}
