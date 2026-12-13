<?php

namespace App\Retention\Categories;

use App\Models\TransitionRound;
use App\Retention\RetentionCategory;
use App\Retention\RetentionCount;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Kategorie je Einschulung, die einzelne Datensätze löscht (#257): Zugangslinks, Klassenlehrpersonen, Import-Läufe. Wie
 * StudentCategory je Datensatz eine Transaktion; Kandidat und Sperrgrund werden in der Transaktion mit Sperre erneut
 * geprüft. Löschen über Eloquent (Historie «deleted» ohne Werte, Quelle «job»). Fehler nur mit Klassennamen (Auflage
 * 916). Gezählt: Datensätze.
 *
 * @template TModel of Model
 */
abstract class RecordCategory implements RetentionCategory
{
    /** Frühestens fällig (Frist der Einschulung); null = nur die Bedingung in candidates(). */
    abstract protected function due(TransitionRound $round): ?CarbonImmutable;

    /**
     * Fällige Datensätze der Einschulung.
     *
     * @return Builder<TModel>
     */
    abstract protected function candidates(TransitionRound $round, CarbonImmutable $asOf): Builder;

    /**
     * Sperrgrund (in der Transaktion erneut geprüft): 'appeal', 'dependency' oder null.
     *
     * @param  TModel  $record
     */
    abstract protected function hold(Model $record, TransitionRound $round, CarbonImmutable $asOf): ?string;

    public function process(TransitionRound $round, CarbonImmutable $asOf, bool $apply): RetentionCount
    {
        $count = new RetentionCount;
        $due = $this->due($round);
        if ($due !== null && $asOf->lt($due)) {
            return $count;
        }
        foreach ($this->candidates($round, $asOf)->orderBy('id')->pluck('id') as $id) {
            if (! $apply) {
                $record = $this->candidates($round, $asOf)->whereKey($id)->first();
                if ($record !== null) {
                    $count->tally($this->hold($record, $round, $asOf));
                }

                continue;
            }
            try {
                $reason = DB::transaction(function () use ($id, $round, $asOf): ?string {
                    $record = $this->candidates($round, $asOf)->whereKey($id)->lockForUpdate()->first();
                    if ($record === null) {
                        return 'gone';
                    }
                    $reason = $this->hold($record, $round, $asOf);
                    if ($reason === null) {
                        $record->delete();
                    }

                    return $reason;
                });
                if ($reason !== 'gone') {
                    $count->tally($reason);
                }
            } catch (Throwable $e) {
                $count->failed++;
                $count->errors[class_basename($e)] = true;
            }
        }

        return $count;
    }
}
