<?php

namespace App\Transition\Assistant;

use App\Access\AccountRights;
use App\Access\HouseScope;
use App\Access\HouseSight;
use App\Models\AccessLink;
use App\Models\ImportRun;
use App\Models\PlacementDecision;
use App\Models\SendingMunicipality;
use App\Models\TransitionClass;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Transition\ClassStatus;
use App\Transition\ImportStatus;
use App\Transition\Process\Referrals;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Zahlen einer Einschulung für den Assistenten (#110, Plan P1): feste Zahl gruppierter Abfragen, unabhängig von der
 * Zahl der Gemeinden, Klassen und Kinder; jede Zahl wird höchstens einmal berechnet ({@see remember()}). Nur Mengen,
 * keine Namen (E8). Kinder «nicht eintretend» zählen nirgends (E9). Zahlen zu ZE2, Schulpflege und Rekurs nur mit
 * placement_decisions.read_sensitive, sonst null (Auflage 242). Spätere Schritte dürfen eigene Zahlen über remember()
 * ablegen.
 */
final class RoundSnapshot
{
    /** @var array<string, mixed> */
    private array $memo = [];

    public function __construct(
        public readonly TransitionRound $round,
        public readonly User $user,
        private readonly MunicipalityReviewService $reviews,
    ) {}

    /**
     * @template T
     *
     * @param  Closure(): T  $compute
     * @return T
     */
    public function remember(string $key, Closure $compute): mixed
    {
        if (! array_key_exists($key, $this->memo)) {
            $this->memo[$key] = $compute();
        }

        /** @var T */
        return $this->memo[$key];
    }

    /** Nur für Links und Hinweise, ohne Eintrag im Protokoll (Plan 322 M6); Zahlen: granted() und sensitive(). */
    public function can(string $ability): bool
    {
        return AccountRights::has($this->user, $ability);
    }

    public function granted(string $ability): bool
    {
        return $this->remember('granted_'.$ability, fn (): bool => AccountRights::granted($this->user, $ability));
    }

    public function sensitive(): bool
    {
        return $this->granted('placement_decisions.read_sensitive');
    }

    /** Kinder, die das Konto im Ablauf zählt (#439): mit den Rechten der jeweiligen Zahl. */
    public function sight(string ...$abilities): HouseSight
    {
        return HouseScope::sight($this->user, ...($abilities === [] ? ['transition_rounds.read'] : $abilities));
    }

    public function closed(): bool
    {
        return $this->round->isClosed();
    }

    /** Primarschulgemeinden der Organisation. */
    public function municipalitiesTotal(): int
    {
        return $this->remember('municipalities_total', fn (): int => SendingMunicipality::query()->count());
    }

    /** Gemeinden mit mindestens einem übernommenen Import in dieser Einschulung. */
    public function municipalitiesImported(): int
    {
        return $this->remember('municipalities_imported', fn (): int => ImportRun::query()
            ->where('transition_round_id', $this->round->id)->where('status', ImportStatus::Applied->value)
            ->distinct()->count('sending_municipality_id'));
    }

    /** @return array<string, array{classes: int, unassigned: int, reviewed_at: Carbon|null, reviewer: string|null, stale: bool, valid: bool}> */
    public function municipalityReviews(): array
    {
        return $this->remember('municipality_reviews', fn (): array => $this->reviews->overview($this->round));
    }

    /** @return array{total: int, submitted: int, invited: int} Klassen; invited = mit mindestens einem aktiven Link oder abgeschlossen */
    public function classes(): array
    {
        return $this->remember('classes', function (): array {
            $row = $this->sight()->classes(TransitionClass::query())->where('transition_round_id', $this->round->id)
                ->selectRaw('count(*) as total, sum(case when status = ? then 1 else 0 end) as submitted', [ClassStatus::Submitted->value])
                ->toBase()->first();
            // Nach dem Abschluss der Klasse braucht es keinen gültigen Link mehr (Schlusstest)
            $invited = $this->sight()->classes(TransitionClass::query())->where('transition_round_id', $this->round->id)
                ->where(fn (Builder $query) => $query->where('status', ClassStatus::Submitted->value)
                    ->orWhereIn('id', AccessLink::query()->whereNull('revoked_at')->where('expires_at', '>', now())->select('transition_class_id')))
                ->count();

            return ['total' => (int) ($row->total ?? 0), 'submitted' => (int) ($row->submitted ?? 0), 'invited' => $invited];
        });
    }

    /**
     * Eintretende Kinder (ohne «nicht eintretend»): begonnen (Formular oder Zuteilungsentscheid vorhanden),
     * abgeschlossen, geprüft (abgeschlossen und reviewed_at gesetzt, E4) und Rückfrage (wieder geöffnet, nicht abgeschlossen).
     *
     * @return array{total: int, started: int, submitted: int, reviewed: int, query: int}
     */
    public function students(): array
    {
        return $this->remember('students', function (): array {
            $row = $this->sight()->students(TransitionStudent::query())->entering()
                ->where('transition_students.transition_round_id', $this->round->id)
                // Joins und Unterabfrage zusätzlich über organization_id (zusammengesetzte Schlüssel, Indexnutzung)
                ->leftJoin('transition_forms', fn ($j) => $j->on('transition_forms.organization_id', '=', 'transition_students.organization_id')
                    ->on('transition_forms.transition_student_id', '=', 'transition_students.id'))
                ->selectRaw(implode(', ', [
                    'count(*) as total',
                    'sum(case when transition_forms.id is not null or exists (select 1 from placement_decisions where placement_decisions.organization_id = transition_students.organization_id and placement_decisions.transition_student_id = transition_students.id) then 1 else 0 end) as started',
                    'sum(case when transition_forms.submitted_at is not null then 1 else 0 end) as submitted',
                    'sum(case when transition_forms.submitted_at is not null and transition_forms.reviewed_at is not null then 1 else 0 end) as reviewed',
                    'sum(case when transition_forms.submitted_at is null and transition_forms.reopened_at is not null then 1 else 0 end) as query',
                ]))->toBase()->first();

            return [
                'total' => (int) ($row->total ?? 0),
                'started' => (int) ($row->started ?? 0),
                'submitted' => (int) ($row->submitted ?? 0),
                'reviewed' => (int) ($row->reviewed ?? 0),
                'query' => (int) ($row->query ?? 0),
            ];
        });
    }

    /**
     * Nur mit read_sensitive (Auflage 242): ZE2-Fälle (abgeschlossen, mit Zuteilungsentscheid Stufe 2; den gibt es nur,
     * wenn die Eltern im ZE1 nicht einverstanden waren – die Elternerklärung selbst ist verschlüsselt), an die
     * Schulpflege überwiesene Kinder (Stufe 3) und eingereichte Rekurse; Totale je Einschulung. Ohne Recht null, ohne
     * Abfrage.
     *
     * @return array{ze2: int, board: int, appeals: int, unopened: int, pending: int}|null
     */
    public function sensitiveCounts(): ?array
    {
        if (! $this->sensitive()) {
            return null;
        }

        return $this->remember('sensitive_counts', function (): array {
            $row = PlacementDecision::query()
                ->join('transition_students', fn ($j) => $j->on('transition_students.organization_id', '=', 'placement_decisions.organization_id')
                    ->on('transition_students.id', '=', 'placement_decisions.transition_student_id'))
                ->join('transition_forms', fn ($j) => $j->on('transition_forms.organization_id', '=', 'transition_students.organization_id')
                    ->on('transition_forms.transition_student_id', '=', 'transition_students.id'))
                ->whereIn('transition_students.id', $this->sight('placement_decisions.read_sensitive')->idsIn($this->round->id))
                ->whereNull('transition_students.not_entering_at')
                ->whereNotNull('transition_forms.submitted_at')
                ->selectRaw(implode(', ', [
                    'sum(case when placement_decisions.stage = 2 then 1 else 0 end) as ze2',
                    'sum(case when placement_decisions.stage = 3 then 1 else 0 end) as board',
                    'sum(case when placement_decisions.stage = 3 and placement_decisions.appeal_filed_on is not null then 1 else 0 end) as appeals',
                    // noch nicht eröffnet bzw. Rekurs ohne Entscheid (#862)
                    'sum(case when placement_decisions.stage = 3 and placement_decisions.appeal_filed_on is null and placement_decisions.notified_on is null then 1 else 0 end) as unopened',
                    'sum(case when placement_decisions.stage = 3 and placement_decisions.appeal_filed_on is not null and placement_decisions.appeal_decided_on is null then 1 else 0 end) as open_appeals',
                ]))->toBase()->first();

            return ['ze2' => (int) ($row->ze2 ?? 0), 'board' => (int) ($row->board ?? 0), 'appeals' => (int) ($row->appeals ?? 0), 'unopened' => (int) ($row->unopened ?? 0), 'pending' => (int) ($row->unopened ?? 0) + (int) ($row->open_appeals ?? 0)];
        });
    }

    /**
     * Frist 30. April für Einigung oder Überweisung (#828), nur Zahlen und nur mit read_sensitive (Auflage 242), sonst null.
     *
     * @return array{deadline: Carbon, passed: bool, soon: bool, undecided: int, open: int, clarify: int}|null
     */
    public function referrals(): ?array
    {
        if (! $this->sensitive()) {
            return null;
        }

        return $this->remember('referrals', function (): array {
            $overview = Referrals::overview($this->round, $this->sight('placement_decisions.read_sensitive'));

            return [
                'deadline' => $overview['deadline'],
                'passed' => $overview['passed'],
                'soon' => $overview['soon'],
                'undecided' => $overview['undecided'],
                'open' => $overview['open'],
                'clarify' => count($overview['clarify']),
            ];
        });
    }
}
