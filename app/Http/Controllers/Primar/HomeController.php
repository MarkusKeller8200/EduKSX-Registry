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
 * Einschulungen mit Frist und Stand (nur Zahlen der eigenen Gemeinde, Auflage 250); nach dem Hochladen Kinder ohne
 * Klasse, BISTA-Lücken und «abgeschlossen» (#159 Teil B). Kinder sowie Schulhäuser und Klassen lassen sich auch vor
 * dem ersten Hochladen von Hand erfassen (#180).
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
                    'unassigned' => $counts !== null ? ($counts['unassigned'][$delivery->sending_municipality_id] ?? 0) : null,
                    'bista_incomplete' => $counts !== null ? ($counts['bista_incomplete'][$delivery->sending_municipality_id] ?? 0) : null,
                    'completed_on' => $delivery->completed_at?->toDateString(),
                    'upload_url' => route('primar.import.create', $delivery->round, false),
                    // auch vor dem ersten Hochladen: Kinder von Hand erfassen (#180)
                    'students_url' => route('primar.kinder', $delivery->round, false),
                    'classes_url' => route('primar.klassen', $delivery->round, false),
                ];
            })->values()->all(),
        ]);
    }
}
