<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\AccountAdministration;
use App\Http\Controllers\Controller;
use App\Models\MunicipalityDelivery;
use App\Models\SendingMunicipality;
use App\Models\TransitionRound;
use App\Models\User;
use App\Support\RegistrySettings;
use App\Transition\Delivery\InvitationText;
use App\Transition\Delivery\MunicipalityDeliveries;
use App\Transition\RoundStatus;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «1 – Vorbereitung und Planung» › Schulverwaltungen (#157): je aktive Primarschulgemeinde die Konten der
 * Schulverwaltung (Rolle primary_office) und «offen», solange keine Person ein aktives Konto hat oder eingeladen ist.
 * Eingeladen wird über die bestehende Einladung aus P2 (#111) für die neueste nicht abgeschlossene Einschulung, mit
 * Text aus der Vorlage der Einstellungen, vor dem Versand bearbeitbar.
 *
 * Datensparsam: je Konto nur Name und Stand, keine E-Mail-Adresse, kein Datum der letzten Anmeldung. Recht
 * primary_offices.invite an der Route (dieselben Personen sehen die eingeladene Person schon auf der Einschulung).
 */
class PrimaryOfficeController extends Controller
{
    public function index(): Response
    {
        $round = TransitionRound::query()->where('status', '!=', RoundStatus::Closed->value)
            ->orderByDesc('school_year_start')->first();
        $deliveries = $round instanceof TransitionRound
            ? MunicipalityDelivery::query()->where('transition_round_id', $round->id)->get()->keyBy('sending_municipality_id')
            : collect();
        // eine Abfrage für alle Konten, nur die nötigen Spalten
        $accounts = User::query()->where('role', User::PRIMARY_OFFICE)->whereNotNull('sending_municipality_id')
            ->orderBy('name')->get(['id', 'name', 'sending_municipality_id', 'disabled_at', 'last_login_on'])
            ->groupBy('sending_municipality_id');

        $municipalities = SendingMunicipality::query()->whereNull('archived_at')->orderBy('name')->get()
            ->map(function (SendingMunicipality $municipality) use ($accounts, $deliveries): array {
                $list = ($accounts->get($municipality->id) ?? collect())->map(fn (User $user): array => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'status' => ! $user->isActive() ? 'disabled' : ($user->last_login_on === null ? 'invited' : 'active'),
                ])->values()->all();
                $delivery = $deliveries->get($municipality->id);

                return [
                    'id' => $municipality->id,
                    'name' => $municipality->name,
                    'invite_domain' => AccountAdministration::primaryDomain($municipality),
                    'accounts' => $list,
                    'open' => collect($list)->every(fn (array $account): bool => $account['status'] === 'disabled'),
                    'invited_on' => $delivery instanceof MunicipalityDelivery ? $delivery->invited_at->toDateString() : null,
                    'delivered_on' => $delivery instanceof MunicipalityDelivery ? $delivery->delivered_at?->toDateString() : null,
                ];
            })->values()->all();
        [$subject, $text] = InvitationText::template();

        return Inertia::render('verwaltung/schulverwaltungen', [
            'round' => $round instanceof TransitionRound ? [
                'id' => $round->id,
                'name' => $round->name,
                'default_due' => MunicipalityDeliveries::defaultDue($round)->toDateString(),
            ] : null,
            'municipalities' => $municipalities,
            'template' => ['subject' => $subject, 'text' => $text],
            'values' => [
                'schule' => RegistrySettings::school()['name'],
                'kontakt' => (string) config('registry.contact.office'),
            ],
            'limits' => ['subject' => InvitationText::MAX_SUBJECT, 'text' => InvitationText::MAX_TEXT],
        ]);
    }
}
