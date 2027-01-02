<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\AccountRights;
use App\Access\RoleRequests;
use App\Http\Controllers\Controller;
use App\Models\DeliveryReviewGrant;
use App\Models\MunicipalityDelivery;
use App\Models\RoleRequest;
use App\Models\SendingMunicipality;
use App\Models\User;
use App\Transition\Delivery\DeliveredState;
use App\Transition\Delivery\DeliveryReviewRoles;
use App\Transition\Delivery\DeliveryReviews;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Schulgemeinde › Freigaben (#1031, DB-Standard RS12, Auflagen 2726–2728): geschützte Angaben und Excel-Dateien in den Listen einer
 * Primarschulgemeinde je Konto beantragen und beenden; bestätigen und ablehnen auf «Rollenanträge». Regeln in {@see DeliveryReviews}.
 */
class DeliveryReviewController extends Controller
{
    public function index(Request $request, SendingMunicipality $municipality): Response
    {
        $accounts = AccountRights::primaryOffices()->where('sending_municipality_id', $municipality->id)->orderBy('name')->get();
        $deliveries = MunicipalityDelivery::query()->where('sending_municipality_id', $municipality->id)->whereNull('ended_at')->with(['round', 'municipality'])->orderBy('due_on')->get()
            ->filter(DeliveredState::readable(...));
        $grants = DeliveryReviewGrant::query()->whereIn('municipality_delivery_id', $deliveries->modelKeys())->with(['target', 'requester', 'delivery.round'])->latest()->get();
        $user = $this->user($request);

        return Inertia::render('verwaltung/schulen/freigaben', [
            'municipality' => ['id' => $municipality->id, 'name' => $municipality->name],
            'back' => $user->can('organizations.write') ? ['href' => route('verwaltung.schulen.show', $municipality, false), 'label' => $municipality->name]
                : ['href' => route('admin.benutzer.index', absolute: false), 'label' => 'Benutzer'],
            'groups' => self::options(),
            'deliveries' => $deliveries->map(fn (MunicipalityDelivery $d): array => [
                'id' => $d->id, 'name' => $d->round->name,
                'accounts' => $accounts->map(fn (User $a): array => ['id' => $a->id, 'name' => $a->name, 'blocked' => DeliveryReviews::accountBlockReason($a, $d)])->values()->all(),
            ])->values()->all(),
            'grants' => $grants->map(fn (DeliveryReviewGrant $g): array => self::props($g, $user))->values()->all(),
            'request_days' => RoleRequests::validDays(),
            'unavailable' => DeliveryReviewRoles::unavailable(),
        ]);
    }

    public function store(Request $request, SendingMunicipality $municipality, DeliveryReviews $reviews): RedirectResponse
    {
        $data = $request->validate([
            'delivery_id' => ['required', 'uuid', Rule::exists('municipality_deliveries', 'id')->where('organization_id', $municipality->organization_id)->where('sending_municipality_id', $municipality->id)],
            'user_id' => ['required', 'uuid', Rule::exists('users', 'id')->where('organization_id', $municipality->organization_id)->where('sending_municipality_id', $municipality->id)],
            'groups' => ['required', 'array', 'max:5'],
            'groups.*' => ['string', 'distinct', Rule::in(array_keys(DeliveryReviews::GROUPS))],
            'mandate_reference' => ['required', 'string', 'min:3', 'max:50', 'regex:'.RoleRequest::REFERENCE_PATTERN, 'regex:'.SubjectAccessController::REFERENCE_DIGIT],
            'identity' => ['accepted'],
        ], [
            'groups.required' => 'Bitte mindestens eine Angabe wählen.',
            'mandate_reference.regex' => 'Bitte nur die Geschäftsnummer angeben (mit mindestens einer Ziffer), keine Namen.',
            'identity.accepted' => 'Bitte zuerst über einen zweiten Weg prüfen, dass die Anfrage von dieser Person kommt.',
        ]);
        $reviews->request($this->user($request), User::query()->whereKey($data['user_id'])->firstOrFail(), MunicipalityDelivery::query()->whereKey($data['delivery_id'])->firstOrFail(),
            array_values($data['groups']), (string) $data['mandate_reference']);

        return back()->with('status', 'Beantragt. Die Freigabe gilt erst, wenn eine zweite Person sie bestätigt.');
    }

    public function destroy(Request $request, SendingMunicipality $municipality, DeliveryReviewGrant $grant, DeliveryReviews $reviews): RedirectResponse
    {
        abort_unless($grant->delivery->sending_municipality_id === $municipality->id, 404);
        $user = $this->user($request);
        $pending = $grant->status === 'pending';
        $pending ? $reviews->reject($user, $grant) : $reviews->end($user, $grant);

        return back()->with('status', $pending ? 'Antrag zurückgezogen.' : 'Freigabe beendet.');
    }

    public function approve(Request $request, DeliveryReviewGrant $grant, DeliveryReviews $reviews): RedirectResponse
    {
        $reviews->approve($this->user($request), $grant);

        return redirect()->route('admin.rollenantraege.index')->with('status', 'Freigabe bestätigt. Sie gilt ab sofort bis zum Ende der Lieferung.');
    }

    public function reject(Request $request, DeliveryReviewGrant $grant, DeliveryReviews $reviews): RedirectResponse
    {
        $reviews->reject($this->user($request), $grant);

        return redirect()->route('admin.rollenantraege.index')->with('status', 'Antrag abgelehnt.');
    }

    /**
     * Offene Anträge für die Seite «Rollenanträge».
     *
     * @return list<array<string, mixed>>
     */
    public static function open(User $user): array
    {
        return array_values(DeliveryReviewGrant::query()->where('status', 'pending')->where('expires_at', '>', now())->with(['target', 'requester', 'delivery.round', 'delivery.municipality'])->orderBy('expires_at')->get()
            ->map(fn (DeliveryReviewGrant $g): array => self::props($g, $user) + ['municipality' => $g->delivery->municipality->name])->all());
    }

    /** @return array<string, mixed> */
    private static function props(DeliveryReviewGrant $grant, User $user): array
    {
        $open = $grant->isOpen();
        $blocked = $open && $user->id !== $grant->requested_by_id ? DeliveryReviews::approverBlockReason($user, $grant) : null;

        return [
            'id' => $grant->id,
            'name' => $grant->target->name,
            'round' => $grant->delivery->round->name,
            'groups' => array_map(fn (string $group): string => DeliveryReviews::GROUPS[$group][0], $grant->groups),
            'reference' => $grant->mandate_reference,
            'requester_name' => $grant->requester !== null ? $grant->requester->name : '–',
            'status' => $grant->status === 'pending' && ! $open ? 'expired' : $grant->status,
            'expires_at' => $grant->expires_at->toDateString(),
            'can_approve' => $open && $user->id !== $grant->requested_by_id && $blocked === null,
            'approve_blocked' => $blocked,
            'can_reject' => $open && DeliveryReviews::canReject($user, $grant),
            'can_end' => $grant->status === 'approved',
        ];
    }

    /** @return list<array{value: string, label: string}> */
    private static function options(): array
    {
        return array_map(fn (string $key, array $group): array => ['value' => $key, 'label' => $group[0]], array_keys(DeliveryReviews::GROUPS), array_values(DeliveryReviews::GROUPS));
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
