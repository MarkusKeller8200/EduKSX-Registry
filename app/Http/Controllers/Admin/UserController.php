<?php

namespace App\Http\Controllers\Admin;

use App\Access\AccountAdministration;
use App\Access\RoleRequests;
use App\Access\SubjectAccessRole;
use App\Http\Controllers\Controller;
use App\Models\RoleRequest;
use App\Models\User;
use App\Support\Organization;
use App\Testing\TestMode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administration › Benutzer (#43, Stories A10, A11; KONZEPT-ADMIN AD6–AD9): Liste, Detail, anlegen mit Einladung,
 * Name/E-Mail, Rolle, sperren/entsperren, zweiten Faktor zurücksetzen, Antrag auf Administration bzw. sensible Rolle,
 * Zusatzrolle «Auskunft» beantragen und entziehen (#261). Die Regeln setzt
 * App\Access\AccountAdministration bzw. RoleRequests durch; hier nur Eingaben und Darstellung.
 */
class UserController extends Controller
{
    public function __construct(private readonly AccountAdministration $accounts, private readonly RoleRequests $roleRequests) {}

    public function index(Request $request): Response
    {
        $users = User::query()->with('municipality')->orderBy('name')->get()->map(fn (User $user): array => $this->row($user))->values()->all();
        $open = RoleRequest::query()->with(['target', 'requester'])->where('status', 'pending')
            ->where('expires_at', '>', now())->orderBy('expires_at')->get()
            ->map(fn (RoleRequest $roleRequest): array => $this->requestProps($roleRequest, $request->user()))
            ->values()->all();

        return Inertia::render('admin/benutzer/index', [
            'users' => $users,
            'openRequests' => $open,
            'roles' => $this->roleOptions(),
            'schoolHeadAddressMissing' => RoleRequests::schoolHeadAddress() === null,
            'allowedDomains' => AccountAdministration::allowedDomains(),
            'allowedDomainsMissing' => app()->isProduction() && AccountAdministration::allowedDomains() === [],
        ]);
    }

    /**
     * Offene Rollenanträge zum Bestätigen (Entscheid S4): für alle mit `roles.confirm`, also auch die Schulleitung, die
     * sonst keine Benutzerverwaltung sieht. Nur Name der Zielperson, Rolle, Auftrag und antragstellende Person.
     */
    public function requests(Request $request): Response
    {
        $open = RoleRequest::query()->with(['target', 'requester'])->where('status', 'pending')
            ->where('expires_at', '>', now())->orderBy('expires_at')->get()
            ->map(fn (RoleRequest $roleRequest): array => $this->requestProps($roleRequest, $request->user()))
            ->values()->all();

        return Inertia::render('admin/rollenantraege', [
            'openRequests' => $open,
            'requestDays' => RoleRequests::validDays(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:254', Rule::unique('users', 'email')->where('organization_id', Organization::id())],
            'role' => ['required', Rule::in(array_diff(User::STAFF_ROLES, User::ESCALATING_ROLES))],
        ], [
            'email.unique' => 'Für diese E-Mail-Adresse besteht schon ein Konto.',
            'role.in' => 'Diese Rolle wird nach dem Anlegen über einen Antrag mit zweiter Bestätigung vergeben.',
        ]);
        $user = $this->accounts->create($this->actor($request), (string) $data['name'], (string) $data['email'], (string) $data['role']);

        return redirect()->route('admin.benutzer.show', $user)->with('status', 'Konto angelegt. Die Einladung ist unterwegs.');
    }

    public function show(Request $request, User $user): Response
    {
        $actor = $this->actor($request);
        $requests = RoleRequest::query()->with(['target', 'requester'])->where('target_user_id', $user->id)
            ->latest()->limit(10)->get()
            ->map(fn (RoleRequest $roleRequest): array => $this->requestProps($roleRequest, $actor))->values()->all();

        return Inertia::render('admin/benutzer/show', [
            'account' => $this->row($user) + [
                'is_self' => $actor->is($user),
                'is_protected' => $user->isProtectedAccount(),
                'never_signed_in' => $user->last_login_on === null,
                'protected_until' => $user->protected_until !== null && $user->protected_until->isFuture()
                    ? $user->protected_until->copy()->timezone('Europe/Zurich')->format('d.m.Y, H:i')
                    : null,
            ],
            'roleRequests' => $requests,
            'subjectAccess' => $this->subjectAccessProps($user),
            'roles' => $this->roleOptions(),
            'escalatingRoles' => array_map(fn (string $role): array => ['value' => $role, 'label' => User::ROLE_LABELS[$role]], User::ESCALATING_ROLES),
            'schoolHeadAddressMissing' => RoleRequests::schoolHeadAddress() === null,
            'allowedDomains' => AccountAdministration::allowedDomains(),
            'requestDays' => RoleRequests::validDays(),
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:254', Rule::unique('users', 'email')->where('organization_id', Organization::id())->ignore($user->id)],
        ], ['email.unique' => 'Für diese E-Mail-Adresse besteht schon ein Konto.']);
        $this->accounts->update($this->actor($request), $user, (string) $data['name'], (string) $data['email']);

        return back()->with('status', 'Angaben gespeichert.');
    }

    public function role(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate(['role' => ['required', Rule::in(User::STAFF_ROLES)]]);
        $this->accounts->changeRole($this->actor($request), $user, (string) $data['role']);

        return back()->with('status', 'Rolle geändert.');
    }

    public function disable(Request $request, User $user): RedirectResponse
    {
        $this->accounts->disable($this->actor($request), $user);

        return back()->with('status', 'Konto gesperrt.');
    }

    public function enable(Request $request, User $user): RedirectResponse
    {
        $this->accounts->enable($this->actor($request), $user);

        return back()->with('status', 'Konto entsperrt.');
    }

    public function resetTwoFactor(Request $request, User $user): RedirectResponse
    {
        $this->accounts->resetTwoFactor($this->actor($request), $user);

        return back()->with('status', 'Zweiter Faktor zurückgesetzt. Die Person richtet ihn beim nächsten Anmelden neu ein.');
    }

    public function invitation(Request $request, User $user): RedirectResponse
    {
        $this->accounts->resendInvitation($this->actor($request), $user);

        return back()->with('status', 'Einladung erneut gesendet.');
    }

    public function requestRole(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'role' => ['required', Rule::in(User::REQUESTABLE_ROLES)],
            'mandate_reference' => ['required', 'string', 'max:50', 'regex:'.RoleRequest::REFERENCE_PATTERN],
        ], [
            'mandate_reference.required' => 'Bitte die Referenz des schriftlichen Auftrags angeben.',
            'mandate_reference.max' => 'Die Auftragsreferenz hat höchstens 50 Zeichen.',
            'mandate_reference.regex' => 'Bitte nur die Geschäfts- oder Beschlussnummer angeben (Buchstaben ohne Umlaute, Ziffern, Leerzeichen, Punkt, Schrägstrich, Bindestrich), keine Namen.',
        ]);
        $this->roleRequests->request($this->actor($request), $user, (string) $data['role'], (string) $data['mandate_reference']);

        return back()->with('status', $data['role'] === User::SUBJECT_ACCESS
            ? 'Antrag gestellt. Die Schulleitung muss ihn bestätigen.'
            : 'Antrag gestellt. Eine zweite berechtigte Person muss ihn bestätigen.');
    }

    public function approve(Request $request, RoleRequest $roleRequest): RedirectResponse
    {
        $this->roleRequests->approve($this->actor($request), $roleRequest);

        return back()->with('status', $roleRequest->requested_role === User::SUBJECT_ACCESS
            ? 'Antrag bestätigt. Die Zusatzrolle «Auskunft» gilt ab sofort.'
            : 'Antrag bestätigt. Die Rolle gilt ab sofort.');
    }

    /**
     * Zusatzrolle «Auskunft» entziehen (#261): Rechte nehmen nur ab, daher ohne zweite Person; mit Geschäftsnummer,
     * Protokoll (via=ui) und Mitteilung an Person und Schulleitung (Auflage 928).
     */
    public function revokeSubjectAccess(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'mandate_reference' => ['required', 'string', 'max:50', 'regex:'.RoleRequest::REFERENCE_PATTERN],
        ], [
            'mandate_reference.required' => 'Bitte die Geschäfts- oder Beschlussnummer zum Entzug angeben.',
            'mandate_reference.max' => 'Die Geschäftsnummer hat höchstens 50 Zeichen.',
            'mandate_reference.regex' => 'Bitte nur die Geschäfts- oder Beschlussnummer angeben (Buchstaben ohne Umlaute, Ziffern, Leerzeichen, Punkt, Schrägstrich, Bindestrich), keine Namen.',
        ]);
        $actor = $this->actor($request);
        if ($actor->is($user)) {
            throw ValidationException::withMessages(['subject_access' => 'Über die Zusatzrolle des eigenen Kontos entscheidet eine andere Person.']);
        }
        $denial = TestMode::denial($actor, $user);
        if ($denial !== null) {
            throw ValidationException::withMessages(['subject_access' => $denial]);
        }
        // in der Transaktion gesperrt neu geladen und geprüft; Mitteilung erst nach dem Commit (SubjectAccessRole::revoke)
        if (! SubjectAccessRole::revoke($user, 'ui', trim((string) $data['mandate_reference']), AccountAdministration::actor($actor))) {
            throw ValidationException::withMessages(['subject_access' => 'Das Konto hat die Zusatzrolle «Auskunft» nicht.']);
        }

        return back()->with('status', 'Zusatzrolle «Auskunft» entzogen.');
    }

    public function reject(Request $request, RoleRequest $roleRequest): RedirectResponse
    {
        $this->roleRequests->reject($this->actor($request), $roleRequest);

        return back()->with('status', 'Antrag abgelehnt bzw. zurückgezogen.');
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }

    /** @return array<string, mixed> */
    private function row(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            // Primar-Verwaltung mit ihrer Gemeinde (#111); die Rolle ändert sich nur über die Einladung (Auflage 253)
            // Zusatzrolle «Auskunft» (#23, Auflage 949) sichtbar; vergeben per Vier-Augen-Antrag (#261), Befehl nur Notweg
            'role_label' => (User::ROLE_LABELS[$user->role] ?? $user->role).($user->isPrimaryOffice() && $user->municipality !== null ? ' – '.$user->municipality->name : '')
                .($user->hasSubjectAccess() ? ' + '.User::ROLE_LABELS[User::SUBJECT_ACCESS] : ''),
            // Super-Testperson (Auflage 412): Rolle ebenfalls fest
            'role_fixed' => $user->isPrimaryOffice() || $user->role === User::TEST_ALL,
            'two_factor' => $user->hasTwoFactor(),
            'disabled' => ! $user->isActive(),
            // Kennzeichen und Filter «Auskunft» in der Liste (#261, Nachweis 949); die Seite verlangt users.manage
            'subject_access' => $user->hasSubjectAccess(),
            'last_login_on' => $user->last_login_on?->toDateString(),
        ];
    }

    /** @return array<string, mixed> */
    private function requestProps(RoleRequest $roleRequest, mixed $actor): array
    {
        $actorId = $actor instanceof User ? $actor->id : null;
        $open = $roleRequest->isOpen();
        $blocked = $actor instanceof User && RoleRequests::approverBlockReason($actor, $roleRequest) !== null;
        $confirms = $actor instanceof User && Gate::forUser($actor)->allows('roles.confirm');
        $headConfirms = $actor instanceof User && RoleRequests::confirmsSubjectAccess($actor);
        $isRequester = $actorId !== null && $actorId === $roleRequest->requested_by_id;
        $status = $roleRequest->status === 'pending' && ! $open ? 'expired' : $roleRequest->status;
        $subjectAccess = $roleRequest->requested_role === User::SUBJECT_ACCESS;
        // Auflage 926: die Zusatzrolle «Auskunft» bestätigt nur die Schulleitung Sek
        $confirmsThis = $confirms && (! $subjectAccess || $headConfirms);

        return [
            'id' => $roleRequest->id,
            'target_id' => $roleRequest->target_user_id,
            'target_name' => $roleRequest->target->name,
            // Zusatzrolle «Auskunft» mit der Hauptrolle, zu der sie gilt (#261)
            'role_label' => $subjectAccess
                ? 'Zusatzrolle «Auskunft» (zur Rolle '.(User::ROLE_LABELS[$roleRequest->previous_role] ?? $roleRequest->previous_role).')'
                : (User::ROLE_LABELS[$roleRequest->requested_role] ?? $roleRequest->requested_role),
            'mandate_reference' => $roleRequest->mandate_reference,
            'requester_name' => $roleRequest->requester !== null ? $roleRequest->requester->name : '–',
            'status' => $status,
            'expires_at' => $this->date($roleRequest->expires_at),
            'can_approve' => $open && $confirmsThis && ! $blocked && ! $isRequester && $actorId !== $roleRequest->target_user_id,
            'can_reject' => $open && ($confirms || $isRequester) && $actorId !== $roleRequest->target_user_id,
        ];
    }

    /**
     * Zusatzrolle «Auskunft» auf der Kontoseite (#261): seit wann, ob wirksam, ob beantragbar (sonst Grund) und ob ein
     * Antrag offen ist (dann sperrt er jeden zweiten Antrag für das Konto).
     *
     * @return array<string, mixed>
     */
    private function subjectAccessProps(User $user): array
    {
        return [
            'since' => $user->subject_access_at?->copy()->timezone('Europe/Zurich')->format('d.m.Y'),
            'effective' => $user->hasSubjectAccess(),
            'denial' => SubjectAccessRole::denialReason($user),
            'pending_request' => RoleRequest::query()->where('target_user_id', $user->id)->where('status', 'pending')
                ->where('expires_at', '>', now())->exists(),
        ];
    }

    private function date(?Carbon $value): ?string
    {
        return $value?->toDateString();
    }

    /** @return list<array{value: string, label: string}> */
    private function roleOptions(): array
    {
        return array_map(
            fn (string $role): array => ['value' => $role, 'label' => User::ROLE_LABELS[$role]],
            array_values(array_diff(User::STAFF_ROLES, User::ESCALATING_ROLES)),
        );
    }
}
