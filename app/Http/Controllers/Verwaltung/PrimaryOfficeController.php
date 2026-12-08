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
 * «1 – Vorbereitung und Planung» › Schulen erfassen (#157, #158): je Primarschulgemeinde Name, Domain, Funktionsadresse
 * und Telefon, dazu die Konten der
 * Schulverwaltung (Rolle primary_office) und «offen», solange keine Person ein aktives Konto hat oder eingeladen ist.
 * Eingeladen wird über die bestehende Einladung aus P2 (#111) für die neueste nicht abgeschlossene Einschulung, mit
 * Text aus der Vorlage der Einstellungen, vor dem Versand bearbeitbar.
 *
 * Datensparsam: je Konto nur Name und Stand, keine E-Mail-Adresse, kein Datum der letzten Anmeldung. Recht
 * organizations.write an der Route (admin, Schulverwaltung Sek); Einladen zusätzlich mit primary_offices.invite.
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

        // aktive zuerst (Reihenfolge, Name), archivierte am Schluss
        $municipalities = SendingMunicipality::query()->orderByRaw('archived_at is not null')->orderBy('sort_order')->orderBy('name')->get()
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
                    'domain' => $municipality->domain,
                    'contact_email' => $municipality->contact_email,
                    'contact_phone' => $municipality->contact_phone,
                    'archived' => $municipality->archived_at !== null,
                    'invite_domain' => AccountAdministration::primaryDomain($municipality),
                    'accounts' => $list,
                    'open' => $municipality->archived_at === null
                        && collect($list)->every(fn (array $account): bool => $account['status'] === 'disabled'),
                    'invited_on' => $delivery instanceof MunicipalityDelivery ? $delivery->invited_at->toDateString() : null,
                    'delivered_on' => $delivery instanceof MunicipalityDelivery ? $delivery->delivered_at?->toDateString() : null,
                ];
            })->values()->all();
        [$subject, $text] = InvitationText::template();

        return Inertia::render('verwaltung/schulen/index', [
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
