<?php

namespace App\Transition;

use App\Models\TransitionScope;
use App\Models\TransitionScopeClass;
use App\Models\TransitionScopeMunicipality;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Ganzer Stand eines Übertritts für EduKSX-Ident nach dem Schema `spec/v2/transition-report` (EduKSX-Architektur IA11, #510 Paket 3).
 * Feste Positivliste: nur zufällige Kennungen, Schuljahr, Zustand und Nummer, nie Namen, Bezeichnungen, interne IDs, Anzahl Kinder oder
 * Zeitpunkte (UT2, Auflage 1509). Ein neues Feld braucht zuerst eine Änderung im Konzept.
 */
final class TransitionReport
{
    /**
     * Unter Sperre gelesen, damit Nummer und Kennungen zum selben Stand gehören. Die Kennungen sind sortiert: Derselbe Stand ergibt immer
     * denselben Inhalt, und die Reihenfolge verrät nicht, wann eine Klasse dazukam. Mit echten Daten und für Übertritte, die nicht gemeldet
     * werden, entsteht kein Stand (1510, 1524).
     *
     * @return array{transition_id: string, organization_id: string, school_year: int, state: string, sequence: int, sending_organizations: list<string>, classes: list<string>, single_cases: list<string>}
     */
    public static function build(string $scopeId): array
    {
        if (! TransitionReporting::mayLeave()) {
            throw new LogicException('Mit echten Daten ist die Meldung des Übertritts gesperrt.');
        }

        return DB::transaction(function () use ($scopeId): array {
            $scope = TransitionScope::query()->whereKey($scopeId)->lockForUpdate()->firstOrFail();
            if ($scope->reporting_since === null) {
                throw new LogicException('Dieser Übertritt wird nicht gemeldet.');
            }

            return [
                'transition_id' => $scope->reference,
                'organization_id' => $scope->organization_id,
                'school_year' => $scope->school_year_start,
                'state' => $scope->state,
                'sequence' => $scope->sequence,
                'sending_organizations' => self::references(TransitionScopeMunicipality::query()->where('transition_scope_id', $scope->id)->pluck('reference')->all()),
                'classes' => self::references(TransitionScopeClass::query()->where('transition_scope_id', $scope->id)->pluck('reference')->all()),
                // Fall C folgt mit Paket 8 (UT7)
                'single_cases' => [],
            ];
        });
    }

    /**
     * @param  array<array-key, mixed>  $references
     * @return list<string>
     */
    private static function references(array $references): array
    {
        $references = array_map(fn (mixed $reference): string => (string) $reference, array_values($references));
        sort($references, SORT_STRING);

        return $references;
    }
}
