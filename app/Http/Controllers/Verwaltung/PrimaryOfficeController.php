<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\AccountAdministration;
use App\Access\AccountRights;
use App\Access\Ident\IdentRoles;
use App\Access\PrimaryStaff;
use App\Access\RoleModel;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Primar\MunicipalityController;
use App\Mail\Templates\MailTemplates;
use App\Models\MunicipalityDelivery;
use App\Models\SendingMunicipality;
use App\Models\TransitionRound;
use App\Models\User;
use App\Transition\Delivery\InvitationText;
use App\Transition\Delivery\MunicipalityDeliveries;
use EduKSX\Core\Auth\PasswordRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «Vorbereitung und Planung» › Schulen erfassen (#157, #158): je Primarschulgemeinde Name, Domain, Funktionsadresse
 * und Telefon, dazu die Konten der
 * Schulverwaltung (Rolle primary_office) und «offen», solange keine Person ein aktives Konto hat oder eingeladen ist.
 * Eingeladen wird über die bestehende Einladung aus P2 (#111) für die neueste offene Einschulung (#510), mit
 * Text aus der Vorlage der Einstellungen, vor dem Versand bearbeitbar.
 *
 * Datensparsam: je Konto nur Name, Stand und Admin, keine E-Mail-Adresse, kein Datum der letzten Anmeldung; nur bei
 * «wartet auf Bestätigung» E-Mail und Funktion, um die Identität zu prüfen (#159, Auflage 430). Recht
 * organizations.write an der Route (admin, Schulverwaltung Sek); Einladen, Bestätigen, Ablehnen und Admin setzen
 * zusätzlich mit primary_offices.invite und frischem zweitem Faktor.
 */
class PrimaryOfficeController extends Controller
{
    public function __construct(private readonly PrimaryStaff $staff) {}

    public function index(): Response
    {
        $round = TransitionRound::query()->accessible()
            ->orderByDesc('school_year_start')->first();
        $deliveries = $round instanceof TransitionRound
            ? MunicipalityDelivery::query()->where('transition_round_id', $round->id)->get()->keyBy('sending_municipality_id')
            : collect();
        // eine Abfrage für alle Konten, nur die nötigen Spalten
        $accounts = AccountRights::primaryOffices()->whereNotNull('sending_municipality_id')
            ->with('primaryProfile')
            ->orderBy('name')->get(['id', 'organization_id', 'name', 'email', 'role', 'role_changed_at', 'is_test_persona', 'created_at', 'sending_municipality_id', 'disabled_at', 'last_login_on', 'email_unconfirmed_since'])
            ->groupBy('sending_municipality_id');

        // aktive zuerst (Reihenfolge, Name), archivierte am Schluss
        $municipalities = SendingMunicipality::query()->orderByRaw('archived_at is not null')->orderBy('sort_order')->orderBy('name')->get()
            ->map(function (SendingMunicipality $municipality) use ($accounts, $deliveries): array {
                $list = ($accounts->get($municipality->id) ?? collect())->map(function (User $user): array {
                    $status = MunicipalityController::status($user);
                    $account = [
                        'id' => $user->id,
                        'name' => $user->name,
                        'status' => $status,
                        'admin' => $user->isPrimaryOfficeAdmin(),
                        'dormant' => RoleModel::dormant($user),
                        // Funktion nur in der eigenen Sitzung bekannt (#433 P6)
                        'ident' => AccountRights::managedInIdent($user),
                    ];
                    // wartet auf Bestätigung: E-Mail und Funktion, um die Identität zu prüfen (Auflage 430)
                    if ($status === 'pending') {
                        $account['email'] = $user->email;
                        $account['function_title'] = $user->primaryProfile?->function_title;
                    }

                    return $account;
                })->values()->all();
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
                        && collect($list)->every(fn (array $account): bool => in_array($account['status'], ['disabled', 'pending'], true)),
                    // Einladung macht die Person zum Admin, solange die Gemeinde keinen aktiven Admin hat (#159)
                    'will_be_admin' => ! RoleModel::active() && ! collect($list)->contains(fn (array $account): bool => $account['admin'] && in_array($account['status'], ['active', 'invited', 'unconfirmed'], true)),
                    'invited_on' => $delivery instanceof MunicipalityDelivery && $delivery->ended_at === null ? $delivery->invited_at->toDateString() : null,
                    'delivered_on' => $delivery instanceof MunicipalityDelivery ? $delivery->delivered_at?->toDateString() : null,
                ];
            })->values()->all();
        [$subject, $text] = InvitationText::template();

        return Inertia::render('verwaltung/schulen/index', [
            'assignmentsOnly' => RoleModel::active(),
            // EduKSX-Ident führt die Schule: keine neuen Konten hier (#432)
            'accountsFromIdent' => IdentRoles::leads(),
            'round' => $round instanceof TransitionRound ? [
                'id' => $round->id,
                'name' => $round->name,
                'default_due' => MunicipalityDeliveries::defaultDue($round)->toDateString(),
            ] : null,
            'municipalities' => $municipalities,
            'template' => ['subject' => $subject, 'text' => $text],
            'values' => [
                ...MailTemplates::schoolValues(),
                'signatur' => MailTemplates::secondarySignature(),
            ],
            'limits' => ['subject' => InvitationText::MAX_SUBJECT, 'text' => InvitationText::MAX_TEXT],
        ]);
    }

    /** Konto direkt anlegen (#593), auch ohne eröffnete Einschulung; aktiv erst nach der Bestätigung der Adresse. */
    public function store(Request $request, string $municipality, AccountAdministration $accounts): RedirectResponse
    {
        $target = SendingMunicipality::query()->findOrFail($municipality);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:254'],
            'initial_password' => ['required', 'string', PasswordRules::rule(true)],
        ], ['initial_password.required' => 'Bitte ein Startpasswort eingeben oder erzeugen.']);
        $accounts->createPrimaryOffice($this->actor($request), $target, (string) $data['name'], (string) $data['email'], (string) $data['initial_password']);

        return back()->with('status', 'Konto angelegt. Die Person erhält eine E-Mail und bestätigt damit ihre Adresse; bitte das Startpasswort separat übergeben.');
    }

    /** Bestätigung der Adresse erneut senden (#593). */
    public function confirmation(Request $request, string $user, AccountAdministration $accounts): RedirectResponse
    {
        $accounts->resendConfirmation($this->actor($request), $this->account($user));

        return back()->with('status', 'Bestätigung erneut gesendet.');
    }

    /** Wartende Person bestätigen (#159 Teil A): Konto entsperren, Einladung mit Passwort-Link. */
    public function confirm(Request $request, string $user): RedirectResponse
    {
        $target = $this->account($user);
        $this->staff->confirm($this->actor($request), $target);

        return back()->with('status', $target->name.' bestätigt; die Einladung ist unterwegs.');
    }

    /** Wartende Person ablehnen: Konto und Angaben löschen. */
    public function reject(Request $request, string $user): RedirectResponse
    {
        $target = $this->account($user);
        $this->staff->reject($this->actor($request), $target);

        return back()->with('status', 'Abgelehnt; das Konto ist gelöscht.');
    }

    /** «Admin» setzen bzw. entziehen (Auflage 432: nur die Schulverwaltung Sek). */
    public function admin(Request $request, string $user): RedirectResponse
    {
        $data = $request->validate(['admin' => ['required', 'boolean']]);
        $target = $this->account($user);
        $this->staff->setAdmin($this->actor($request), $target, (bool) $data['admin']);

        return back()->with('status', (bool) $data['admin'] ? $target->name.' ist jetzt Admin.' : $target->name.' ist nicht mehr Admin.');
    }

    private function account(string $id): User
    {
        return AccountRights::primaryOffices()->whereNotNull('sending_municipality_id')
            ->whereKey($id)->firstOrFail();
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }
}
