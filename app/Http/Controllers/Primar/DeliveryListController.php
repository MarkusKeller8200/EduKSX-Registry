<?php

namespace App\Http\Controllers\Primar;

use App\Http\Controllers\Controller;
use App\Models\MunicipalityDelivery;
use App\Models\TransitionRound;
use App\Models\User;
use App\Transition\Delivery\DeliveredLists;
use App\Transition\Delivery\DeliveredState;
use App\Transition\Delivery\MunicipalityDeliveries;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Register «Lernende» und «Personal» der eigenen Schulgemeinde (#1031, DB-Standard RS12), nur auf Abruf und nur per POST. Gemeinde und
 * Lieferung kommen aus dem Konto; fremd, abgeschlossen, abgelaufen und ausgeschaltet ergeben dieselbe Antwort 404.
 */
class DeliveryListController extends Controller
{
    private const HEADERS = ['Cache-Control' => 'no-store, private'];

    public function students(Request $request, TransitionRound $round): JsonResponse
    {
        [$user, $delivery] = $this->open($request, $round);

        return response()->json(DeliveredLists::students($user, $delivery), headers: self::HEADERS);
    }

    public function staff(Request $request, TransitionRound $round): JsonResponse
    {
        [$user, $delivery] = $this->open($request, $round);

        return response()->json(DeliveredLists::staff($user, $delivery), headers: self::HEADERS);
    }

    /** @return array{User, MunicipalityDelivery} */
    private function open(Request $request, TransitionRound $round): array
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $delivery = MunicipalityDeliveries::openFor($user, $round);
        abort_if($delivery === null || ! DeliveredState::readable($delivery), 404);

        return [$user, $delivery];
    }
}
