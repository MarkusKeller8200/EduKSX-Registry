<?php

namespace App\Transition\Assistant;

use App\Access\HouseSight;
use App\Models\ImportRun;
use App\Models\SendingMunicipality;
use App\Models\TransitionClass;
use App\Models\TransitionMunicipalityReview;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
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
 * Quittung ist «veraltet», wenn nach ihr ein Import dieser Gemeinde übernommen oder eine Lehrperson der Gemeinde
 * geändert wurde (z. B. Adressänderung, `transition_teachers.updated_at`) oder wenn sich der Klassenbestand der Gemeinde
 * geändert hat: Klasse angelegt, umbenannt, verschoben oder gelöscht, Lehrperson zugeordnet oder entfernt. Den
 * Klassenbestand hält die Quittung als Prüfsumme fest (`classes_signature`, nur IDs und Klassennamen, Review P1). Was sich
 * geändert hat, zeigt der Vergleich mit dem Prüfstand der Quittung ({@see ReviewSnapshot}, #690).
 * Sicherheitsprotokoll nur mit IDs (Auflage 243).
 */
final class MunicipalityReviewService
{
    /**
     * Stand je Gemeinde mit Klassen in dieser Einschulung (feste Zahl Abfragen).
     *
     * Gültig ist eine Quittung nur, solange kein eintretendes Kind der Gemeinde ohne Klasse ist (#159 Teil B,
     * Entscheid Markus 09.12. Nr. 5).
     *
     * @return array<string, array{classes: int, unassigned: int, reviewed_at: Carbon|null, reviewer: string|null, stale: bool, valid: bool, imported_at: Carbon|null, snapshot: array<string, mixed>|null}>
     */
    public function overview(TransitionRound $round): array
    {
        $states = $this->states($round);
        $unassigned = $this->unassigned($round);
        $imports = ImportRun::query()->where('transition_round_id', $round->id)->where('status', ImportStatus::Applied->value)
            ->groupBy('sending_municipality_id')->selectRaw('sending_municipality_id, max(applied_at) as applied')
            ->toBase()->pluck('applied', 'sending_municipality_id');
        // prüfende Person per Join: auch ohne Quittungen gleich viele Abfragen
        $reviews = TransitionMunicipalityReview::query()->where('transition_municipality_reviews.transition_round_id', $round->id)
            ->leftJoin('users', 'users.id', '=', 'transition_municipality_reviews.reviewed_by_id')
            ->select(['transition_municipality_reviews.*', 'users.name as reviewer_name'])->get()->keyBy('sending_municipality_id');

        $result = [];
        foreach ($states as $id => $state) {
            $review = $reviews->get($id);
            $changed = array_filter([$state['teachers_changed'], self::time($imports->get($id))]);
            $latest = $changed === [] ? null : max($changed);
            $stale = $review !== null && (
                ! hash_equals($review->classes_signature, $state['signature'])
                || ($latest !== null && $latest->greaterThan($review->reviewed_at))
            );
            $open = $unassigned[$id] ?? 0;
            $result[$id] = [
                'classes' => $state['classes'],
                'unassigned' => $open,
                'reviewed_at' => $review?->reviewed_at,
                'reviewer' => $review !== null ? self::nullableString($review->getAttribute('reviewer_name')) : null,
                'stale' => $stale,
                'valid' => $review !== null && ! $stale && $open === 0,
                // für die Anzeige der Änderungen seit der Bestätigung (#690)
                'imported_at' => self::time($imports->get($id)),
                'snapshot' => $review?->classes_snapshot,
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

    /** @param  string|null  $seen  Kennung des angezeigten Stands ({@see ReviewSnapshot::token()}) */
    public function confirm(TransitionRound $round, SendingMunicipality $municipality, User $user, ?string $seen = null): void
    {
        RoundLock::assertWritable($round, 'review');
        $state = $this->states($round, $municipality->id)[$municipality->id] ?? null;
        if ($state === null) {
            throw ValidationException::withMessages(['review' => 'Diese Schulgemeinde hat in dieser Einschulung keine Klassen.']);
        }
        // erst, wenn kein eintretendes Kind ohne Klasse ist (#159 Teil B, Entscheid 5)
        $open = $this->unassigned($round, $municipality->id)[$municipality->id] ?? 0;
        if ($open > 0) {
            throw ValidationException::withMessages(['review' => $open === 1
                ? 'Ein Kind dieser Schulgemeinde ist noch ohne Klasse. «Geprüft» ist erst möglich, wenn alle Kinder einer Klasse zugeteilt sind.'
                : $open.' Kinder dieser Schulgemeinde sind noch ohne Klasse. «Geprüft» ist erst möglich, wenn alle Kinder einer Klasse zugeteilt sind.']);
        }
        $classes = TransitionClass::query()->where('transition_round_id', $round->id)
            ->whereHas('school', fn ($q) => $q->where('sending_municipality_id', $municipality->id))->with('teachers')->orderBy('name')->get();
        if ($seen !== null && ! hash_equals(ReviewSnapshot::token($classes), $seen)) {
            throw ValidationException::withMessages(['review' => 'Klassen oder Lehrpersonen von '.$municipality->name.' haben sich geändert, seit die Seite geladen wurde. Bitte den neuen Stand prüfen und nochmals bestätigen.']);
        }
        $blocked = ReviewBlockers::message($classes);
        if ($blocked !== null) {
            throw ValidationException::withMessages(['review' => $blocked]);
        }
        $values = ['reviewed_at' => now(), 'reviewed_by_id' => $user->id, 'classes_signature' => $state['signature'],
            'classes_snapshot' => ReviewSnapshot::of($classes)];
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

    /**
     * Klassenbestand je Gemeinde in einer Abfrage: Zahl der Klassen, letzte Änderung einer zugeordneten Lehrperson und
     * Prüfsumme über Klasse (ID, Name, Schulhaus) und zugeordnete Lehrpersonen (IDs). Joins zusätzlich über
     * organization_id (zusammengesetzte Schlüssel, Indexnutzung).
     *
     * @return array<string, array{classes: int, teachers_changed: Carbon|null, signature: string}>
     */
    private function states(TransitionRound $round, ?string $municipalityId = null): array
    {
        $rows = TransitionClass::query()
            ->where('transition_classes.transition_round_id', $round->id)
            ->join('sending_schools', fn ($j) => $j->on('sending_schools.organization_id', '=', 'transition_classes.organization_id')
                ->on('sending_schools.id', '=', 'transition_classes.sending_school_id'))
            ->leftJoin('transition_class_teachers', fn ($j) => $j->on('transition_class_teachers.organization_id', '=', 'transition_classes.organization_id')
                ->on('transition_class_teachers.transition_class_id', '=', 'transition_classes.id'))
            ->leftJoin('transition_teachers', fn ($j) => $j->on('transition_teachers.organization_id', '=', 'transition_class_teachers.organization_id')
                ->on('transition_teachers.id', '=', 'transition_class_teachers.transition_teacher_id'))
            ->when($municipalityId !== null, fn ($q) => $q->where('sending_schools.sending_municipality_id', $municipalityId))
            ->select([
                'sending_schools.sending_municipality_id as municipality_id', 'transition_classes.id as class_id',
                'transition_classes.name as class_name', 'transition_classes.sending_school_id as school_id',
                'transition_class_teachers.transition_teacher_id as teacher_id', 'transition_teachers.updated_at as teacher_updated_at',
            ])->toBase()->get();

        /** @var array<string, array<string, array{name: string, school: string, teachers: list<string>}>> $classes */
        $classes = [];
        /** @var array<string, Carbon> $teachersChanged */
        $teachersChanged = [];
        foreach ($rows as $row) {
            $municipality = (string) $row->municipality_id;
            $class = (string) $row->class_id;
            $classes[$municipality][$class] ??= ['name' => mb_strtolower(trim((string) $row->class_name)), 'school' => (string) $row->school_id, 'teachers' => []];
            if ($row->teacher_id !== null) {
                $classes[$municipality][$class]['teachers'][] = (string) $row->teacher_id;
            }
            $changed = self::time($row->teacher_updated_at ?? null);
            if ($changed !== null && (! isset($teachersChanged[$municipality]) || $changed->greaterThan($teachersChanged[$municipality]))) {
                $teachersChanged[$municipality] = $changed;
            }
        }

        $result = [];
        foreach ($classes as $municipality => $list) {
            ksort($list);
            $lines = [];
            foreach ($list as $id => $class) {
                $teachers = $class['teachers'];
                sort($teachers);
                $lines[] = $id."\t".$class['name']."\t".$class['school']."\t".implode(',', $teachers);
            }
            $result[(string) $municipality] = [
                'classes' => count($list),
                'teachers_changed' => $teachersChanged[$municipality] ?? null,
                'signature' => hash('sha256', implode("\n", $lines)),
            ];
        }

        return $result;
    }

    /**
     * Eintretende Kinder ohne Klasse je Gemeinde (eine Abfrage, nur Zahlen).
     *
     * @return array<string, int>
     */
    public function unassigned(TransitionRound $round, ?string $municipalityId = null, ?HouseSight $sight = null): array
    {
        $result = [];
        $rows = ($sight ?? HouseSight::everyone())->students(TransitionStudent::query())->where('transition_round_id', $round->id)->entering()->withoutClass()
            ->when($municipalityId !== null, fn ($q) => $q->where('sending_municipality_id', $municipalityId))
            ->groupBy('sending_municipality_id')->selectRaw('sending_municipality_id, count(*) as aggregate')
            ->toBase()->get();
        foreach ($rows as $row) {
            $result[(string) $row->sending_municipality_id] = (int) $row->aggregate;
        }

        return $result;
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
