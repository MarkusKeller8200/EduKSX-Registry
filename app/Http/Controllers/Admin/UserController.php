<?php

namespace App\Http\Controllers\Admin;

use App\Access\AccountAdministration;
use App\Access\AccountDisclosure;
use App\Access\AccountErasure;
use App\Access\AccountLog;
use App\Access\AccountRank;
use App\Access\AccountRights;
use App\Access\AuditHoldArea;
use App\Access\Ident\IdentAbsence;
use App\Access\Ident\IdentHeld;
use App\Access\Ident\IdentLinks;
use App\Access\Ident\IdentReopening;
use App\Access\Ident\IdentReturn;
use App\Access\Ident\IdentRoles;
use App\Access\RegistryAccounts;
use App\Access\RoleModel;
use App\Access\RoleRequests;
use App\Access\SubjectAccessRole;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Verwaltung\DeliveryReviewController;
use App\Models\RoleRequest;
use App\Models\User;
use App\Support\Features;
use App\Support\Organization;
use App\Testing\TestMode;
use App\Transition\Access\LeadAccounts;
use EduKSX\Core\Accounts\AccountManagement;
use EduKSX\Core\Accounts\AccountRights as CoreAccountRights;
use EduKSX\Core\Accounts\FactorReset;
use EduKSX\Core\Accounts\RequestCheck;
use EduKSX\Core\Auth\PasswordRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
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
    public function __construct(private readonly AccountAdministration $accounts, private readonly RoleRequests $roleRequests, private readonly AccountErasure $erasure) {}

    public function index(Request $request): Response
    {
        $held = IdentHeld::open();
        $paused = IdentAbsence::open();
        $users = User::query()->personal()->with('municipality')->orderBy('name')->get()->map(fn (User $user): array => $this->row($user, $held, $paused))->values()->all();
        $open = RoleRequest::query()->with(['target', 'requester'])->where('status', 'pending')
            ->where('expires_at', '>', now())->orderBy('expires_at')->get()
            ->map(fn (RoleRequest $roleRequest): array => $this->requestProps($roleRequest, $request->user()))
            ->values()->all();

        return Inertia::render('admin/benutzer/index', [
            'users' => $users,
            'openRequests' => $open,
            // zweiter Faktor geschützter Konten: entschieden wird auf der Kontoseite (#532)
            'factorResets' => ! AccountRights::has($this->actor($request), CoreAccountRights::RESET_FACTOR) ? [] : FactorReset::query()->where('organization_id', Organization::id())->where('status', 'pending')->where('expires_at', '>', now())->orderBy('expires_at')->get()
                ->map(fn (FactorReset $reset): array => ['id' => $reset->account_id, 'name' => User::query()->whereKey($reset->account_id)->value('name') ?? '–', 'expires_at' => $reset->expires_at->copy()->timezone('Europe/Zurich')->format('d.m.Y, H:i')])->values()->all(),
            // Öffnen nach Prüfung (#484): entschieden wird auf der Kontoseite
            'reopeningRequests' => User::query()->whereNotNull('reopening_requested_at')->orderBy('reopening_requested_at')->get()->filter(IdentReopening::isRequested(...))
                ->map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name, 'expires_at' => IdentReopening::expiresAt($user)?->copy()->timezone('Europe/Zurich')->format('d.m.Y, H:i')])->values()->all(),
            'roles' => $this->roleOptions(),
            'assignmentsOnly' => RoleModel::active(),
            'functionsHint' => RoleModel::moved(),
            'accountsFromIdent' => IdentRoles::leads(),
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

        $actor = $this->actor($request);
        $deletions = User::query()->whereNotNull('deletion_requested_at')->orderBy('deletion_requested_at')->get()
            ->filter(AccountErasure::isRequested(...))
            ->map(fn (User $user): array => $this->deletionRequestProps($user, $actor))->values()->all();

        return Inertia::render('admin/rollenantraege', [
            'openRequests' => $open,
            'deletionRequests' => $deletions,
            // Geschützte Angaben in den Listen einer Schulgemeinde (#1031)
            'reviewRequests' => Features::deliveryListsProtected() ? DeliveryReviewController::open($actor) : [],
            'requestDays' => RoleRequests::validDays(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:254', Rule::unique('users', 'email')->where('organization_id', Organization::id())],
            'role' => ['required', Rule::in(array_diff(User::STAFF_ROLES, User::ESCALATING_ROLES))],
            'direct' => ['sometimes', 'boolean'],
            'initial_password' => ['exclude_unless:direct,true', 'required', 'string', PasswordRules::rule(true)],
        ], [
            'initial_password.required' => 'Bitte ein Startpasswort eingeben oder erzeugen.',
            'email.unique' => 'Für diese E-Mail-Adresse besteht schon ein Konto.',
            'role.in' => 'Diese Rolle wird nach dem Anlegen über einen Antrag mit zweiter Bestätigung vergeben.',
        ]);
        $user = $this->accounts->create($this->actor($request), (string) $data['name'], (string) $data['email'], (string) $data['role'], isset($data['initial_password']) ? (string) $data['initial_password'] : null);

        return redirect()->route('admin.benutzer.show', $user)->with('status', $user->isUnconfirmed()
            ? 'Konto angelegt. Die Person erhält eine E-Mail und bestätigt damit ihre Adresse; bitte das Startpasswort separat übergeben.'
            : 'Konto angelegt. Die Einladung ist unterwegs.');
    }

    public function show(Request $request, User $user): Response
    {
        $actor = $this->actor($request);
        $requests = RoleRequest::query()->with(['target', 'requester'])->where('target_user_id', $user->id)
            ->latest()->limit(10)->get()
            ->map(fn (RoleRequest $roleRequest): array => $this->requestProps($roleRequest, $actor))->values()->all();

        return Inertia::render('admin/benutzer/show', [
            'account' => $this->row($user, IdentHeld::open(), IdentAbsence::open()) + [
                // seither nur für den Halt angemeldet: nur dessen Seiten offen (#508)
                'ident_hold_only_on' => IdentRoles::leads() ? $user->ident_hold_only_on?->toDateString() : null,
                'is_self' => $actor->is($user),
                'disclosable' => AccountDisclosure::blockReason($actor, $user) === null,
                'is_protected' => $user->isProtectedAccount(),
                // Öffnen von Hand nach abgelaufener Frist (#481, 1472)
                'reopening' => IdentReturn::manualHint($user),
                'kept' => $user->ident_kept_at === null ? null : [
                    'on' => $user->ident_kept_at->copy()->timezone('Europe/Zurich')->toDateString(),
                    'reason' => AccountErasure::KEEP_REASONS[$user->ident_kept_reason ?? ''] ?? null,
                    'due' => AccountErasure::isOverdue($user),
                    'deadline' => IdentRoles::leads(),   // nur dann beginnt mit dem Entsperren eine Frist
                ],
                'replaced' => $user->lock_reason === IdentReturn::REPLACED,
                // Konto einer Schulgemeinde: Die Registry löscht es selbst; nach einer falschen Angabe lässt es sich vorher öffnen (#510)
                'replaced_primary' => ($erased = LeadAccounts::erasedOn($user)) === null ? null : ['on' => $erased->toDateString(), 'correctable' => LeadAccounts::correctable($user)],
                'never_signed_in' => $user->last_login_on === null,
                'protected_until' => $user->protected_until !== null && $user->protected_until->isFuture()
                    ? $user->protected_until->copy()->timezone('Europe/Zurich')->format('d.m.Y, H:i')
                    : null,
            ],
            'access' => $this->accessProps($request, $user, $actor),
            'deliveryReviews' => Features::deliveryListsProtected() && $user->isPrimaryOffice() && $user->sending_municipality_id !== null
                ? route('verwaltung.schulen.freigaben.index', $user->sending_municipality_id, false) : null,
            'roleRequests' => $requests,
            'deletion' => $this->deletionProps($user, $actor),
            'reopeningReview' => $this->reopeningProps($user, $actor),
            'subjectAccess' => $this->subjectAccessProps($user),
            'ident' => IdentLinks::managed($actor, $user),
            'identRequest' => ($found = $request->session()->get('identRequest')) !== null && $found['account'] === $user->id ? $found : null,
            'roles' => $this->roleOptions(),
            'assignmentsOnly' => RoleModel::active(),
            'functionsHint' => RoleModel::moved($user),
            'escalatingRoles' => array_map(fn (string $role): array => ['value' => $role, 'label' => User::ROLE_LABELS[$role]], User::ESCALATING_ROLES),
            'schoolHeadAddressMissing' => RoleRequests::schoolHeadAddress() === null,
            'allowedDomains' => AccountAdministration::allowedDomains(),
            'requestDays' => RoleRequests::validDays(),
        ]);
    }

    /** Auskunft nach § 20 IDG zum Konto (#486): zuerst die Geschäftsnummer des Gesuchs, nie in der Adresse der Seite. */
    public function requestDisclosure(Request $request, User $user): RedirectResponse
    {
        $this->denyDisclosure($this->actor($request), $user);
        $data = $request->validate(['disclosure_reference' => ['required', 'string', 'max:50', 'regex:'.RoleRequest::REFERENCE_PATTERN]], [
            'disclosure_reference.required' => 'Bitte die Geschäftsnummer des Gesuchs angeben.',
            'disclosure_reference.*' => 'Bitte nur die Geschäftsnummer angeben, höchstens 50 Zeichen ohne Umlaute, keine Namen.',
        ]);
        $request->session()->put('account_disclosure', ['account' => $user->id, 'reference' => (string) $data['disclosure_reference'], 'until' => now()->addMinutes(10)->getTimestamp()]);

        return redirect()->route('admin.benutzer.disclosure', $user);
    }

    /** Die Auskunft, auch wenn das Konto gesperrt oder ersetzt ist. Jeder Aufruf steht mit Geschäftsnummer im Sicherheitsprotokoll. */
    public function disclosure(Request $request, User $user): Response|RedirectResponse
    {
        $actor = $this->actor($request);
        $this->denyDisclosure($actor, $user);
        $asked = $request->session()->get('account_disclosure');
        if (! is_array($asked) || ($asked['account'] ?? null) !== $user->id || (int) ($asked['until'] ?? 0) < now()->getTimestamp()) {
            return redirect()->route('admin.benutzer.show', $user)->withErrors(['disclosure_reference' => 'Bitte die Geschäftsnummer des Gesuchs angeben.']);
        }
        // zuerst der Nachweis: Ohne ihn keine Auskunft
        AccountLog::log('subject_access.account_viewed', $user->organization_id, AccountAdministration::actor($actor), ['user_id' => $user->id], (string) $asked['reference']);

        return Inertia::render('admin/benutzer/auskunft', [
            'account' => ['id' => $user->id, 'name' => $user->name],
            'reference' => (string) $asked['reference'],
            'sections' => AccountDisclosure::of($user),
            'createdAt' => now()->timezone('Europe/Zurich')->format('d.m.Y, H:i'),
        ]);
    }

    private function denyDisclosure(User $actor, User $user): void
    {
        $problem = AccountDisclosure::blockReason($actor, $user);
        abort_if($problem !== null, 403, (string) $problem);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:254', Rule::unique('users', 'email')->where('organization_id', Organization::id())->ignore($user->id)],
        ], ['email.unique' => 'Für diese E-Mail-Adresse besteht schon ein Konto.']);
        $previous = $user->email;
        $this->accounts->update($request, $user, (string) $data['name'], (string) $data['email'], self::requestCheck($request));

        return back()->with('status', $user->email === $previous || ! $user->isActive() ? 'Angaben gespeichert.'
            : 'Angaben gespeichert. Die Person bestätigt die neue Adresse über den Link in der E-Mail; bis dahin kann sie sich nicht anmelden.');
    }

    public function role(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate(['role' => ['required', Rule::in(User::STAFF_ROLES)]]);
        $this->accounts->changeRole($this->actor($request), $user, (string) $data['role']);

        return back()->with('status', 'Rolle geändert.');
    }

    public function disable(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', Rule::in(array_keys(RegistryAccounts::CAUSES))]], ['reason.*' => 'Bitte einen Grund wählen.']);
        $this->accounts->disable($request, $user, (string) $data['reason']);

        return back()->with('status', 'Konto gesperrt.');
    }

    public function enable(Request $request, User $user): RedirectResponse
    {
        $this->accounts->enable($request, $user, $request->boolean('letztes'), self::requestCheck($request));

        return back()->with('status', 'Konto entsperrt.');
    }

    /** Wie die Anfrage geprüft wurde (KONZEPT-ANMELDUNG ZF11); ob es die Angabe braucht, entscheiden die Regeln zum Konto. */
    public static function requestCheck(Request $request): ?RequestCheck
    {
        $data = $request->validate(['check' => ['nullable', 'string', Rule::enum(RequestCheck::class)]], ['check.*' => 'Bitte angeben, wie Sie die Anfrage geprüft haben.']);

        return RequestCheck::tryFrom((string) ($data['check'] ?? ''));
    }

    /** @return list<array{value: string, label: string}> */
    public static function requestChecks(): array
    {
        return array_map(fn (RequestCheck $check): array => ['value' => $check->value, 'label' => $check->label()], RequestCheck::cases());
    }

    /** Nach dem letzten Öffnen von Hand: Öffnen nach Prüfung beantragen (#484). */
    public function requestReopening(Request $request, User $user, IdentReopening $reopening): RedirectResponse
    {
        $data = $request->validate(['grund' => ['required', 'string', 'in:'.implode(',', array_keys(IdentReopening::REASONS))]], ['grund.*' => 'Bitte einen Grund wählen.']);
        $reopening->request($this->actor($request), $user, (string) $data['grund']);

        return back()->with('status', 'Öffnen beantragt. Eine zweite Person der Administration prüft den Grund und bestätigt.');
    }

    public function confirmReopening(Request $request, User $user, IdentReopening $reopening): RedirectResponse
    {
        $reopening->confirm($this->actor($request), $user);

        return back()->with('status', 'Konto entsperrt. Die Person erhält eine Mitteilung mit der Frist.');
    }

    public function rejectReopening(Request $request, User $user, IdentReopening $reopening): RedirectResponse
    {
        $reopening->reject($this->actor($request), $user);

        return back()->with('status', 'Antrag abgelehnt bzw. zurückgezogen. Das Konto bleibt gesperrt.');
    }

    /** @return array<string, mixed>|null null, wenn sich das Konto so nicht öffnen lässt */
    private function reopeningProps(User $user, User $actor): ?array
    {
        if ($actor->is($user) || IdentReturn::manualHint($user) !== 'review') {
            return null;
        }
        $requested = IdentReopening::isRequested($user);

        return [
            'problem' => IdentReopening::blockReason($user),
            'reasons' => array_map(fn (string $value): array => ['value' => $value, 'label' => IdentReopening::REASONS[$value]], array_values(array_filter(
                array_keys(IdentReopening::REASONS), fn (string $value): bool => IdentReopening::blockReason($user, $value) === null))),
            'request' => $requested ? [
                'reason' => IdentReopening::REASONS[(string) $user->reopening_reason] ?? '–',
                'requester_name' => User::query()->whereKey($user->reopening_requested_by_id)->value('name') ?? '–',
                'expires_at' => IdentReopening::expiresAt($user)?->copy()->timezone('Europe/Zurich')->format('d.m.Y, H:i'),
                'is_own' => $actor->id === $user->reopening_requested_by_id,
                'block_reason' => IdentReopening::confirmBlockReason($actor, $user),
            ] : null,
        ];
    }

    /** Gesperrtes Konto löschen (#436); bei geschützten Konten entsteht ein Antrag für eine zweite Person. */
    public function destroy(Request $request, User $user): RedirectResponse
    {
        $deleted = $this->erasure->delete($this->actor($request), $user, $this->deletionReference($request), $request->boolean('learner'));

        return $deleted
            ? redirect()->route('admin.benutzer.index')->with('status', 'Konto gelöscht.')
            : back()->with('status', 'Löschung beantragt. Eine zweite berechtigte Person muss sie bestätigen.');
    }

    /** In EduKSX-Ident gelöscht, hier behalten (#436). */
    public function keep(Request $request, User $user): RedirectResponse
    {
        $reference = $this->deletionReference($request);
        $data = $request->validate(['reason' => ['required', 'string', Rule::in(array_keys(AccountErasure::KEEP_REASONS))]], [
            'reason.required' => 'Bitte wählen, weshalb das Konto bleibt.',
            'reason.in' => 'Bitte einen Grund aus der Liste wählen.',
        ]);
        $this->erasure->keep($this->actor($request), $user, $reference, (string) $data['reason']);

        return back()->with('status', 'Konto behalten. Es bleibt gesperrt und wird nach '.AccountErasure::KEPT_MONTHS.' Monaten wieder zur Prüfung vorgelegt.');
    }

    public function confirmDeletion(Request $request, User $user): RedirectResponse
    {
        $this->erasure->confirm($this->actor($request), $user);

        return redirect()->route('admin.rollenantraege.index')->with('status', 'Löschung bestätigt. Das Konto ist gelöscht.');
    }

    public function rejectDeletion(Request $request, User $user): RedirectResponse
    {
        $this->erasure->reject($this->actor($request), $user);

        return back()->with('status', 'Löschung abgelehnt bzw. zurückgezogen. Das Konto bleibt gesperrt.');
    }

    private function deletionReference(Request $request): string
    {
        $data = $request->validate(['reference' => ['required', 'string', 'max:50']], [
            'reference.required' => 'Bitte die Geschäfts- oder Beschlussnummer angeben.',
            'reference.max' => 'Die Geschäftsnummer hat höchstens 50 Zeichen.',
        ]);

        return (string) $data['reference'];
    }

    /** @return array<string, mixed>|null null, solange das Konto aktiv ist oder nicht dazugehört */
    private function deletionProps(User $user, User $actor): ?array
    {
        $due = AccountErasure::dueAt($user);
        if ($due === null) {
            return null;
        }

        return [
            'due_on' => $due->copy()->timezone('Europe/Zurich')->toDateString(),
            'block_reason' => AccountErasure::blockReason($user),
            'second_person' => AccountErasure::needsSecondPerson($user),
            'last_org_admin' => AuditHoldArea::isLastOrgAdmin($user),
            'request' => AccountErasure::isRequested($user) ? $this->deletionRequestProps($user, $actor) : null,
            // nur Konten aus Ident: ohne Wartezeit, wenn sie einer lernenden Person gehören (GR7)
            'learner' => $user->isIdentOnly() ? ['block_reason' => AccountErasure::blockReason($user, true)] : null,
            'last_reopening' => IdentReturn::lastUsed($user),
            'keep_reasons' => AccountErasure::canKeep($user) ? AccountErasure::keepReasons($user) : null,
        ];
    }

    /** @return array<string, mixed> */
    private function deletionRequestProps(User $user, User $actor): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'role_label' => AccountRights::label($user),
            'reference' => (string) $user->deletion_reference,
            'learner' => $user->deletion_learner,
            'requester_name' => User::query()->whereKey($user->deletion_requested_by_id)->value('name') ?? '–',
            'expires_at' => AccountErasure::requestExpiresAt($user)?->toIso8601String(),
            'last_org_admin' => AuditHoldArea::isLastOrgAdmin($user),
            'block_reason' => $reason = AccountErasure::blockReason($user) ?? AccountErasure::confirmBlockReason($actor, $user),
            'can_confirm' => $reason === null,
            'is_own' => $actor->id === $user->deletion_requested_by_id,
            'can_reject' => AccountErasure::canReject($actor, $user),
        ];
    }

    public function resetTwoFactor(Request $request, User $user): RedirectResponse
    {
        $result = $this->accounts->resetTwoFactor($request, $user, $request->boolean('with_code'), self::requestCheck($request));
        if ($result['status'] === 'pending') {
            return back()->with('status', 'Antrag gestellt. Eine zweite Person der Benutzerverwaltung bestätigt ihn innert '.AccountManagement::CONFIRM_DAYS.' Tagen und erhält den Code für die Person.');
        }

        return $this->factorReset($user, $result['code']);
    }

    /** Als zweite Person bestätigen; der Code erscheint nur hier (#532, ZF10). */
    public function confirmTwoFactorReset(Request $request, User $user): RedirectResponse
    {
        return $this->factorReset($user, $this->accounts->confirmReset($request, $this->pendingReset($user)));
    }

    public function rejectTwoFactorReset(Request $request, User $user): RedirectResponse
    {
        $this->accounts->rejectReset($request, $this->pendingReset($user));

        return back()->with('status', 'Antrag abgelehnt bzw. zurückgezogen. Der zweite Faktor bleibt.');
    }

    private function pendingReset(User $user): FactorReset
    {
        return self::openReset($user) ?? throw ValidationException::withMessages(['account' => 'Der Antrag ist erledigt oder verfallen.']);
    }

    private static function openReset(User $user): ?FactorReset
    {
        return FactorReset::query()->where('account_id', $user->id)->where('status', 'pending')->where('expires_at', '>', now())->first();
    }

    private function factorReset(User $user, ?string $code): RedirectResponse
    {
        $response = back()->with('status', 'Zweiter Faktor zurückgesetzt. Die Person erhält einen Link und richtet ihn damit neu ein. Der Link gilt '.AccountManagement::LINK_MINUTES.' Minuten.');

        // nur für die nächste Anzeige
        return $code !== null ? $response->with('factorCode', ['account' => $user->id, 'code' => $code]) : $response;
    }

    /** @return array<string, mixed> Sperren und zweiter Faktor (#532); wer was darf, prüft der Server nochmals */
    private function accessProps(Request $request, User $user, User $actor): array
    {
        $reset = self::openReset($user);
        $shown = $request->session()->get('factorCode');
        $code = is_array($shown) && ($shown['account'] ?? null) === $user->id ? (string) $shown['code'] : null;
        if ($code !== null) {
            Inertia::encryptHistory();
        }
        $mayReset = AccountRights::has($actor, CoreAccountRights::RESET_FACTOR);
        // auch nach dem Zurücksetzen: Ist der Link verfallen, hilft nur ein neuer Vorgang
        $waiting = AccountManagement::mustUseLink($user->id);
        $resettable = $mayReset && $user->isActive() && ($user->hasTwoFactor() || $waiting) && ! $user->isIdentOnly();
        $rank = AccountRank::of($user);

        return [
            'can_lock' => $canLock = AccountRights::has($actor, CoreAccountRights::LOCK),
            'causes' => array_map(fn (string $value): array => ['value' => $value, 'label' => RegistryAccounts::CAUSES[$value]], array_keys(RegistryAccounts::CAUSES)),
            // den Grund sieht nur, wer sperren darf
            'cause' => $canLock && ! $user->isActive() ? RegistryAccounts::causeLabel($user) : null,
            'locked_by_ident' => IdentReturn::lockedByIdent($user),
            'unlock_problem' => AccountAdministration::unlockProblem($actor, $user),
            'can_reset' => $resettable && $rank <= AccountRank::PROTECTED,
            'on_server' => $resettable && $rank > AccountRank::PROTECTED,
            // geschütztes Konto: zuerst angeben, wie die Anfrage geprüft wurde (ZF11)
            'check_required' => RegistryAccounts::needsRequestCheck($user),
            'checks' => self::requestChecks(),
            'second_person' => $two = $rank <= AccountRank::PROTECTED && RegistryAccounts::resetNeedsTwo($user),
            // nicht geschützt, aber die Adresse wurde geändert (#606)
            'address_changed' => $two && $rank < AccountRank::PROTECTED,
            // Passwort vor kurzem gesetzt: Das Postfach wäre sonst der einzige Faktor
            'code_required' => $two || $user->password_set_by_other_at?->gt(now()->subDays(AccountManagement::MAIL_DAYS)) === true,
            'contact_missing' => blank(config('eduksx.account_management.contact')),
            'waiting' => $waiting,
            'request' => $mayReset && $reset !== null ? [
                'requester_name' => User::query()->whereKey($reset->requested_by_id)->value('name') ?? '–',
                'expires_at' => $reset->expires_at->copy()->timezone('Europe/Zurich')->format('d.m.Y, H:i'),
                'is_own' => $reset->requested_by_id === $actor->id,
                'block_reason' => $reset->requested_by_id === $actor->id ? null : AccountAdministration::confirmResetProblem($actor, $user, $reset),
            ] : null,
            'code' => $code,
        ];
    }

    public function invitation(Request $request, User $user): RedirectResponse
    {
        $this->accounts->resendInvitation($request, $user, self::requestCheck($request));

        return back()->with('status', 'Einladung erneut gesendet.');
    }

    /** Bestätigung der Adresse erneut senden (#593). */
    public function confirmation(Request $request, User $user): RedirectResponse
    {
        $this->accounts->resendConfirmation($this->actor($request), $user);

        return back()->with('status', 'Bestätigung erneut gesendet.');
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

        return back()->with('status', 'Antrag gestellt. Eine zweite berechtigte Person muss ihn bestätigen.');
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

    /**
     * @param  array<string, 'delete'|'lock'>  $held  offene Meldungen aus Ident
     * @param  array<string, 'unknown'|'unassigned'>  $paused  Zugang ruht nach dem Bestandsabgleich
     * @return array<string, mixed>
     */
    private function row(User $user, array $held, array $paused): array
    {
        $access = self::subjectAccess($user);

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            // ruht seit dem Rückweg: lässt sich wieder gleich vergeben (#322 M12)
            'role_dormant' => RoleModel::dormant($user),
            // Primar-Verwaltung mit ihrer Gemeinde (#111); die Rolle ändert sich nur über die Einladung (Auflage 253)
            // Zusatzrolle «Auskunft» (#23, Auflage 949) sichtbar; vergeben per Vier-Augen-Antrag (#261), Befehl nur Notweg
            'role_label' => AccountRights::label($user).($user->isPrimaryOffice() && $user->municipality !== null ? ' – '.$user->municipality->name : '')
                .($access ? ' + '.User::ROLE_LABELS[User::SUBJECT_ACCESS] : ''),
            // Super-Testperson (Auflage 412): Rolle ebenfalls fest
            'role_fixed' => RoleModel::active() || $user->isPrimaryOffice() || $user->role === User::TEST_ALL,
            'two_factor' => $user->hasTwoFactor(),
            // ohne eigenes Passwort, Anmeldung nur über Ident (#432 C2)
            'ident_only' => $user->isIdentOnly(),
            'returns_by_login' => IdentReturn::onlyByLogin($user),
            'reopenable' => IdentReturn::reopenable($user),
            // vom Abgleich oder von Hand geöffnet: Frist zur Anmeldung mit passender Funktion (1469)
            'ident_login_due_on' => $user->ident_login_due_on?->toDateString(),
            'disabled' => ! $user->isActive(),
            // direkt angelegt, Adresse noch nicht bestätigt (#593)
            'unconfirmed' => $user->isUnconfirmed(),
            // Schulgemeinde eines Kontos der Schulverwaltung Primar: eigene Einladung (#837)
            'municipality' => $user->isPrimaryOffice() ? $user->municipality?->name : null,
            // aus EduKSX-Ident gemeldet und zurückgehalten (#430, Auflage 1298)
            'ident_held' => $held[$user->id] ?? null,
            // Zugang ruht, bis der Abgleich es bestätigt oder aufhebt (#431)
            'ident_paused' => $user->isActive() ? $paused[$user->id] ?? null : null,
            // Kennzeichen und Filter «Auskunft» in der Liste (#261, Nachweis 949); die Seite verlangt users.manage
            'subject_access' => $access,
            // seit der Frist gesperrt: löschen oder entsperren (#436)
            'deletion_due' => AccountErasure::isDue($user) && ! AccountErasure::isKept($user),
            'last_login_on' => $user->last_login_on?->toDateString(),
        ];
    }

    /** @return array<string, mixed> */
    private function requestProps(RoleRequest $roleRequest, mixed $actor): array
    {
        $actorId = $actor instanceof User ? $actor->id : null;
        $open = $roleRequest->isOpen();
        $blockReason = $actor instanceof User ? RoleRequests::approverBlockReason($actor, $roleRequest) : null;
        $confirms = $actor instanceof User && AccountRights::has($actor, 'roles.confirm');
        $isRequester = $actorId !== null && $actorId === $roleRequest->requested_by_id;
        $status = $roleRequest->status === 'pending' && ! $open ? 'expired' : $roleRequest->status;
        $subjectAccess = $roleRequest->requested_role === User::SUBJECT_ACCESS;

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
            'can_approve' => $open && $confirms && $blockReason === null && ! $isRequester && $actorId !== $roleRequest->target_user_id,
            // Warum der Knopf fehlt: nur, wer sonst bestätigen dürfte
            'approve_blocked' => $open && $confirms && ! $isRequester && $actorId !== $roleRequest->target_user_id ? $blockReason : null,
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
            'effective' => self::subjectAccess($user),
            'denial' => SubjectAccessRole::denialReason($user),
            'pending_request' => RoleRequest::query()->where('target_user_id', $user->id)->where('status', 'pending')
                ->where('expires_at', '>', now())->exists(),
        ];
    }

    /** Wirkt die Zusatzrolle «Auskunft»? */
    private static function subjectAccess(User $user): bool
    {
        return ! RoleModel::active() && $user->hasSubjectAccess() && ! RoleModel::dormant($user, User::SUBJECT_ACCESS);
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
