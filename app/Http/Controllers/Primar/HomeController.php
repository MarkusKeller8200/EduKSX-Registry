<?php

namespace App\Http\Controllers\Primar;

use App\Http\Controllers\Controller;
use App\Models\ImportRun;
use App\Models\MunicipalityDelivery;
use App\Models\User;
use App\Statistics\PrimaryStatistics;
use App\Transition\Delivery\MunicipalityDeliveries;
use App\Transition\Delivery\PrimaryDeliveryState;
use App\Transition\ImportStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Startseite der Schulverwaltung einer Primarschulgemeinde (#111): Lieferaufträge der eigenen Gemeinde in offenen
 * Einschulungen mit Frist und Stand (nur Zahlen der eigenen Gemeinde, Auflage 250); nach dem Hochladen Kinder ohne
 * Klasse, BISTA-Lücken und «abgeschlossen» (#159 Teil B). Kinder sowie Schulhäuser und Klassen lassen sich auch vor
 * dem ersten Hochladen von Hand erfassen (#180). Der Stand je Einschulung ({@see PrimaryDeliveryState}, #903) bestimmt die
 * hervorgehobene Aktion.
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
        $deliveries = MunicipalityDeliveries::grantedTo($user);

        return Inertia::render('primar/start', [
            'municipality' => $municipality?->name,
            'deliveries' => $deliveries->map(function (MunicipalityDelivery $delivery) use ($user): array {
                // gleiche Bezugsmenge wie Kinderliste und Statistik (#564, Auflage 1565)
                $counts = $delivery->delivered_at !== null ? PrimaryStatistics::counts($delivery) : null;
                // ein angefangener Import zählt nur vor der ersten Lieferung als «in Bearbeitung»
                $open = $delivery->delivered_at === null && ! $delivery->isExpired() ? self::openImport($user, $delivery) : null;

                return [
                    'round' => ['id' => $delivery->round->id, 'name' => $delivery->round->name],
                    'due_on' => $delivery->due_on->toDateString(),
                    'state' => PrimaryDeliveryState::of($delivery, $counts['bista_incomplete'] ?? 0, $open !== null)->value,
                    'delivered_on' => $delivery->delivered_at?->toDateString(),
                    'classes' => $counts['classes'] ?? null,
                    'students' => $counts['students'] ?? null,
                    'unassigned' => $counts['unassigned'] ?? null,
                    'bista_incomplete' => $counts['bista_incomplete'] ?? null,
                    'expired' => $delivery->isExpired(),
                    'completed_on' => $delivery->completed_at?->toDateString(),
                    // angefangenen Import fortsetzen statt neu beginnen
                    'continue_url' => $open === null ? null
                        : route($open->status === ImportStatus::Mapping ? 'primar.import.mapping' : 'primar.import.preview', $open, false),
                    'upload_url' => route('primar.import.create', $delivery->round, false),
                    // auch vor dem ersten Hochladen: Kinder von Hand erfassen (#180)
                    'students_url' => route('primar.kinder', $delivery->round, false),
                    'classes_url' => route('primar.klassen', $delivery->round, false),
                ];
            })->values()->all(),
        ]);
    }

    /** Letzter angefangener Import dieser Einschulung, nur von Konten der eigenen Gemeinde (Auflage 250). */
    private static function openImport(User $user, MunicipalityDelivery $delivery): ?ImportRun
    {
        return ImportRun::query()->where('transition_round_id', $delivery->transition_round_id)
            ->where('sending_municipality_id', $delivery->sending_municipality_id)
            ->whereIn('status', [ImportStatus::Mapping, ImportStatus::Preview])
            ->whereIn('started_by_id', User::query()->where('sending_municipality_id', $user->sending_municipality_id)->get()
                ->filter(fn (User $person): bool => $person->isPrimaryOffice())->modelKeys())
            ->latest()->first();
    }

    /**
     * Feste Menüadresse (Kinder, Schulhäuser und Klassen, Liste hochladen) → Seite des Lieferauftrags der eigenen
     * Gemeinde mit der nächsten Frist in einer offenen Einschulung; ohne Lieferauftrag die Übersicht.
     */
    public function go(Request $request, string $part): RedirectResponse
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(403);
        }
        $delivery = MunicipalityDeliveries::grantedTo($user)->first();
        if ($delivery === null) {
            return redirect()->route('primar.index');
        }

        return redirect(match ($part) {
            'kinder' => route('primar.kinder', $delivery->transition_round_id, false),
            'klassen' => route('primar.klassen', $delivery->transition_round_id, false),
            default => route('primar.import.create', $delivery->transition_round_id, false),
        });
    }
}
