<?php

namespace App\Transition;

use App\Models\MunicipalityDelivery;
use App\Models\TransitionClass;
use App\Models\TransitionRound;
use App\Models\TransitionScope;
use App\Models\TransitionScopeClass;
use App\Models\TransitionScopeMunicipality;
use App\Transition\Access\TransitionAccesses;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Stand eines Übertritts für EduKSX-Ident (#510, KONZEPT-IDENT UT2, UT3, UT8): nur zufällige Kennungen, Zustand und eine fortlaufende
 * Nummer, die mit jeder Änderung in derselben Transaktion steigt. «Abgeschlossen» ist endgültig, auch wenn die Schule die Einschulung für
 * Korrekturen wieder öffnet. Was davon gemeldet wird, regelt TransitionReporting.
 */
final class TransitionScopes
{
    /** Ein neuer Stand geht sofort hinaus; frühere Fehlversuche zählen nicht. */
    private const FRESH = ['attempts' => 0, 'next_attempt_at' => null, 'last_error' => null];

    /** Beim Eröffnen, in der Transaktion der Einschulung. */
    public static function open(TransitionRound $round): TransitionScope
    {
        $scope = new TransitionScope;
        $scope->forceFill([
            'transition_round_id' => $round->id,
            'reference' => self::reference(),
            'school_year_start' => $round->school_year_start,
            'state' => TransitionScope::OPEN,
            'sequence' => 1,
        ])->save();
        self::align($scope, $round->id);

        return $scope;
    }

    /**
     * Klassen und Gemeinden abgleichen; bei einer Änderung steigt die Nummer. Ohne Übertritt (vor dieser Funktion eröffnet) und nach dem
     * Abschluss ändert sich nichts. `$removed`: Eine Zeile ist schon mit der gelöschten Klasse weggefallen.
     */
    public static function sync(string $roundId, bool $removed = false): void
    {
        DB::transaction(function () use ($roundId, $removed): void {
            $scope = self::locked($roundId);
            if ($scope === null || $scope->state === TransitionScope::CLOSED) {
                return;
            }
            if (self::align($scope, $roundId) || $removed) {
                $scope->forceFill(['sequence' => $scope->sequence + 1] + self::FRESH)->save();
            }
        });
    }

    /**
     * Beim Abschluss, in der Transaktion der Einschulung. Ein zweiter Abschluss nach dem Wiederöffnen ändert nichts, der erste zählt für die
     * Fristen. Die Kennungen der Gemeinden und Klassen verlieren damit ihre Zuordnung; nur wenn Ident den Übertritt schon kennen kann, bleiben sie
     * als letzter Stand, bis der Abschluss bestätigt ist (Auflage 1512).
     */
    public static function close(TransitionRound $round): void
    {
        $scope = TransitionScope::query()->where('transition_round_id', $round->id)->first();
        if ($scope !== null) {
            self::closeScope($scope);
        }
    }

    public static function closeScope(TransitionScope $scope): void
    {
        DB::transaction(function () use ($scope): void {
            $locked = TransitionScope::query()->whereKey($scope->id)->lockForUpdate()->first();
            if ($locked !== null && $locked->state === TransitionScope::OPEN) {
                self::finish($locked);
            }
        });
    }

    private static function finish(TransitionScope $scope): void
    {
        $scope->forceFill([
            'state' => TransitionScope::CLOSED, 'closed_at' => now(), 'sequence' => $scope->sequence + 1,
            'final_report' => $scope->reported_at !== null ? TransitionReporting::references($scope) : null,
        ] + self::FRESH)->save();
        // einzeln, damit jedes Ende eines Zugangs über Ident im Protokoll steht (Auflage 1541)
        TransitionScopeClass::query()->where('transition_scope_id', $scope->id)->get()->each(function (TransitionScopeClass $row): void {
            TransitionAccesses::classEnded($row, TransitionAccesses::CLOSED);
            $row->delete();
        });
        TransitionScopeMunicipality::query()->where('transition_scope_id', $scope->id)->get()->each(function (TransitionScopeMunicipality $row): void {
            TransitionAccesses::municipalityEnded($row, TransitionAccesses::CLOSED);
            $row->delete();
        });
    }

    /** Klasse wird gelöscht: zuerst der Übertritt, dann ihre Zugänge, wie beim Abschluss. Die Nummer steigt danach mit {@see sync()}. */
    public static function classDeleting(TransitionClass $class): void
    {
        DB::transaction(function () use ($class): void {
            self::locked($class->transition_round_id);
            TransitionScopeClass::query()->where('transition_class_id', $class->id)->get()
                ->each(fn (TransitionScopeClass $row) => TransitionAccesses::classEnded($row, TransitionAccesses::REMOVED));
        });
    }

    private static function locked(string $roundId): ?TransitionScope
    {
        return TransitionScope::query()->where('transition_round_id', $roundId)->lockForUpdate()->first();
    }

    private static function align(TransitionScope $scope, string $roundId): bool
    {
        /** @var array<string, string> $classes Klasse → Gemeinde */
        $classes = TransitionClass::query()->where('transition_round_id', $roundId)->pluck('sending_municipality_id', 'id')->all();
        $municipalities = MunicipalityDelivery::query()->where('transition_round_id', $roundId)->pluck('sending_municipality_id')
            ->merge(array_values($classes))->unique()->values()->all();
        $changed = false;

        $known = TransitionScopeClass::query()->where('transition_scope_id', $scope->id)->get();
        foreach ($known as $row) {
            if (($classes[$row->transition_class_id] ?? null) === $row->sending_municipality_id) {
                unset($classes[$row->transition_class_id]);
            } else {
                // weg oder in einer anderen Gemeinde: Die alte Kennung gilt nie wieder
                TransitionAccesses::classEnded($row, TransitionAccesses::REMOVED);
                $row->delete();
                $changed = true;
            }
        }
        foreach ($classes as $classId => $municipalityId) {
            (new TransitionScopeClass)->forceFill([
                'transition_scope_id' => $scope->id, 'transition_class_id' => $classId,
                'sending_municipality_id' => $municipalityId, 'reference' => self::reference(),
            ])->save();
            $changed = true;
        }

        $known = TransitionScopeMunicipality::query()->where('transition_scope_id', $scope->id)->get();
        foreach ($known->whereNotIn('sending_municipality_id', $municipalities) as $row) {
            TransitionAccesses::municipalityEnded($row, TransitionAccesses::REMOVED);
            $row->delete();
            $changed = true;
        }
        foreach (array_diff($municipalities, $known->pluck('sending_municipality_id')->all()) as $municipalityId) {
            (new TransitionScopeMunicipality)->forceFill([
                'transition_scope_id' => $scope->id, 'sending_municipality_id' => $municipalityId, 'reference' => self::reference(),
            ])->save();
            $changed = true;
        }

        return $changed;
    }

    /** UUID v4: ohne Zeitanteil und nicht ableitbar (UT2). */
    private static function reference(): string
    {
        return (string) Str::uuid();
    }
}
