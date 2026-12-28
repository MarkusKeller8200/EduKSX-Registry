<?php

namespace App\Http\Controllers\Admin;

use App\Access\AccountRights;
use App\Access\HouseScope;
use App\Http\Controllers\Controller;
use App\Models\TransitionRound;
use App\Models\User;
use App\Statistics\RoundProgress;
use App\Statistics\RoundStatistics;
use App\Statistics\SmallCounts;
use App\Statistics\StatisticsArchive;
use App\Transition\Assistant\Assistant;
use App\Transition\CurrentRound;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Überblick › Statistik und Dashboard der Verwaltung Sek (#64, #564, KONZEPT-ADMIN AD17, AD18, Auflage 88; Kleinzahlregel
 * #55): Recht `transition_statistics.read` (admin, school_head, secretariat). Das Dashboard liest dieselbe Ausgabe. Verteilung der Abteilungen und der Anforderungsstufen (#124) nur mit `statistics.read_sensitive`. Nur Aggregate je Gemeinde und
 * Einschulung, keine Namen, kein K2–K4; Werte unter der Schwelle verlassen den Server nie. Kein Export (AD18), kein
 * Leseprotokoll nötig, weil keine Einzelangaben gezeigt werden.
 *
 * @phpstan-import-type StatValue from SmallCounts
 * @phpstan-import-type StatTable from RoundStatistics
 */
class StatisticsController extends Controller
{
    public function __invoke(Request $request): Response
    {
        ['props' => $props] = $this->data($request);

        return Inertia::render('admin/statistik', $props);
    }

    /**
     * Dashboard (#662): Kennzahlen der Statistik, dazu Fortschritt und die nächsten Aufgaben aus dem Ablauf (Auflagen 1569,
     * 1791). Keine Aufgaben nach dem Abschluss und sobald die Zahlen festgehalten sind: Der Ablauf rechnete dann nur noch mit
     * den zurückgestellten Kindern.
     */
    public function dashboard(Request $request, Assistant $assistant): Response
    {
        ['props' => $props, 'round' => $round, 'archived' => $archived] = $this->data($request);
        $user = $request->user();
        $tasks = $round !== null && ! $archived && ! $round->isClosed() && $user instanceof User && AccountRights::granted($user, 'transition_rounds.read')
            ? $assistant->tasks($assistant->snapshot($round, $user))
            : null;

        return Inertia::render('ueberblick/dashboard', $props + [
            'progress' => $props['statistics'] !== null ? RoundProgress::from($props['statistics']) : [],
            'tasks' => $tasks,
            'closed' => $round?->isClosed() ?? false,
        ]);
    }

    /** @return array{props: array{rounds: list<array{id: string, name: string, school_year: string, school_year_long: string}>, round: array{id: string, name: string, school_year_long: string, status_label: string}|null, statistics: array{tables: list<StatTable>, round_totals: list<array{key: string, label: string, value: StatValue}>, classes_count: int, students_total: StatValue, archived_on?: string|null, missing?: list<string>}|null, sensitive: bool, threshold: int}, round: TransitionRound|null, archived: bool} */
    private function data(Request $request): array
    {
        $rounds = TransitionRound::query()->orderByDesc('school_year_start')->get();
        $selectedId = $request->query('einschulung');
        $round = is_string($selectedId) ? $rounds->firstWhere('id', $selectedId) : null;
        $round ??= CurrentRound::find();

        /** @var User $user */
        $user = $request->user();
        // Schulleitung: nur Kinder, die sie auch einzeln sieht (#439 H4). Gilt das nur für die Abteilungen, fehlen diese
        $sight = HouseScope::sight($user, 'transition_statistics.read');
        $sensitive = AccountRights::granted($user, 'statistics.read_sensitive')
            && $sight->limited() === HouseScope::sight($user, 'transition_statistics.read', 'statistics.read_sensitive')->limited();
        // festgehalten, bevor die Kinder gelöscht wurden (#615)
        $archived = $round !== null && StatisticsArchive::exists($round);

        return ['round' => $round, 'archived' => $archived, 'props' => [
            'rounds' => array_values($rounds->map(fn (TransitionRound $r): array => [
                'id' => $r->id,
                'name' => $r->name,
                'school_year' => $r->schoolYearLabel(),
                'school_year_long' => $r->schoolYearLabel('lang'),
            ])->all()),
            'round' => $round !== null ? [
                'id' => $round->id,
                'name' => $round->name,
                'school_year_long' => $round->schoolYearLabel('lang'),
                'status_label' => $round->statusLabel(),
            ] : null,
            'statistics' => match (true) {
                $round === null => null,
                // festgehalten ist nur die ganze Schule, nicht je Schulhaus
                $archived && $sight->limited() => null,
                $archived => StatisticsArchive::for($round, $sensitive),
                default => RoundStatistics::for($round, $sensitive, $sight),
            },
            'sensitive' => $sensitive,
            'archive_hidden' => $archived && $sight->limited(),
            'own_houses' => $sight->limited(),
            'threshold' => SmallCounts::threshold(),
        ]];
    }
}
