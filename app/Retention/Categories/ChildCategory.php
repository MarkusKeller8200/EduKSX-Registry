<?php

namespace App\Retention\Categories;

use App\Models\EscolaTransfer;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Retention\Holds;
use App\Retention\RetentionDates;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Kind mit allen Übertrittsdaten löschen, übernommen oder nicht: C + 3 Monate (Entscheid 26.12.2026, #255, #611,
 * Auflage 1628). Was die Sekundarschule weiter braucht, liegt dann in ihrer Schulverwaltung, Zuteilungsentscheide im
 * Schülerdossier. Über den Fremdschlüssel gehen alle abhängigen Zeilen mit, auch Entscheide, Stufe 3 und
 * Klasseneinteilung. Zurückgestellt: Rekurs (915), Dokument beim Signaturdienst (903).
 */
final class ChildCategory extends StudentCategory
{
    public function key(): string
    {
        return 'child';
    }

    protected function due(TransitionRound $round): CarbonImmutable
    {
        return RetentionDates::personalDue($round);
    }

    protected function candidates(Builder $query): Builder
    {
        return $query;
    }

    protected function hold(TransitionStudent $student, CarbonImmutable $asOf): ?string
    {
        if (Holds::appealPending($student->id, $asOf)) {
            return 'appeal';
        }

        return Holds::remotePending($student->id) ? 'remote' : null;
    }

    protected function erase(TransitionStudent $student, CarbonImmutable $asOf): void
    {
        // Übertragungsprotokoll nennt die Escola-ID; der Fremdschlüssel würde nur den Bezug zum Kind leeren
        EscolaTransfer::query()->where('transition_student_id', $student->id)->get()->each->delete();
        // Eloquent: Historie «deleted» ohne Werte; Kinder-Tabellen über den Fremdschlüssel (cascade)
        $student->delete();
    }
}
