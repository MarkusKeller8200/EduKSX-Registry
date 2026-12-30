<?php

namespace App\Http\Controllers\Primar;

use App\Http\Controllers\Controller;
use App\Models\MunicipalityDelivery;
use App\Models\User;
use App\Statistics\PrimaryStatistics;
use App\Transition\Delivery\MunicipalityDeliveries;
use App\Transition\Overview\OwnWorkflow;
use App\Transition\Overview\ScheduleView;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Überblick der Schulverwaltung Primar (#564): Statistik, Ablauf und Terminplan. Die Gemeinde kommt aus dem Konto;
 * gewählt werden kann nur eine Einschulung mit eigenem Lieferauftrag, sonst 404 (Auflage 250).
 */
class OverviewController extends Controller
{
    public function statistics(Request $request): Response
    {
        [$delivery, $props] = $this->context($request);
        $summary = $delivery !== null ? PrimaryStatistics::summary($delivery) : null;

        return Inertia::render('ueberblick/statistik', [
            ...$props,
            'note' => 'Zahlen Ihrer Schulgemeinde, gleiche Lernende wie in der Liste «Lernende».',
            'tables' => $summary !== null ? [['caption' => 'Klassen und Lernende', 'rows' => PrimaryStatistics::rows($summary)]] : [],
            'summary' => $summary,
        ]);
    }

    public function workflow(Request $request): Response
    {
        [$delivery, $props] = $this->context($request);

        return Inertia::render('ueberblick/ablauf', [
            ...$props,
            'summary' => $delivery !== null ? OwnWorkflow::summary($delivery) : null,
            'steps' => $delivery !== null ? OwnWorkflow::primary(ScheduleView::primary($delivery->round), $delivery) : [],
        ]);
    }

    public function schedule(Request $request): Response
    {
        [$delivery, $props] = $this->context($request);

        return Inertia::render('ueberblick/terminplan', [
            ...$props,
            'entries' => $delivery !== null ? ScheduleView::primary($delivery->round) : [],
            'holidays' => ScheduleView::holidays($delivery?->round),
            'sheet' => $delivery !== null ? ScheduleView::sheet($delivery->round) : null,
            'edit_url' => null,
        ]);
    }

    /**
     * @return array{MunicipalityDelivery|null, array<string, mixed>}
     */
    private function context(Request $request): array
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(403);
        }
        $deliveries = MunicipalityDeliveries::grantedTo($user);
        $selected = $request->query('einschulung');
        $delivery = $deliveries->first();
        if ($selected !== null) {
            $delivery = $deliveries->firstWhere('transition_round_id', $selected);
            abort_if($delivery === null, 404);
        }

        return [$delivery, [
            'area' => 'primary',
            'municipality' => $delivery?->municipality->name,
            'rounds' => $deliveries->map(fn (MunicipalityDelivery $d): array => ['id' => $d->round->id, 'name' => $d->round->name])->values()->all(),
            'round' => $delivery !== null ? ['id' => $delivery->round->id, 'name' => $delivery->round->name] : null,
        ]];
    }
}
