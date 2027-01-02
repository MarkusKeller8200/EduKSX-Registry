<?php

namespace App\Transition\Delivery;

use App\Access\AccountAdministration;
use App\Access\AccountLog;
use App\Access\AccountRights;
use App\Access\RoleRequests;
use App\Mail\RoleRequestMail;
use App\Models\DeliveryReviewGrant;
use App\Models\MunicipalityDelivery;
use App\Models\RoleRequest;
use App\Models\User;
use App\Support\Features;
use App\Testing\TestMode;
use App\Transition\SocialSecurityNumbers;
use EduKSX\Core\Eloquent\StaleModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Geschützte Angaben und Excel-Dateien in den Listen der Primarschulgemeinde (#1031, DB-Standard RS12, Auflagen 2726–2728): je Konto,
 * Lieferung und Gruppe freigegeben, zu zweit durch die Sekundarschule (Antrag `users.manage`, Bestätigung `roles.confirm`, Regeln wie
 * {@see RoleRequests}). Nur lokale Konten der Schulverwaltung mit zweitem Faktor, nie über EduKSX-Ident. Die Freigabe endet mit der
 * Lieferung und mit jeder Änderung am Zugang, wird bei jedem Abruf neu geprüft und lebt nie von selbst wieder auf.
 *
 * Mit dem Rollenmodell gehört zu jeder Freigabe zusätzlich eine Rolle des Core, die mit ihr endet ({@see DeliveryReviewRoles}). Beim
 * Wechsel des Modells enden bestehende Freigaben und sind neu zu beantragen.
 */
final class DeliveryReviews
{
    /** Gruppe → Bezeichnung und Recht, wie es im Protokoll steht */
    public const GROUPS = [
        'ahv' => ['AHV-Nummer', 'delivery_lists.read_ahv_sensitive'],
        'special' => ['Besondere Angaben wie Sonderschulung, Gesundheit, Ernährung und Konfession', 'delivery_lists.read_special_details'],
        'origins' => ['Herkunft', 'delivery_lists.read_origins_protected'],
        'languages' => ['Sprache', 'delivery_lists.read_languages_protected'],
        'export' => ['Excel-Dateien', 'delivery_lists.export'],
    ];

    public const ROLE_LABEL = 'Prüfung der Lieferung (geschützte Angaben)';

    /** Lassen sich geschützte Angaben zurzeit überhaupt freigeben? */
    public static function available(): bool
    {
        return Features::deliveryListsProtected();
    }

    /**
     * Wirksam freigegebene Gruppen. Erfüllt das Konto die Bedingungen nicht mehr, endet die Freigabe hier endgültig.
     *
     * @return list<string>
     */
    public static function rights(User $user, MunicipalityDelivery $delivery): array
    {
        if (! self::available() || ! DeliveredState::readable($delivery)) {
            return [];
        }
        $grant = DeliveryReviewGrant::query()->where('user_id', $user->id)->where('municipality_delivery_id', $delivery->id)->where('status', 'approved')->first();
        if ($grant === null) {
            return [];
        }
        if (! DeliveryReviewRoles::fits($grant) || self::accountBlockReason($user, $delivery) !== null) {
            self::close([$grant], 'account');

            return [];
        }

        return array_values(array_filter(array_intersect(array_keys(self::GROUPS), SocialSecurityNumbers::enabled() ? $grant->groups : array_diff($grant->groups, ['ahv'])),
            fn (string $group): bool => DeliveryReviewRoles::shows($user, $delivery, self::GROUPS[$group][1])));
    }

    /**
     * Entscheid nach der Bestätigung mit dem zweiten Faktor, im Rollenmodell mit einem Eintrag je Recht. Die Gruppen stammen aus {@see rights()}.
     *
     * @param  list<string>  $groups
     */
    public static function confirmed(User $user, MunicipalityDelivery $delivery, array $groups): bool
    {
        return array_all($groups, fn (string $group): bool => DeliveryReviewRoles::allows($user, $delivery, self::GROUPS[$group][1]));
    }

    /** Weshalb dieses Konto keine Freigabe erhalten oder behalten kann; null = möglich. */
    public static function accountBlockReason(User $user, MunicipalityDelivery $delivery): ?string
    {
        return match (true) {
            ! $user->isPrimaryOffice() || $user->sending_municipality_id !== $delivery->sending_municipality_id => 'Das Konto gehört nicht zur Schulverwaltung dieser Schulgemeinde.',
            ! $user->isActive() => 'Das Konto ist gesperrt.',
            $user->isIdentOnly() || AccountRights::managedInIdent($user) => 'Das Konto meldet sich über EduKSX-Ident an. Die Freigabe ist nur für Konten mit eigenem Passwort möglich.',
            $user->isUnconfirmed() => 'Die Person hat ihre E-Mail-Adresse noch nicht bestätigt.',
            ! $user->hasTwoFactor() => 'Der zweite Faktor ist noch nicht eingerichtet.',
            ! $delivery->grants($user) => 'Das Konto hat keinen Zugang zu dieser Lieferung.',
            ! DeliveryReviewRoles::hasBase($user) => 'Das Konto hat keine befristete Funktion der Schulverwaltung.',
            default => null,
        };
    }

    /** @param  list<string>  $groups */
    public function request(User $actor, User $target, MunicipalityDelivery $delivery, array $groups, string $reference): DeliveryReviewGrant
    {
        $this->denyUnavailable('user_id', $delivery);
        $groups = array_values(array_intersect(array_keys(self::GROUPS), $groups));
        if ($groups === []) {
            $this->deny('groups', 'Bitte mindestens eine Angabe wählen.');
        }
        if (! AccountRights::has($actor, 'users.manage')) {
            $this->deny('user_id', 'Für diesen Schritt fehlt das Recht.');
        }
        $reason = TestMode::denial($actor, $target) ?? self::accountBlockReason($target, $delivery);
        if ($reason !== null) {
            $this->deny('user_id', $reason);
        }
        $reference = trim($reference);
        if (preg_match(RoleRequest::REFERENCE_PATTERN, $reference) !== 1) {
            $this->deny('mandate_reference', 'Bitte nur die Geschäftsnummer angeben, keine Namen.');
        }
        self::expireOverdue($target->id);
        $grant = (new DeliveryReviewGrant)->forceFill([
            'user_id' => $target->id, 'municipality_delivery_id' => $delivery->id, 'groups' => $groups, 'mandate_reference' => $reference,
            'requested_by_id' => $actor->id, 'expires_at' => now()->addDays(RoleRequests::validDays()),
        ]);
        try {
            DB::transaction(function () use ($grant, $actor, $target): void {
                DeliveryReviewRoles::hold();
                $grant->save();
                DeliveryReviewRoles::request($actor, $grant, $target);
            });
        } catch (UniqueConstraintViolationException) {
            $this->deny('user_id', 'Für dieses Konto besteht schon ein offener Antrag oder eine Freigabe. Bitte zuerst zurückziehen oder beenden.');
        }
        self::log('requested', $grant, $actor, ['identity_checked' => true]);
        self::notify('requested', $grant);

        return $grant;
    }

    /** Darf diese Person bestätigen? null = ja. */
    public static function approverBlockReason(User $actor, DeliveryReviewGrant $grant): ?string
    {
        return match (true) {
            ! $actor->isActive() || ! AccountRights::has($actor, 'roles.confirm') => 'Für diesen Schritt fehlt das Recht.',
            $actor->id === $grant->requested_by_id => 'Die Bestätigung muss eine zweite Person geben, nicht die antragstellende.',
            $actor->id === $grant->user_id => 'Über einen Antrag für das eigene Konto entscheidet eine andere Person.',
            default => RoleRequests::secondPersonBlockReason($actor, $grant->requested_by_id) ?? DeliveryReviewRoles::approverBlockReason($actor, $grant),
        };
    }

    public static function canReject(User $actor, DeliveryReviewGrant $grant): bool
    {
        return $actor->isActive() && $actor->id !== $grant->user_id
            && (AccountRights::has($actor, 'roles.confirm') || ($actor->id === $grant->requested_by_id && AccountRights::has($actor, 'users.manage')));
    }

    public function approve(User $actor, DeliveryReviewGrant $grant): void
    {
        $grant = $this->decide($actor, $grant, function (DeliveryReviewGrant $locked) use ($actor): void {
            // gesperrt in decide(): eine gleichzeitige Änderung am Zugang beendet die Freigabe danach
            $target = User::query()->find($locked->user_id);
            $requester = $locked->requested_by_id === null ? null : User::query()->find($locked->requested_by_id);
            $this->denyUnavailable('request', $locked->delivery);
            $reason = match (true) {
                ! $target instanceof User => 'Das Konto besteht nicht mehr.',
                ! $requester instanceof User || ! AccountRights::has($requester, 'users.manage') => 'Die antragstellende Person ist nicht mehr berechtigt; der Antrag lässt sich nicht bestätigen.',
                default => self::approverBlockReason($actor, $locked) ?? TestMode::denial($actor, $target) ?? self::accountBlockReason($target, $locked->delivery),
            };
            if ($reason !== null) {
                $this->deny('request', $reason);
            }
            if (! DeliveryReviewRoles::fits($locked)) {
                $this->deny('request', 'Der Antrag gilt nicht mehr. Bitte ablehnen und neu stellen.');
            }
            DeliveryReviewRoles::approve($actor, $locked);
            $locked->forceFill(['status' => 'approved', 'decided_by_id' => $actor->id, 'decided_at' => now()])->save();
            self::log('approved', $locked, $actor, ['second_person' => true]);
        });
        self::notify('approved', $grant);
    }

    /** Ablehnen (zweite Person) oder zurückziehen (antragstellende Person). */
    public function reject(User $actor, DeliveryReviewGrant $grant): void
    {
        $grant = $this->decide($actor, $grant, function (DeliveryReviewGrant $locked) use ($actor): void {
            if (! self::canReject($actor, $locked)) {
                $this->deny('request', 'Für diesen Schritt fehlt das Recht.');
            }
            $reason = TestMode::denial($actor, $locked->target);
            if ($reason !== null) {
                $this->deny('request', $reason);
            }
            $withdrawn = $actor->id === $locked->requested_by_id;
            $locked->forceFill(['status' => 'rejected', 'decided_by_id' => $withdrawn ? null : $actor->id, 'decided_at' => now()])->save();
            DeliveryReviewRoles::end($locked);
            self::log('rejected', $locked, $actor, ['withdrawn' => $withdrawn]);
        });
        self::notify('rejected', $grant);
    }

    /** Freigabe beenden: eine Person genügt, sofort wirksam. */
    public function end(User $actor, DeliveryReviewGrant $grant): void
    {
        if (! AccountRights::has($actor, 'users.manage') && ! AccountRights::has($actor, 'roles.confirm')) {
            $this->deny('request', 'Für diesen Schritt fehlt das Recht.');
        }
        $reason = TestMode::denial($actor, $grant->target);
        if ($reason !== null) {
            $this->deny('request', $reason);
        }
        if (self::close([$grant], 'withdrawn', $actor) === 0) {
            $this->deny('request', 'Die Freigabe ist bereits beendet.');
        }
        self::notify('withdrawn', $grant);
    }

    /** Ende der Lieferung: auch offene Anträge. */
    public static function endDelivery(MunicipalityDelivery $delivery): void
    {
        self::close(self::current()->where('municipality_delivery_id', $delivery->id)->orderBy('id')->get()->all(), 'delivery');
    }

    /** Änderung am Zugang des Kontos. */
    public static function endAccount(User $user): void
    {
        self::close(self::current()->where('user_id', $user->id)->orderBy('id')->get()->all(), 'account');
    }

    /** Offene Anträge einer Person, die gesperrt ist oder `users.manage` verloren hat. */
    public static function expireRequestedBy(User $requester): void
    {
        self::close(DeliveryReviewGrant::query()->where('requested_by_id', $requester->id)->where('status', 'pending')->orderBy('id')->get()->all(), 'requester');
    }

    /** Täglicher Abgleich (Auflage 2728): abgelaufene Anträge und alles, was ohne laufende Lieferung, Schalter oder gültiges Konto steht. */
    public static function sweep(): int
    {
        $count = self::expireOverdue();
        foreach (self::current()->with(['delivery.round', 'delivery.municipality', 'target'])->get() as $grant) {
            $reason = match (true) {
                ! self::available() => 'switched_off',
                ! DeliveredState::readable($grant->delivery) => 'delivery',
                ! DeliveryReviewRoles::fits($grant) => 'role',
                self::accountBlockReason($grant->target, $grant->delivery) !== null => 'account',
                default => null,
            };
            $count += $reason === null ? 0 : self::close([$grant], $reason);
        }

        return $count;
    }

    /** @param  list<string>  $groups */
    public static function labels(array $groups): string
    {
        return implode(', ', array_map(fn (string $group): string => self::GROUPS[$group][0] ?? $group, $groups));
    }

    private static function expireOverdue(?string $userId = null): int
    {
        return self::close(DeliveryReviewGrant::query()->where('status', 'pending')->where('expires_at', '<=', now())
            ->when($userId !== null, fn ($q) => $q->where('user_id', $userId))->get()->all(), 'overdue');
    }

    /** @return Builder<DeliveryReviewGrant> */
    private static function current(): Builder
    {
        return DeliveryReviewGrant::query()->whereIn('status', ['pending', 'approved']);
    }

    /**
     * Endgültig schliessen, jeden Eintrag unter Sperre: Antrag → verfallen, Freigabe → beendet.
     *
     * @param  array<int, DeliveryReviewGrant>  $grants
     */
    private static function close(array $grants, string $reason, ?User $actor = null): int
    {
        $count = 0;
        foreach ($grants as $grant) {
            $count += DB::transaction(function () use ($grant, $reason, $actor): int {
                DeliveryReviewRoles::hold();
                $locked = self::current()->lockForUpdate()->find($grant->id);
                if (! $locked instanceof DeliveryReviewGrant) {
                    return 0;
                }
                $pending = $locked->status === 'pending';
                $locked->forceFill($pending ? ['status' => 'expired', 'decided_at' => now(), 'end_reason' => $reason] : ['status' => 'ended', 'ended_at' => now(), 'end_reason' => $reason])->save();
                DeliveryReviewRoles::end($locked);
                self::log($pending ? 'expired' : 'ended', $locked, $actor, ['reason' => $reason]);

                return 1;
            });
        }

        return $count;
    }

    /**
     * Zuerst die Konten, dann der Antrag, wie bei Änderungen am Konto ({@see endAccount()}): sonst droht in PostgreSQL eine Verklemmung.
     *
     * @param  callable(DeliveryReviewGrant): void  $step
     */
    private function decide(User $actor, DeliveryReviewGrant $grant, callable $step): DeliveryReviewGrant
    {
        try {
            return DB::transaction(function () use ($actor, $grant, $step): DeliveryReviewGrant {
                User::query()->whereIn('id', [$actor->id, $grant->user_id])->orderBy('id')->lockForUpdate()->pluck('id');
                DeliveryReviewRoles::hold();
                $locked = DeliveryReviewGrant::query()->lockForUpdate()->find($grant->id);
                if (! $locked instanceof DeliveryReviewGrant || ! $locked->isOpen()) {
                    $this->deny('request', 'Der Antrag ist erledigt oder verfallen. Bitte die Seite neu laden.');
                }
                $step($locked);

                return $locked;
            });
        } catch (StaleModel) {
            $this->deny('request', 'Über den Antrag wurde inzwischen entschieden. Bitte die Seite neu laden.');
        }
    }

    private function denyUnavailable(string $field, MunicipalityDelivery $delivery): void
    {
        $reason = DeliveryReviewRoles::unavailable();
        if ($reason !== null) {
            $this->deny($field, $reason);
        }
        if (! Features::deliveryListsProtected() || ! DeliveredState::readable($delivery)) {
            $this->deny($field, 'Diese Lieferung ist nicht mehr offen.');
        }
    }

    /** @param  array<string, bool|string>  $more */
    private static function log(string $step, DeliveryReviewGrant $grant, ?User $actor, array $more): void
    {
        AccountLog::log('delivery_reviews.'.$step, $grant->organization_id, $actor === null ? null : AccountAdministration::actor($actor), [
            'user_id' => $grant->user_id, 'grant_id' => $grant->id, 'delivery_id' => $grant->municipality_delivery_id,
            'abilities' => array_map(fn (string $group): string => self::GROUPS[$group][1], $grant->groups),
        ] + $more, $grant->mandate_reference);
    }

    /** An die Person und die Funktionsadresse der Schulleitung, wie bei Rollenanträgen. */
    private static function notify(string $kind, DeliveryReviewGrant $grant): void
    {
        $target = $grant->target;
        foreach (array_unique(array_filter([$target->noticeEmail(), RoleRequests::schoolHeadAddress()])) as $address) {
            Mail::to($address)->queue(new RoleRequestMail($kind === 'approved' ? 'granted' : $kind, $target->name, self::ROLE_LABEL, $grant->mandate_reference, true));
        }
    }

    private function deny(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
