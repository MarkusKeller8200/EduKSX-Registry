<?php

namespace App\Access;

use App\Mail\RoleRequestMail;
use App\Models\RoleRequest;
use App\Models\User;
use EduKSX\Core\Auth\LocalLogin;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Vier-Augen-Vergabe sensibler Rollen (school_head, special_needs; #43, KONZEPT-ADMIN AD6, U32, Auflage 84):
 * 1. Antrag mit Auftragsreferenz durch eine Person mit `users.manage` (nicht für sich selbst);
 * 2. Bestätigung oder Ablehnung durch eine **andere** Person mit `users.manage`, die weder Antragsteller:in noch
 *    Zielperson ist (vorläufige Regel bis zum Entscheid S4, KONZEPT-ADMIN AD6); zurückziehen darf auch die
 *    antragstellende Person;
 * 3. Verfall nach 7 Tagen.
 * Jeder Schritt ins Sicherheitsprotokoll (nur IDs, Rolle, Auftragsreferenz) und als Mail an die Zielperson und die
 * Funktionsadresse der Schulleitung (registry.accounts.school_head_email).
 */
final class RoleRequests
{
    public function request(User $actor, User $target, string $role, string $reference): RoleRequest
    {
        if (! in_array($role, User::SENSITIVE_ROLES, true)) {
            $this->deny('role', 'Ein Antrag ist nur für die Rollen Schulleitung Sek und Sonderpädagogik nötig.');
        }
        if ($actor->is($target)) {
            $this->deny('role', 'Für das eigene Konto kann kein Antrag gestellt werden.');
        }
        if ($target->role === $role) {
            $this->deny('role', 'Das Konto hat diese Rolle bereits.');
        }
        if (! $target->isActive()) {
            $this->deny('role', 'Das Konto ist gesperrt.');
        }
        self::expireOpenFor($target, onlyOverdue: true);
        if (RoleRequest::query()->where('target_user_id', $target->id)->where('status', 'pending')->exists()) {
            $this->deny('role', 'Für dieses Konto ist bereits ein Antrag offen.');
        }

        $request = new RoleRequest;
        $request->forceFill([
            'target_user_id' => $target->id,
            'requested_role' => $role,
            'previous_role' => $target->role,
            'mandate_reference' => trim($reference),
            'requested_by_id' => $actor->id,
            'expires_at' => now()->addDays(max(1, (int) config('registry.accounts.role_request_days', RoleRequest::VALID_DAYS))),
        ])->save();
        LocalLogin::log('roles.requested', $target->organization_id, AccountAdministration::actor($actor), [
            'user_id' => $target->id, 'role_request_id' => $request->id, 'role' => $role,
        ], $request->mandate_reference);
        $this->notify('requested', $target, $request);

        return $request;
    }

    public function approve(User $actor, RoleRequest $request): void
    {
        $this->assertDecider($actor, $request, allowRequester: false);
        DB::transaction(function () use ($actor, $request): void {
            $target = $request->target;
            $previous = $target->role;
            $target->forceFill(['role' => $request->requested_role])->save();
            $request->forceFill(['status' => 'approved', 'decided_by_id' => $actor->id, 'decided_at' => now()])->save();
            LocalLogin::log('roles.approved', $request->organization_id, AccountAdministration::actor($actor), [
                'user_id' => $target->id, 'role_request_id' => $request->id, 'requested_by_id' => $request->requested_by_id,
            ], $request->mandate_reference);
            LocalLogin::log('roles.changed', $request->organization_id, AccountAdministration::actor($actor), [
                'user_id' => $target->id, 'from' => $previous, 'to' => $request->requested_role, 'role_request_id' => $request->id,
            ], $request->mandate_reference);
        });
        $this->notify('approved', $request->target, $request);
    }

    /** Ablehnen (andere berechtigte Person) bzw. zurückziehen (antragstellende Person). */
    public function reject(User $actor, RoleRequest $request): void
    {
        $this->assertDecider($actor, $request, allowRequester: true);
        $request->forceFill([
            'status' => 'rejected',
            'decided_by_id' => $actor->is($request->requester) ? null : $actor->id,
            'decided_at' => now(),
        ])->save();
        LocalLogin::log('roles.rejected', $request->organization_id, AccountAdministration::actor($actor), [
            'user_id' => $request->target_user_id, 'role_request_id' => $request->id,
            'withdrawn' => $actor->id === $request->requested_by_id,
        ], $request->mandate_reference);
        $this->notify('rejected', $request->target, $request);
    }

    /** Offene Anträge einer Person als verfallen markieren (alle bzw. nur die überfälligen). */
    public static function expireOpenFor(User $target, bool $onlyOverdue = false): void
    {
        $query = RoleRequest::query()->where('target_user_id', $target->id)->where('status', 'pending');
        if ($onlyOverdue) {
            $query->where('expires_at', '<=', now());
        }
        foreach ($query->get() as $request) {
            $request->forceFill(['status' => 'expired', 'decided_at' => now()])->save();
            LocalLogin::log('roles.request_expired', $request->organization_id, null, [
                'user_id' => $request->target_user_id, 'role_request_id' => $request->id,
            ]);
        }
    }

    /** Ist die Funktionsadresse der Schulleitung gesetzt? Sonst warnt die Oberfläche. */
    public static function schoolHeadAddress(): ?string
    {
        $address = trim((string) config('registry.accounts.school_head_email', ''));

        return filter_var($address, FILTER_VALIDATE_EMAIL) !== false ? $address : null;
    }

    private function assertDecider(User $actor, RoleRequest $request, bool $allowRequester): void
    {
        if ($request->status === 'pending' && ! $request->isOpen()) {
            self::expireOpenFor($request->target, onlyOverdue: true);
            $this->deny('request', 'Der Antrag ist verfallen. Bitte bei Bedarf neu stellen.');
        }
        if ($request->status !== 'pending') {
            $this->deny('request', 'Der Antrag ist bereits erledigt.');
        }
        if ($actor->id === $request->target_user_id) {
            $this->deny('request', 'Über einen Antrag für das eigene Konto entscheidet eine andere Person.');
        }
        $isRequester = $actor->id === $request->requested_by_id;
        if ($isRequester && ! $allowRequester) {
            $this->deny('request', 'Die Bestätigung muss eine zweite Person geben, nicht die antragstellende.');
        }
        // vorläufig (S4 OFFEN): bestätigen und ablehnen dürfen Personen mit users.manage
        if (! Gate::forUser($actor)->allows('users.manage')) {
            $this->deny('request', 'Für diesen Schritt fehlt das Recht.');
        }
    }

    private function notify(string $kind, User $target, RoleRequest $request): void
    {
        $label = User::ROLE_LABELS[$request->requested_role] ?? $request->requested_role;
        $recipients = array_values(array_unique(array_filter([$target->email, self::schoolHeadAddress()])));
        foreach ($recipients as $address) {
            Mail::to($address)->queue(new RoleRequestMail($kind, $target->name, $label, $request->mandate_reference));
        }
    }

    private function deny(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
