<?php

namespace App\Transition\ClassAssignment;

use App\Access\HouseScope;
use App\Models\SecondaryClassAssignment;
use App\Models\SecondarySchoolHouse;
use App\Models\SecondarySchoolHouseHead;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * Lücken der Zuordnung zu einem Schulhaus je Einschulung (#439 R7, R12, Auflage 1555): Solche Kinder sehen alle Schulleitungen. Nur
 * für die Verwaltung, mit Anzahl und Namen der Primarschulhäuser, ohne Namen von Kindern.
 */
final class HouseGaps
{
    /**
     * @param  Collection<int, User>  $heads  Konten mit der Rolle Schulleitung
     * @return array{children: int, schools: list<string>, heads: list<string>, houses: list<string>}|null null = nur ein Schulhaus, keine Beschränkung
     */
    public static function of(TransitionRound $round, Collection $heads): ?array
    {
        if (HouseScope::single()) {
            return null;
        }
        $rules = SecondaryHouseRules::map($round);
        $assigned = SecondarySchoolHouseHead::query()->get(['secondary_school_house_id', 'user_id']);
        // auch Kinder ohne Primarklasse: ohne Einteilung haben sie kein Schulhaus
        $children = TransitionStudent::query()->where('transition_round_id', $round->id)->entering()
            ->whereDoesntHave('classAssignment')
            ->where(fn ($q) => $q->whereNull('transition_class_id')
                ->orWhereHas('transitionClass', fn ($q) => $q->whereNotIn('sending_school_id', array_keys($rules))))
            ->count();
        $schools = [];
        foreach (SecondaryHouseRules::schools($round) as $school) {
            if (! isset($rules[$school->id])) {
                $schools[] = $school->name.', '.$school->municipality->name;
            }
        }
        $names = [];
        foreach ($heads as $user) {
            if (! $assigned->contains('user_id', $user->id)) {
                $names[] = $user->name;
            }
        }
        // Schulhäuser ohne Schulleitung mit Rolle: Ihre Kinder sieht nur die Verwaltung (H2). Archivierte nur, solange in dieser
        // Einschulung noch Kinder oder Regeln auf sie zeigen (Auflage 1555)
        $used = [
            ...SecondaryClassAssignment::query()->where('transition_round_id', $round->id)->distinct()->pluck('secondary_school_house_id')->all(),
            ...array_values($rules),
        ];
        $houses = [];
        foreach (SecondarySchoolHouse::query()->ordered()->get() as $house) {
            $open = $house->archived_at === null || in_array($house->id, $used, true);
            if ($open && $assigned->where('secondary_school_house_id', $house->id)->whereIn('user_id', $heads->modelKeys())->isEmpty()) {
                $houses[] = $house->name.($house->archived_at === null ? '' : ' (archiviert)');
            }
        }

        return ['children' => $children, 'schools' => $schools, 'heads' => $names, 'houses' => $houses];
    }
}
