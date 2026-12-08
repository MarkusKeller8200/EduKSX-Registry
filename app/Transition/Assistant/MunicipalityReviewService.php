<?php

namespace App\Transition\Assistant;

use App\Models\ImportRun;
use App\Models\SendingMunicipality;
use App\Models\TransitionClass;
use App\Models\TransitionMunicipalityReview;
use App\Models\TransitionRound;
use App\Models\User;
use App\Support\Organization;
use App\Transition\ImportStatus;
use App\Transition\RoundLock;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Prüfquittung «Klassen und Klassenlehrpersonen geprüft» je Einschulung und Gemeinde (#112, Plan P1 E5, E6). Eine
 * Quittung ist «veraltet», wenn nach ihr ein Import dieser Gemeinde übernommen, eine Klasse angelegt oder eine
 * Lehrperson der Gemeinde geändert wurde (z. B. Adressänderung). Sicherheitsprotokoll nur mit IDs (Auflage 243).
 */
final class MunicipalityReviewService
{
    /**
     * Stand je Gemeinde mit Klassen in dieser Einschulung (feste Zahl Abfragen).
     *
     * @return array<string, array{classes: int, reviewed_at: Carbon|null, reviewer: string|null, stale: bool, valid: bool}>
     */
    public function overview(TransitionRound $round): array
    {
        $classes = TransitionClass::query()
            ->where('transition_classes.transition_round_id', $round->id)
            ->join('sending_schools', 'sending_schools.id', '=', 'transition_classes.sending_school_id')
            ->leftJoin('transition_class_teachers', 'transition_class_teachers.transition_class_id', '=', 'transition_classes.id')
            ->leftJoin('transition_teachers', 'transition_teachers.id', '=', 'transition_class_teachers.transition_teacher_id')
            ->groupBy('sending_schools.sending_municipality_id')
            ->selectRaw('sending_schools.sending_municipality_id as municipality_id, count(distinct transition_classes.id) as classes, max(transition_classes.created_at) as classes_changed, max(transition_teachers.updated_at) as teachers_changed')
            ->toBase()->get()->keyBy('municipality_id');
        $imports = ImportRun::query()->where('transition_round_id', $round->id)->where('status', ImportStatus::Applied->value)
            ->groupBy('sending_municipality_id')->selectRaw('sending_municipality_id, max(applied_at) as applied')
            ->toBase()->pluck('applied', 'sending_municipality_id');
        // prüfende Person per Join: auch ohne Quittungen gleich viele Abfragen
        $reviews = TransitionMunicipalityReview::query()->where('transition_municipality_reviews.transition_round_id', $round->id)
            ->leftJoin('users', 'users.id', '=', 'transition_municipality_reviews.reviewed_by_id')
            ->select(['transition_municipality_reviews.*', 'users.name as reviewer_name'])->get()->keyBy('sending_municipality_id');

        $result = [];
        foreach ($classes as $id => $row) {
            $review = $reviews->get((string) $id);
            $changed = array_filter([
                self::time($row->classes_changed ?? null),
                self::time($row->teachers_changed ?? null),
                self::time($imports->get((string) $id)),
            ]);
            $latest = $changed === [] ? null : max($changed);
            $stale = $review !== null && $latest !== null && $latest->greaterThan($review->reviewed_at);
            $result[(string) $id] = [
                'classes' => (int) $row->classes,
                'reviewed_at' => $review?->reviewed_at,
                'reviewer' => $review !== null ? self::nullableString($review->getAttribute('reviewer_name')) : null,
                'stale' => $stale,
                'valid' => $review !== null && ! $stale,
            ];
        }

        return $result;
    }

    /**
     * Gemeinden mit gültiger (nicht veralteter) Quittung.
     *
     * @return list<string>
     */
    public function validMunicipalityIds(TransitionRound $round): array
    {
        return array_keys(array_filter($this->overview($round), fn (array $m): bool => $m['valid']));
    }

    public function confirm(TransitionRound $round, SendingMunicipality $municipality, User $user): void
    {
        RoundLock::assertWritable($round, 'review');
        $hasClasses = TransitionClass::query()->where('transition_round_id', $round->id)
            ->whereHas('school', fn ($q) => $q->where('sending_municipality_id', $municipality->id))->exists();
        if (! $hasClasses) {
            throw ValidationException::withMessages(['review' => 'Diese Gemeinde hat in dieser Einschulung keine Klassen.']);
        }
        $values = ['reviewed_at' => now(), 'reviewed_by_id' => $user->id];
        $existing = $this->find($round, $municipality);
        if ($existing !== null) {
            $existing->forceFill($values)->save();
        } else {
            try {
                TransitionMunicipalityReview::query()->create($values + [
                    'transition_round_id' => $round->id, 'sending_municipality_id' => $municipality->id,
                ]);
            } catch (UniqueConstraintViolationException) {
                // gleichzeitig quittiert: die andere Quittung gilt
            }
        }
        SecurityLog::record('municipality_review.confirmed', Organization::id(), ['round_id' => $round->id, 'municipality_id' => $municipality->id]);
    }

    public function withdraw(TransitionRound $round, SendingMunicipality $municipality): bool
    {
        RoundLock::assertWritable($round, 'review');
        $review = $this->find($round, $municipality);
        if ($review === null) {
            return false;
        }
        $review->delete();
        SecurityLog::record('municipality_review.withdrawn', Organization::id(), ['round_id' => $round->id, 'municipality_id' => $municipality->id]);

        return true;
    }

    private function find(TransitionRound $round, SendingMunicipality $municipality): ?TransitionMunicipalityReview
    {
        return TransitionMunicipalityReview::query()->where('transition_round_id', $round->id)
            ->where('sending_municipality_id', $municipality->id)->first();
    }

    private static function nullableString(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    private static function time(mixed $value): ?Carbon
    {
        return $value === null || $value === '' ? null : Carbon::parse((string) $value);
    }
}
