<?php

namespace App\Http\Controllers\Primar;

use App\Http\Controllers\Controller;
use App\Models\MunicipalityDelivery;
use App\Models\User;
use App\Transition\Delivery\MunicipalityDeliveries;
use App\Transition\MunicipalityCounts;
use App\Transition\RoundStatus;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Startseite der Schulverwaltung einer Primarschulgemeinde (#111): Lieferaufträge der eigenen Gemeinde in offenen
 * Einschulungen mit Frist und Stand (nur Zahlen der eigenen Gemeinde, Auflage 250).
 */
class HomeController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(403);
        }
        $municipality = MunicipalityDeliveries::municipalityOf($user);
        $deliveries = $municipality === null ? collect() : MunicipalityDelivery::query()
            ->where('sending_municipality_id', $municipality->id)
            ->whereHas('round', fn ($q) => $q->where('status', '!=', RoundStatus::Closed->value))
            ->with('round')->orderBy('due_on')->get();

        return Inertia::render('primar/start', [
            'municipality' => $municipality?->name,
            'deliveries' => $deliveries->map(function (MunicipalityDelivery $delivery): array {
                $counts = $delivery->delivered_at !== null ? MunicipalityCounts::forRound($delivery->round) : null;

                return [
                    'round' => ['id' => $delivery->round->id, 'name' => $delivery->round->name],
                    'due_on' => $delivery->due_on->toDateString(),
                    'overdue' => $delivery->isOverdue(),
                    'delivered_on' => $delivery->delivered_at?->toDateString(),
                    'classes' => $counts !== null ? ($counts['classes'][$delivery->sending_municipality_id] ?? 0) : null,
                    'students' => $counts !== null ? ($counts['students'][$delivery->sending_municipality_id] ?? 0) : null,
                    'upload_url' => route('primar.import.create', $delivery->round, false),
                ];
            })->values()->all(),
        ]);
    }
}
