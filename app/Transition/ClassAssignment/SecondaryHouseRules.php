<?php

namespace App\Transition\ClassAssignment;

use App\Models\SecondaryHouseRule;
use App\Models\SecondarySchoolHouse;
use App\Models\SendingSchool;
use App\Models\TransitionClass;
use App\Models\TransitionRound;
use App\Support\Organization;
use App\Transition\RoundLock;
use Closure;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Regel «Primarschulhaus → Sek-Schulhaus» je Einschulung (#223, Kontrollpunkt 1.5, Auflagen 708–711).
 *
 * - Optional: ohne Regel ändert sich nichts. Eine Regel je Primarschulhaus und Einschulung.
 * - Nur Vorschlag beim Einteilen von Kindern ohne Einteilung; gespeichert wird nur, was die Verwaltung wählt (709).
 * - Nur aktive Sek-Schulhäuser wählbar; eine Regel auf ein später archiviertes Schulhaus schlägt nichts mehr vor.
 * - Abgeschlossene Einschulung: nur lesen. Protokoll nur mit IDs, je Primarschulhaus altes und neues
 *   Schulhaus (Auflagen 711, 1556).
 */
final class SecondaryHouseRules
{
    /** @return Collection<int, SendingSchool> Primarschulhäuser mit Klassen in der Einschulung, nach Gemeinde und Name */
    public static function schools(TransitionRound $round): Collection
    {
        return SendingSchool::query()->with('municipality')
            ->whereIn('id', TransitionClass::query()->where('transition_round_id', $round->id)->select('sending_school_id'))
            ->get()->sortBy(fn (SendingSchool $s): string => mb_strtolower($s->municipality->name.'|'.$s->name))->values();
    }

    /** @return array<string, string> Primarschulhaus-ID → Sek-Schulhaus-ID */
    public static function map(TransitionRound $round): array
    {
        /** @var array<string, string> */
        return SecondaryHouseRule::query()->where('transition_round_id', $round->id)
            ->pluck('secondary_school_house_id', 'sending_school_id')->all();
    }

    /** @return array<string, string> wie map(), nur Regeln auf aktive Sek-Schulhäuser (für Vorschläge) */
    public static function activeMap(TransitionRound $round): array
    {
        $active = SecondarySchoolHouse::query()->active()->pluck('id')->flip();

        return array_filter(self::map($round), fn (string $house): bool => $active->has($house));
    }

    /**
     * Vorgeschlagenes Sek-Schulhaus je Primarschulhaus (#709): Mit nur einem aktiven Schulhaus immer dieses, auch ohne
     * Regel und ohne Primarklasse; sonst nach der Regel. Nur Vorschlag, nie gespeichert (Auflage 709).
     *
     * @return Closure(string|null): (string|null)
     */
    public static function suggester(TransitionRound $round): Closure
    {
        $active = SecondarySchoolHouse::query()->active()->limit(2)->pluck('id');
        if ($active->count() === 1) {
            $only = (string) $active->first();

            return fn (?string $school): string => $only;
        }
        $rules = self::activeMap($round);

        return fn (?string $school): ?string => $school === null ? null : ($rules[$school] ?? null);
    }

    /** Letzte andere Einschulung mit Regeln (früheres Schuljahr bzw. früher angelegt), zum Übernehmen (#709). */
    public static function previousRound(TransitionRound $round): ?TransitionRound
    {
        return TransitionRound::query()->whereKeyNot($round->id)
            ->whereIn('id', SecondaryHouseRule::query()->select('transition_round_id'))
            ->where(fn (Builder $q) => $q->where('school_year_start', '<', $round->school_year_start)
                ->orWhere(fn (Builder $q) => $q->where('school_year_start', $round->school_year_start)->where('created_at', '<', $round->created_at)))
            ->orderByDesc('school_year_start')->orderByDesc('created_at')->first();
    }

    /**
     * Regeln ersetzen; leere Werte entfernen die Regel.
     *
     * @param  array<string, string|null>  $rules  Primarschulhaus-ID → Sek-Schulhaus-ID oder null
     *
     * @throws ValidationException unbekanntes Schulhaus oder Einschulung abgeschlossen
     */
    public function save(TransitionRound $round, array $rules): int
    {
        RoundLock::assertWritable($round, 'rules');
        $schools = self::schools($round)->pluck('id')->flip();
        $houses = SecondarySchoolHouse::query()->active()->pluck('id')->flip();
        $current = self::map($round);
        foreach ($rules as $school => $house) {
            if (! $schools->has($school)) {
                throw ValidationException::withMessages(['rules' => 'Dieses Primarschulhaus gehört nicht zur Einschulung.']);
            }
            // unverändert auf ein inzwischen archiviertes Schulhaus: bleibt stehen
            if ($house !== null && $house !== '' && ! $houses->has($house) && ($current[$school] ?? null) !== $house) {
                throw ValidationException::withMessages(['rules' => 'Bitte nur aktive Schulhäuser der Sekundarschule wählen.']);
            }
        }
        $changes = [];
        DB::transaction(function () use ($round, $rules, &$changes): void {
            // unter Sperre lesen: sonst stünde bei gleichzeitigem Speichern ein falscher bisheriger Stand im Protokoll (Auflage 1556)
            TransitionRound::query()->whereKey($round->id)->lockForUpdate()->firstOrFail();
            $current = self::map($round);
            foreach ($rules as $school => $house) {
                $house = $house === '' ? null : $house;
                if (($current[$school] ?? null) === $house) {
                    continue;
                }
                $changes[] = ['school_id' => $school, 'from' => $current[$school] ?? null, 'to' => $house];
                $rule = SecondaryHouseRule::query()->where('transition_round_id', $round->id)->where('sending_school_id', $school)->first();
                if ($house === null) {
                    $rule?->delete();

                    continue;
                }
                $rule ??= (new SecondaryHouseRule)->forceFill(['transition_round_id' => $round->id, 'sending_school_id' => $school]);
                $rule->forceFill(['secondary_school_house_id' => $house])->save();
            }
            if ($changes !== []) {
                ClassAssignmentVariants::releaseMoved($round);
            }
        });
        SecurityLog::record('class_assignment.house_rules_changed', Organization::id(), ['round_id' => $round->id, 'count' => count($changes), 'changes' => $changes]);

        return count($changes);
    }
}
