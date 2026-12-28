<?php

namespace App\Transition\Form;

use App\Access\HouseScope;
use App\Access\HouseSight;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Support\HashKey;
use App\Transition\Process\SecondTalkPlanning;
use App\Transition\Process\SecondTalkRequests;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Prüfliste «Zuteilungsentscheid 1» (#691): eingereichte Formulare einer Einschulung, ihre Reihenfolge und das nächste
 * Formular im Prüfmodus. Liste und Prüfmodus verwenden dieselbe Reihenfolge (`ranks`). Die Auswahl enthält nur IDs,
 * Status und Sortierung, nie einen Namen oder Suchtext (Auflage 1903); was nicht zur Einschulung gehört, fällt weg.
 *
 * `liste` ist die Kennung der geöffneten Liste (Auflage 1914).
 *
 * @phpstan-type Selection array{gemeinde: string|null, schulhaus: string|null, klasse: string|null, status: string|null, sortierung: string, liste: string|null}
 */
final class FormReviewQueue
{
    /** älteste zuerst, neuste zuerst, Bearbeitungsstand, Name */
    public const SORTS = ['eingang', 'eingang-neu', 'stand', 'name'];

    /** @var Collection<int, TransitionStudent> nach Name */
    private readonly Collection $students;

    /** @var array<string, array<string, int>> Sortierung → Kind → Platz */
    private array $ranks = [];

    /** @param  bool  $secondTalk  nur Kinder mit «nicht einverstanden» im ZE1 (#702); nur mit placement_decisions.read_sensitive */
    public function __construct(private readonly TransitionRound $round, HouseSight $sight, private readonly bool $secondTalk = false)
    {
        $students = $sight->students(TransitionStudent::query())->where('transition_students.transition_round_id', $round->id)->entering()
            ->whereHas('form', fn ($q) => $q->where(fn ($w) => $w->whereNotNull('submitted_at')->orWhereNotNull('reopened_at')))
            ->with(['form', 'transitionClass.school', 'municipality', ...($secondTalk ? ['placementDecisions'] : [])])
            ->orderBy('family_name')->orderBy('given_name')->orderBy('id')->get();
        // Elternerklärung ist verschlüsselt: Filter in PHP
        $this->students = $secondTalk ? $students->filter(SecondTalkPlanning::applies(...))->values() : $students;
    }

    /**
     * Kennung dieser Liste für den Prüfmodus: Die Adresse des Kindes enthält für beide Listen eine gleich aussehende und
     * verrät so die Uneinigkeit der Eltern nicht (Auflage 1914). Sie gilt nur in dieser Sitzung und wird berechnet statt
     * gespeichert, damit sich zwei Listen in zwei Fenstern nicht stören.
     */
    public function key(): string
    {
        return self::keyOf($this->secondTalk ? $this->round->id : 'ze1');
    }

    /** Zuteilungsentscheid 1, soweit das Konto die Kinder sieht (#439 R3) */
    public static function first(User $user, TransitionRound $round): self
    {
        return new self($round, HouseScope::sight($user, 'placement_decisions.read'));
    }

    /** Zweitgespräche; das Recht prüft die aufrufende Stelle */
    public static function secondTalks(User $user, TransitionRound $round): self
    {
        return new self($round, HouseScope::sight($user, 'placement_decisions.read', 'second_talks.write', 'placement_decisions.read_sensitive'), true);
    }

    /** Liste zur Kennung aus der Adresse; unbekannt oder ohne Recht auf die Zweitgespräche: Zuteilungsentscheid 1 */
    public static function forReview(User $user, TransitionRound $round, mixed $key): self
    {
        return $key === self::keyOf($round->id) && SecondTalkRequests::canHandle($user) ? self::secondTalks($user, $round) : self::first($user, $round);
    }

    private static function keyOf(string $list): string
    {
        return 'l'.substr(hash_hmac('sha256', 'form-review|'.$list.'|'.session()->token(), HashKey::get()), 0, 16);
    }

    /** @return list<array<string, mixed>> Zeilen der Prüfliste, ohne Inhalte */
    public function rows(): array
    {
        return array_values($this->students->map(function (TransitionStudent $s): array {
            $state = ReviewState::of($s->form);

            return [
                'id' => $s->id,
                'family_name' => $s->family_name,
                'given_name' => $s->given_name,
                'municipality_id' => $s->sending_municipality_id,
                'municipality' => $s->municipality->name,
                'school_id' => $s->transitionClass?->sending_school_id,
                'school' => $s->schoolName(),
                'class_id' => $s->transition_class_id,
                'class' => $s->className(),
                'submitted_at' => $s->form?->submitted_at?->toIso8601String(),
                // ohne Grund: er verrät die Elternerklärung (Auflagen 171, 1902)
                'reopened_at' => $state === ReviewState::Query ? $s->form?->reopened_at?->toIso8601String() : null,
                'state' => $state->value,
                'ranks' => $this->ranks($s),
            ];
        })->all());
    }

    /** @return Collection<int, TransitionStudent> */
    public function students(): Collection
    {
        return $this->students;
    }

    /** @return array<string, int> Platz des Kindes je Sortierung */
    public function ranks(TransitionStudent $student): array
    {
        $ranks = [];
        foreach (self::SORTS as $sort) {
            $ranks[$sort] = $this->order($sort)[$student->id];
        }

        return $ranks;
    }

    /**
     * Auswahl aus der Anfrage; Unbekanntes und IDs ausserhalb der Einschulung werden zu null.
     *
     * @param  array<array-key, mixed>  $input
     * @return Selection
     */
    public function selection(array $input): array
    {
        $known = function (string $key, callable $of) use ($input): ?string {
            $value = $input[$key] ?? null;

            return is_string($value) && Str::isUuid($value) && $this->students->contains(fn (TransitionStudent $s): bool => $of($s) === $value)
                ? $value
                : null;
        };
        $status = ReviewState::tryFrom(is_string($input['status'] ?? null) ? $input['status'] : '');
        $sort = $input['sortierung'] ?? null;

        return [
            'gemeinde' => $known('gemeinde', fn (TransitionStudent $s): string => $s->sending_municipality_id),
            'schulhaus' => $known('schulhaus', fn (TransitionStudent $s): ?string => $s->transitionClass?->sending_school_id),
            'klasse' => $known('klasse', fn (TransitionStudent $s): ?string => $s->transition_class_id),
            'status' => $status === null || $status === ReviewState::None ? null : $status->value,
            'sortierung' => is_string($sort) && in_array($sort, self::SORTS, true) ? $sort : self::SORTS[0],
            'liste' => in_array($input['liste'] ?? null, [self::keyOf('ze1'), self::keyOf($this->round->id)], true) ? $input['liste'] : null,
        ];
    }

    /**
     * Noch zu prüfende Formulare der Auswahl in ihrer Reihenfolge. Zeigt die Liste Formulare mit Rückfrage oder geprüfte,
     * gilt der Status nicht: Zu prüfen sind dann alle offenen der übrigen Auswahl.
     *
     * @param  Selection  $selection
     * @return Collection<int, TransitionStudent>
     */
    public function pending(array $selection): Collection
    {
        $status = ReviewState::tryFrom((string) $selection['status']);
        $only = $status?->pending() === true ? $status : null;
        $order = $this->order($selection['sortierung']);

        return $this->students->filter(function (TransitionStudent $s) use ($selection, $only): bool {
            $state = ReviewState::of($s->form);

            return $state->pending()
                && ($only === null || $state === $only)
                && in_array($selection['gemeinde'], [null, $s->sending_municipality_id], true)
                && in_array($selection['schulhaus'], [null, $s->transitionClass?->sending_school_id], true)
                && in_array($selection['klasse'], [null, $s->transition_class_id], true);
        })->sortBy(fn (TransitionStudent $s): int => $order[$s->id])->values();
    }

    /**
     * Nächstes zu prüfendes Formular nach diesem Kind; nach dem letzten das erste übersprungene.
     *
     * @param  Selection  $selection
     */
    public function next(TransitionStudent $current, array $selection): ?TransitionStudent
    {
        $order = $this->order($selection['sortierung']);
        $rank = $order[$current->id] ?? -1;
        $others = $this->pending($selection)->filter(fn (TransitionStudent $s): bool => $s->id !== $current->id);

        return $others->first(fn (TransitionStudent $s): bool => $order[$s->id] > $rank) ?? $others->first();
    }

    /** @param  Selection  $selection */
    public function listUrl(array $selection): string
    {
        $selection['liste'] = null;

        return $this->secondTalk
            ? route('verwaltung.runden.second_talks', ['round' => $this->round->id, 'reiter' => 'pruefung'] + self::query($selection), false)
            : route('verwaltung.runden.pruefstand', ['round' => $this->round->id] + self::query($selection), false);
    }

    /** @param  Selection  $selection */
    public static function studentUrl(TransitionStudent $student, array $selection): string
    {
        return route('verwaltung.kinder.show', ['student' => $student->id, 'pruefen' => 1] + self::query($selection), false);
    }

    /**
     * @param  Selection  $selection
     * @return array<string, string>
     */
    private static function query(array $selection): array
    {
        return array_filter($selection, fn (?string $value): bool => $value !== null && $value !== self::SORTS[0]);
    }

    /** @return array<string, int> Kind → Platz */
    private function order(string $sort): array
    {
        return $this->ranks[$sort] ??= array_flip($this->sorted($sort)->pluck('id')->all());
    }

    /** @return Collection<int, TransitionStudent> */
    private function sorted(string $sort): Collection
    {
        // Eingang = Abschluss durch die Klassenlehrperson; mit Rückfrage wieder offen gibt es keinen, darum am Ende
        $received = fn (TransitionStudent $s): int => $s->form?->submitted_at?->getTimestamp() ?? PHP_INT_MAX;
        $state = fn (TransitionStudent $s): int => (int) array_search(ReviewState::of($s->form), ReviewState::ORDER, true);

        return match ($sort) {
            'eingang' => $this->students->sortBy($received)->values(),
            'eingang-neu' => $this->students->sortBy(fn (TransitionStudent $s): int => $received($s) === PHP_INT_MAX ? PHP_INT_MAX : -$received($s))->values(),
            'stand' => $this->students->sortBy([
                fn (TransitionStudent $a, TransitionStudent $b): int => [$state($a), $received($a)] <=> [$state($b), $received($b)],
            ])->values(),
            default => $this->students,
        };
    }
}
