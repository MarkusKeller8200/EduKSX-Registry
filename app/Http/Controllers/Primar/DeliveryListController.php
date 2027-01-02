<?php

namespace App\Http\Controllers\Primar;

use App\Auth\PurposeConfirmation;
use App\Http\Controllers\Controller;
use App\Models\MunicipalityDelivery;
use App\Models\TransitionRound;
use App\Models\User;
use App\Transition\Delivery\DeliveredLists;
use App\Transition\Delivery\DeliveredState;
use App\Transition\Delivery\DeliveryReviews;
use App\Transition\Delivery\MunicipalityDeliveries;
use App\Transition\Lists\PersonFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Register «Lernende» und «Personal» der eigenen Schulgemeinde (#1031, DB-Standard RS12), nur auf Abruf und nur per POST. Gemeinde und
 * Lieferung kommen aus dem Konto; fremd, abgeschlossen, abgelaufen und ausgeschaltet ergeben dieselbe Antwort 404.
 *
 * Geschützte Angaben und Excel-Dateien nur mit wirksamer Freigabe ({@see DeliveryReviews}) und einer neuen Bestätigung mit dem zweiten
 * Faktor, die an Anzeige oder Datei, Liste, Lieferung und Gruppen gebunden ist. Ohne Freigabe 403, vor der Frage nach dem Code.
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

    public function protected(Request $request, TransitionRound $round): JsonResponse
    {
        [$user, $delivery] = $this->open($request, $round);
        $groups = array_values(array_diff(DeliveryReviews::rights($user, $delivery), ['export']));
        abort_if($groups === [], 403);
        $purpose = "delivery.students.view:{$delivery->id}:".implode(',', $groups);
        if (! PurposeConfirmation::consume($request, $purpose)) {
            return PurposeConfirmation::ask($request, $purpose);
        }
        abort_unless(DeliveryReviews::confirmed($user, $delivery, $groups), 403);

        return response()->json(DeliveredLists::protected($user, $delivery, $groups), headers: self::HEADERS);
    }

    public function exportStudents(Request $request, TransitionRound $round): Response|JsonResponse
    {
        [$user, $delivery] = $this->open($request, $round);
        $data = $request->validate([
            'groups' => ['present', 'array', 'max:10'],
            'groups.*' => ['string', 'distinct', Rule::in(array_keys(DeliveredState::SECRET))],
        ]);
        $rights = DeliveryReviews::rights($user, $delivery);
        $groups = array_values(array_intersect(array_keys(DeliveredState::SECRET), $data['groups']));
        abort_unless(array_diff(['export', ...$groups], $rights) === [], 403);
        $purpose = "delivery.students.export:{$delivery->id}:".implode(',', $groups);
        if (! PurposeConfirmation::consume($request, $purpose)) {
            return PurposeConfirmation::ask($request, $purpose);
        }
        abort_unless(DeliveryReviews::confirmed($user, $delivery, ['export', ...$groups]), 403);

        return PersonFile::response('Lernende', 'lernende', $round, DeliveredLists::students($user, $delivery, 'export', $groups));
    }

    public function exportStaff(Request $request, TransitionRound $round): Response|JsonResponse
    {
        [$user, $delivery] = $this->open($request, $round);
        abort_unless(in_array('export', DeliveryReviews::rights($user, $delivery), true), 403);
        $purpose = "delivery.staff.export:{$delivery->id}";
        if (! PurposeConfirmation::consume($request, $purpose)) {
            return PurposeConfirmation::ask($request, $purpose);
        }
        abort_unless(DeliveryReviews::confirmed($user, $delivery, ['export']), 403);

        return PersonFile::response('Personal', 'personal', $round, DeliveredLists::staff($user, $delivery, 'export'));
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
