<?php

namespace App\Http\Controllers\Admin;

use App\Access\AccountRights;
use App\Http\Controllers\Controller;
use App\Models\TransitionRound;
use App\Statistics\RoundStatistics;
use App\Statistics\SmallCounts;
use App\Statistics\StatisticsArchive;
use App\Transition\CurrentRound;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Überblick › Statistik und Dashboard der Verwaltung Sek (#64, #564, KONZEPT-ADMIN AD17, AD18, Auflage 88; Kleinzahlregel
 * #55): Recht `transition_statistics.read` (admin, school_head, secretariat). Das Dashboard liest dieselbe Ausgabe. Verteilung der Abteilungen und der Anforderungsstufen (#124) nur mit `statistics.read_sensitive`. Nur Aggregate je Gemeinde und
 * Einschulung, keine Namen, kein K2–K4; Werte unter der Schwelle verlassen den Server nie. Kein Export (AD18), kein
 * Leseprotokoll nötig, weil keine Einzelangaben gezeigt werden.
 */
class StatisticsController extends Controller
{
    public function __invoke(Request $request): Response
    {
        return $this->render($request, 'admin/statistik');
    }

    public function dashboard(Request $request): Response
    {
        return $this->render($request, 'ueberblick/dashboard');
    }

    private function render(Request $request, string $component): Response
    {
        $rounds = TransitionRound::query()->orderByDesc('school_year_start')->get();
        $selectedId = $request->query('einschulung');
        $round = is_string($selectedId) ? $rounds->firstWhere('id', $selectedId) : null;
        $round ??= CurrentRound::find();

        $sensitive = AccountRights::granted(request()->user(), 'statistics.read_sensitive');

        return Inertia::render($component, [
            'rounds' => $rounds->map(fn (TransitionRound $r): array => [
                'id' => $r->id,
                'name' => $r->name,
                'school_year' => $r->schoolYearLabel(),
            ])->values()->all(),
            'round' => $round !== null ? [
                'id' => $round->id,
                'name' => $round->name,
                'school_year_long' => $round->schoolYearLabel('lang'),
                'status_label' => $round->statusLabel(),
            ] : null,
            'statistics' => match (true) {
                $round === null => null,
                // festgehalten, bevor die Kinder gelöscht wurden (#615)
                StatisticsArchive::exists($round) => StatisticsArchive::for($round, $sensitive),
                default => RoundStatistics::for($round, $sensitive),
            },
            'sensitive' => $sensitive,
            'threshold' => SmallCounts::threshold(),
        ]);
    }
}
