<?php

namespace App\Access;

use App\Mail\RoleRequestMail;
use App\Models\RoleRequest;
use App\Models\User;
use App\Support\RegistrySettings;
use App\Testing\TestMode;
use App\Transition\Delivery\DeliveryReviews;
use EduKSX\Core\Eloquent\StaleModel;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Vier-Augen-Vergabe von Rollen mit erweiterten Rechten (admin, school_head, special_needs, secretariat; #43, KONZEPT-ADMIN AD6,
 * U32, Auflagen 84, 85):
 * 1. Antrag mit Auftragsreferenz durch eine Person mit `users.manage` (nicht für sich selbst); höchstens ein offener
 *    Antrag je Zielperson (auch per Datenbank-Index);
 * 2. Bestätigung oder Ablehnung durch eine **andere** Person mit `roles.confirm` (Schulleitung oder Administration,
 *    Entscheid S4, KONZEPT-ADMIN AD6), die weder Antragsteller:in noch Zielperson ist; bestätigen darf zudem nicht,
 *    wer die eigene Rolle erst seit kurzem (registry.accounts.approver_role_days) hat oder von der antragstellenden
 *    Person angelegt wurde; zurückziehen darf auch die antragstellende Person;
 * 3. beim Bestätigen in einer Transaktion neu gelesen und gesperrt: Antrag offen und nicht verfallen, Zielperson aktiv
 *    und mit unveränderter Rolle, antragstellende Person aktiv und weiterhin mit `users.manage`;
 * 4. Verfall nach 7 Tagen bzw. sobald die antragstellende Person gesperrt wird oder `users.manage` verliert.
 * Jeder Schritt ins Sicherheitsprotokoll (nur IDs, Rolle, Auftragsreferenz) und als Mail an die Zielperson und die
 * Funktionsadresse der Schulleitung (Administration › Einstellungen, #320).
 *
 * Zusatzrolle «Auskunft» (#261, Auflagen 925–928) über dasselbe Verfahren: Hauptrolle bleibt (previous_role), beim
 * Bestätigen wird nur users.subject_access_at gesetzt; nie für Testpersonen, «Alle Rollen» oder die Primar-Verwaltung
 * (SubjectAccessRole::denialReason, beim Antrag und nochmals beim Bestätigen). Bestätigen und ablehnen wie jeden Antrag
 * alle mit roles.confirm (Auflage 926 aufgehoben durch Entscheid 13.12.2026).
 */
final class RoleRequests
{
    /** Solange die anlegende Person das Passwort kennt, keine weiteren Rechte (#593, Auflage 1644) */
    public const UNCONFIRMED = 'Die Person hat ihre E-Mail-Adresse noch nicht bestätigt. Weitere Rechte sind erst danach möglich.';

    public function request(User $actor, User $target, string $role, string $reference): RoleRequest
    {
        $this->denyMoved('role');
        if (! in_array($role, User::REQUESTABLE_ROLES, true)) {
            $this->deny('role', 'Ein Antrag ist nur für die Rollen Administration, Schulleitung Sek, Sonderpädagogik und Sekretariat / Fachabteilung Lernende sowie für die Zusatzrolle «Auskunft» nötig.');
        }
        if ($actor->is($target)) {
            $this->deny('role', 'Für das eigene Konto kann kein Antrag gestellt werden.');
        }
        // Primar-Verwaltung (#111, Auflage 253): an eine Gemeinde gebunden, nie zu einer Rolle der Sek
        if ($target->isPrimaryOffice()) {
            $this->deny('role', 'Für ein Konto der Schulverwaltung einer Primarschulgemeinde ist kein Antrag möglich.');
        }
        $this->denyTestMode($actor, $target);
        // Super-Testperson (Auflage 412): Rolle fest
        if ($target->role === User::TEST_ALL) {
            $this->deny('role', 'Testmodus: Die Testperson «Alle Rollen» behält ihre Rolle.');
        }
        if ($role === User::SUBJECT_ACCESS) {
            // Zusatzrolle «Auskunft» (#261): nie zu Testperson, «Alle Rollen» oder Primar-Verwaltung
            $reason = SubjectAccessRole::denialReason($target);
            if ($reason !== null) {
                $this->deny('role', $reason);
            }
        } elseif ($target->role === $role && ! RoleModel::dormant($target)) {
            $this->deny('role', 'Das Konto hat diese Rolle bereits.');
        }
        if (! $target->isActive()) {
            $this->deny('role', 'Das Konto ist gesperrt.');
        }
        if ($target->isUnconfirmed()) {
            $this->deny('role', self::UNCONFIRMED);
        }
        $reference = trim($reference);
        if (preg_match(RoleRequest::REFERENCE_PATTERN, $reference) !== 1) {
            $this->deny('mandate_reference', 'Bitte nur die Geschäfts- oder Beschlussnummer angeben (Buchstaben, Ziffern, Punkt, Schrägstrich, Bindestrich; höchstens 50 Zeichen).');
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
            'mandate_reference' => $reference,
            'requested_by_id' => $actor->id,
            'expires_at' => now()->addDays(self::validDays()),
        ]);
        try {
            // eigene (Teil-)Transaktion: ein Fehler am Index bricht unter PostgreSQL keine äussere Transaktion ab
            DB::transaction(fn (): bool => $request->save());
        } catch (UniqueConstraintViolationException) {
            // gleichzeitiger zweiter Antrag: der teilweise Index role_requests_pending_unique lässt nur einen zu
            $this->deny('role', 'Für dieses Konto ist bereits ein Antrag offen.');
        }
        AccountLog::log('roles.requested', $target->organization_id, AccountAdministration::actor($actor), [
            'user_id' => $target->id, 'role_request_id' => $request->id, 'role' => $role,
        ], $request->mandate_reference);
        $this->notify('requested', $target, $request);

        return $request;
    }

    public function approve(User $actor, RoleRequest $request): void
    {
        $this->denyMoved('request');
        $this->denyTestMode($actor, User::query()->find($request->target_user_id));
        $this->assertDecider($actor, $request, allowRequester: false);
        try {
            $request = DB::transaction(function () use ($actor, $request): RoleRequest {
                $locked = $this->lockOpen($request);
                $this->assertDecider($actor, $locked, allowRequester: false);
                $this->assertApprover($actor, $locked);

                $target = User::query()->lockForUpdate()->find($locked->target_user_id);
                if (! $target instanceof User || ! $target->isActive()) {
                    $this->deny('request', 'Das Konto ist gesperrt; der Antrag lässt sich nicht bestätigen.');
                }
                if ($target->isUnconfirmed()) {
                    $this->deny('request', self::UNCONFIRMED);
                }
                if ($target->role !== $locked->previous_role) {
                    $this->deny('request', 'Die Rolle des Kontos hat sich seit dem Antrag geändert. Bitte den Antrag neu stellen.');
                }
                $requester = $locked->requested_by_id !== null ? User::query()->find($locked->requested_by_id) : null;
                if (! $requester instanceof User || ! AccountRights::has($requester, 'users.manage')) {
                    $this->deny('request', 'Die antragstellende Person ist nicht mehr berechtigt; der Antrag lässt sich nicht bestätigen.');
                }

                if ($locked->requested_role === User::SUBJECT_ACCESS) {
                    // Auflage 927: in der Transaktion nochmals prüfen; nur subject_access_at setzen, Hauptrolle bleibt
                    $reason = SubjectAccessRole::denialReason($target);
                    if ($reason !== null) {
                        $this->deny('request', $reason.' Der Antrag lässt sich nicht bestätigen.');
                    }
                    $locked->forceFill(['status' => 'approved', 'decided_by_id' => $actor->id, 'decided_at' => now()])->save();
                    AccountLog::log('roles.approved', $locked->organization_id, AccountAdministration::actor($actor), [
                        'user_id' => $target->id, 'role_request_id' => $locked->id, 'second_person' => true,
                    ], $locked->mandate_reference);
                    SubjectAccessRole::grant($target, 'role_request', $locked->mandate_reference, AccountAdministration::actor($actor), $locked->id);

                    return $locked;
                }

                $previous = $target->role;
                $target->forceFill(['role' => $locked->requested_role, 'role_changed_at' => now()])->save();
                $locked->forceFill(['status' => 'approved', 'decided_by_id' => $actor->id, 'decided_at' => now()])->save();
                AccountLog::log('roles.approved', $locked->organization_id, AccountAdministration::actor($actor), [
                    'user_id' => $target->id, 'role_request_id' => $locked->id, 'second_person' => true,
                ], $locked->mandate_reference);
                AccountLog::log('roles.changed', $locked->organization_id, AccountAdministration::actor($actor), [
                    'user_id' => $target->id, 'from' => $previous, 'to' => $locked->requested_role, 'role_request_id' => $locked->id,
                ], $locked->mandate_reference);

                return $locked;
            });
        } catch (StaleModel) {
            $this->deny('request', 'Über den Antrag wurde inzwischen entschieden. Bitte die Seite neu laden.');
        }
        $this->notify('approved', $request->target, $request);
    }

    /** Ablehnen (andere berechtigte Person) bzw. zurückziehen (antragstellende Person). */
    public function reject(User $actor, RoleRequest $request): void
    {
        $this->denyTestMode($actor, User::query()->find($request->target_user_id));
        $this->assertDecider($actor, $request, allowRequester: true);
        try {
            $request = DB::transaction(function () use ($actor, $request): RoleRequest {
                $locked = $this->lockOpen($request);
                $this->assertDecider($actor, $locked, allowRequester: true);
                $withdrawn = $locked->requested_by_id !== null && $actor->id === $locked->requested_by_id;
                $locked->forceFill([
                    'status' => 'rejected',
                    'decided_by_id' => $withdrawn ? null : $actor->id,
                    'decided_at' => now(),
                ])->save();
                AccountLog::log('roles.rejected', $locked->organization_id, AccountAdministration::actor($actor), [
                    'user_id' => $locked->target_user_id, 'role_request_id' => $locked->id, 'withdrawn' => $withdrawn,
                ], $locked->mandate_reference);

                return $locked;
            });
        } catch (StaleModel) {
            $this->deny('request', 'Über den Antrag wurde inzwischen entschieden. Bitte die Seite neu laden.');
        }
        $this->notify('rejected', $request->target, $request);
    }

    /** Offene Anträge für eine Person als verfallen markieren (alle bzw. nur die überfälligen). */
    public static function expireOpenFor(User $target, bool $onlyOverdue = false): void
    {
        $query = RoleRequest::query()->where('target_user_id', $target->id)->where('status', 'pending');
        if ($onlyOverdue) {
            $query->where('expires_at', '<=', now());
        }
        self::expire($query->get()->all(), 'target');
    }

    /** Offene Anträge, die eine Person gestellt hat, verfallen lassen (gesperrt bzw. ohne users.manage). */
    public static function expireRequestedBy(User $requester): void
    {
        self::expire(RoleRequest::query()->where('requested_by_id', $requester->id)->where('status', 'pending')->get()->all(), 'requester');
        DeliveryReviews::expireRequestedBy($requester);
    }

    /** Beim Umschalten auf die Zuweisungen verfallen alle offenen Anträge (#322 M13). */
    public static function expireAll(string $reason): void
    {
        self::expire(RoleRequest::query()->where('status', 'pending')->get()->all(), $reason);
    }

    private function denyMoved(string $field): void
    {
        if (RoleModel::active()) {
            $this->deny($field, RoleModel::moved());
        }
    }

    /** Ist die Funktionsadresse der Schulleitung gesetzt? Sonst warnt die Oberfläche. */
    public static function schoolHeadAddress(): ?string
    {
        $address = RegistrySettings::schoolHeadEmail();

        return filter_var($address, FILTER_VALIDATE_EMAIL) !== false ? $address : null;
    }

    /** Frist für die Bestätigung in Tagen (Mailtext, Verfall). */
    public static function validDays(): int
    {
        return max(1, (int) config('registry.accounts.role_request_days', RoleRequest::VALID_DAYS));
    }

    /**
     * Darf diese Person bestätigen? Nicht, wer selbst erst seit kurzem Administration hat oder von der antragstellenden
     * Person angelegt wurde (gegen Strohmann-Konten).
     */
    public static function approverBlockReason(User $actor, RoleRequest $request): ?string
    {
        return self::secondPersonBlockReason($actor, $request->requested_by_id);
    }

    /** Dieselbe Regel für jeden Schritt zu zweit, z. B. die Löschung eines geschützten Kontos (#436). */
    public static function secondPersonBlockReason(User $actor, ?string $requesterId): ?string
    {
        $days = max(0, (int) config('registry.accounts.approver_role_days', 7));
        if ($actor->role_changed_at !== null && $actor->role_changed_at->greaterThan(now()->subDays($days))) {
            return 'Wer die eigene Rolle in den letzten '.$days.' Tagen erhalten hat, bestätigt keine Anträge.';
        }
        if ($requesterId !== null && $actor->created_by_id === $requesterId) {
            return 'Wer von der antragstellenden Person angelegt wurde, bestätigt deren Anträge nicht.';
        }

        return null;
    }

    /** @param  array<int, RoleRequest>  $requests */
    private static function expire(array $requests, string $reason): void
    {
        foreach ($requests as $request) {
            $request->forceFill(['status' => 'expired', 'decided_at' => now()])->save();
            AccountLog::log('roles.request_expired', $request->organization_id, null, [
                'user_id' => $request->target_user_id, 'role_request_id' => $request->id, 'reason' => $reason,
            ]);
        }
    }

    /** Antrag in der Transaktion neu lesen und sperren; nur offene, nicht verfallene Anträge. */
    private function lockOpen(RoleRequest $request): RoleRequest
    {
        $locked = RoleRequest::query()->lockForUpdate()->find($request->id);
        if (! $locked instanceof RoleRequest || $locked->status !== 'pending') {
            $this->deny('request', 'Der Antrag ist bereits erledigt.');
        }
        if (! $locked->isOpen()) {
            $this->deny('request', 'Der Antrag ist verfallen. Bitte bei Bedarf neu stellen.');
        }

        return $locked;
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
        $isRequester = $request->requested_by_id !== null && $actor->id === $request->requested_by_id;
        if ($isRequester && ! $allowRequester) {
            $this->deny('request', 'Die Bestätigung muss eine zweite Person geben, nicht die antragstellende.');
        }
        // Entscheid S4: bestätigen und ablehnen mit roles.confirm; zurückziehen auch die antragstellende Person mit users.manage
        $allowed = AccountRights::has($actor, 'roles.confirm')
            || ($isRequester && AccountRights::has($actor, 'users.manage'));
        if (! $actor->isActive() || ! $allowed) {
            $this->deny('request', 'Für diesen Schritt fehlt das Recht.');
        }
    }

    private function assertApprover(User $actor, RoleRequest $request): void
    {
        $reason = self::approverBlockReason($actor, $request);
        if ($reason !== null) {
            $this->deny('request', $reason);
        }
    }

    private function notify(string $kind, User $target, RoleRequest $request): void
    {
        $label = User::ROLE_LABELS[$request->requested_role] ?? $request->requested_role;
        // Zusatzrolle «Auskunft» (#261): eigener Text; bestätigt heisst zugewiesen (die Hauptrolle bleibt)
        $additional = $request->requested_role === User::SUBJECT_ACCESS;
        if ($additional && $kind === 'approved') {
            $kind = 'granted';
        }
        $recipients = array_values(array_unique(array_filter([$target->noticeEmail(), self::schoolHeadAddress()])));
        foreach ($recipients as $address) {
            Mail::to($address)->queue(new RoleRequestMail($kind, $target->name, $label, $request->mandate_reference, $additional));
        }
    }

    /** Testmodus (Auflage 109): Testpersonen beantragen und entscheiden nur für Testpersonen. */
    private function denyTestMode(User $actor, ?User $target): void
    {
        $message = TestMode::denial($actor, $target);
        if ($message !== null) {
            $this->deny('role', $message);
        }
    }

    private function deny(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
