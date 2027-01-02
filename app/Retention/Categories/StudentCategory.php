<?php

namespace App\Retention\Categories;

use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Retention\RestrictionHold;
use App\Retention\RetentionCategory;
use App\Retention\RetentionCount;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Kategorie, die je Kind löscht (#22, Plan § 6): je Kind eine Transaktion, Kind zuerst sperren, Bedingungen in der
 * Transaktion erneut prüfen. Fehler je Kind nur mit Klassennamen zählen und weiterfahren (Auflage 916).
 */
abstract class StudentCategory implements RetentionCategory
{
    /** Fälligkeit der Kategorie für die Einschulung. */
    abstract protected function due(TransitionRound $round): CarbonImmutable;

    /**
     * Kinder der Einschulung, bei denen noch Daten der Kategorie vorhanden sind.
     *
     * @param  Builder<TransitionStudent>  $query
     * @return Builder<TransitionStudent>
     */
    abstract protected function candidates(Builder $query): Builder;

    /**
     * Weiterer Sperrgrund für ein Kind neben der eingeschränkten Bearbeitung (in der Transaktion erneut geprüft): 'appeal', 'remote', 'dependency' oder null; 'gone': nicht betroffen.
     */
    abstract protected function hold(TransitionStudent $student, CarbonImmutable $asOf): ?string;

    /** Daten der Kategorie des gesperrten Kindes löschen. */
    abstract protected function erase(TransitionStudent $student, CarbonImmutable $asOf): void;

    /** Zusatzzahlen vor dem Löschen (z. B. Rückseite trotz hängigem Rekurs, Auflage 918), in Vorschau und Lauf gleich. */
    protected function note(TransitionStudent $student, CarbonImmutable $asOf, RetentionCount $extra): void {}

    public function process(TransitionRound $round, CarbonImmutable $asOf, bool $apply): RetentionCount
    {
        $count = new RetentionCount;
        if ($asOf->lt($this->due($round))) {
            return $count;
        }
        $due = $this->due($round);
        $held = $apply ? [] : RestrictionHold::held(RestrictionHold::STUDENTS, $asOf, $due);
        $query = $this->candidates(TransitionStudent::query()->where('transition_round_id', $round->id));
        foreach ($query->orderBy('id')->pluck('id') as $id) {
            if (! $apply) {
                $student = TransitionStudent::query()->whereKey($id)->first();
                if ($student !== null) {
                    $reason = isset($held[strtolower($student->id)]) ? 'restricted' : $this->hold($student, $asOf);
                    if ($reason === null) {
                        $this->note($student, $asOf, $count);
                    }
                    if ($reason !== 'gone') {
                        $count->tally($reason);
                    }
                }

                continue;
            }
            try {
                $extra = new RetentionCount;
                $reason = DB::transaction(function () use ($id, $asOf, $due, $extra): ?string {
                    /** @var TransitionStudent|null $student */
                    $student = TransitionStudent::query()->whereKey($id)->lockForUpdate()->first();
                    if ($student === null) {
                        return 'gone';
                    }
                    $reason = RestrictionHold::pending(RestrictionHold::STUDENTS, $student->id, $asOf, $due) ? 'restricted' : $this->hold($student, $asOf);
                    if ($reason === null) {
                        $this->note($student, $asOf, $extra);
                        $this->erase($student, $asOf);
                    }

                    return $reason;
                });
                if ($reason !== 'gone') {
                    // erst nach dem Commit zählen
                    $count->tally($reason);
                    $count->add($extra);
                }
            } catch (Throwable $e) {
                // nie die Meldung: QueryException enthält Parameter (Auflage 916)
                $count->failed++;
                $count->errors[class_basename($e)] = true;
            }
        }

        return $count;
    }
}
