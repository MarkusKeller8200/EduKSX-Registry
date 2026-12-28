<?php

namespace App\Transition\ClassAssignment;

use App\Access\AccountRights;
use App\Models\SecondarySchoolHouse;
use App\Models\SecondarySchoolHouseHead;
use App\Models\User;
use App\Support\Organization;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Schulleitung je Sek-Schulhaus (#221, Kontrollpunkt 1.3, Auflagen 700–703).
 *
 * - Zuordnen nur Konten mit der Rolle school_head, aktiv (Auflage 701); die Liste ersetzt die bisherige Zuordnung.
 * - for(): aktive Schulleitungen eines Schulhauses, nach Name; Konten, die die Rolle inzwischen verloren haben oder
 *   gesperrt sind, zählen nicht (Auflage 702). Grundlage für die Weiterleitung von Anfragen (#229).
 * - Niemand ordnet sich selbst zu, auch nicht mit dem Recht aus einer zweiten Rolle (#439, Auflage 1552).
 * - Protokoll nur mit IDs: Schulhaus, neu und nicht mehr zugeordnete Konten (Auflagen 703, 1556).
 */
final class SecondarySchoolHouseHeads
{
    public const SELF = 'Sie können sich nicht selbst ein Schulhaus zuordnen. Das macht eine andere Person der Administration.';

    public const ARCHIVED = 'Einem archivierten Schulhaus lässt sich keine Schulleitung zuordnen.';

    /** @return Collection<int, User> wählbare Konten: Rolle Schulleitung, nicht gesperrt */
    public static function candidates(): Collection
    {
        return AccountRights::schoolHeads()->get();
    }

    /** @return Collection<int, User> zuständige Schulleitungen des Schulhauses (nur aktive mit Rolle) */
    public static function for(SecondarySchoolHouse $house): Collection
    {
        return AccountRights::schoolHeads()
            ->whereIn('id', SecondarySchoolHouseHead::query()->where('secondary_school_house_id', $house->id)->select('user_id'))->get();
    }

    /**
     * Zuordnung ersetzen.
     *
     * @param  list<string>  $userIds
     *
     * @throws ValidationException eigenes Konto, Konto ohne Rolle Schulleitung oder gesperrt, Schulhaus archiviert
     */
    public function assign(SecondarySchoolHouse $house, array $userIds, User $actor): void
    {
        $userIds = array_values(array_unique($userIds));
        // archiviertes Schulhaus: nur noch entfernen, nicht zuordnen (Review PR #232)
        if ($house->archived_at !== null && $userIds !== []) {
            throw ValidationException::withMessages(['user_ids' => self::ARCHIVED]);
        }
        $valid = self::candidates()->whereIn('id', $userIds)->pluck('id')->all();
        if (count($valid) !== count($userIds)) {
            throw ValidationException::withMessages(['user_ids' => 'Nur aktive Konten mit der Rolle Schulleitung können zugeordnet werden.']);
        }
        $added = $removed = [];
        DB::transaction(function () use ($house, $valid, $actor, &$added, &$removed): void {
            SecondarySchoolHouse::query()->whereKey($house->id)->lockForUpdate()->firstOrFail();
            $existing = SecondarySchoolHouseHead::query()->where('secondary_school_house_id', $house->id)->pluck('user_id')->all();
            $added = array_values(array_diff($valid, $existing));
            $removed = array_values(array_diff($existing, $valid));
            if (in_array($actor->id, $added, true)) {
                throw ValidationException::withMessages(['user_ids' => self::SELF]);
            }
            SecondarySchoolHouseHead::query()->where('secondary_school_house_id', $house->id)->whereIn('user_id', $removed)->delete();
            foreach ($added as $userId) {
                $head = new SecondarySchoolHouseHead;
                $head->forceFill(['secondary_school_house_id' => $house->id, 'user_id' => $userId])->save();
            }
        });
        SecurityLog::record('class_assignment.house_heads_changed', Organization::id(), ['house_id' => $house->id, 'count' => count($valid), 'added' => $added, 'removed' => $removed]);
    }
}
