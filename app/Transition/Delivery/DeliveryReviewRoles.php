<?php

namespace App\Transition\Delivery;

use App\Access\AccessFunctions;
use App\Access\AssignmentApproval;
use App\Access\Ident\IdentRoles;
use App\Access\RoleModel;
use App\Access\SystemRevocation;
use App\Models\DeliveryReviewGrant;
use App\Models\MunicipalityDelivery;
use App\Models\User;
use App\Support\Organization;
use EduKSX\Core\Access\Assignment;
use EduKSX\Core\Access\AssignmentRefused;
use EduKSX\Core\Access\Assignments;
use EduKSX\Core\Access\SupplementaryRoles;
use Illuminate\Validation\ValidationException;

/**
 * Freigaben der Listen im Rollenmodell (#1031, Core E133, F152): Zu jeder Freigabe ({@see DeliveryReviews}) gehört die Zusatzrolle
 * `transition.delivery_reviewer` auf einer eigenen Grundzuweisung mit genau dieser Lieferung (Einschulung und Gemeinde) als Geltungsbereich.
 * Die Grundzuweisung gibt allein nichts, was das Konto nicht schon hat. Beide enden mit der Freigabe.
 */
final class DeliveryReviewRoles
{
    private const BASE = 'transition.administration';

    /** Weshalb sich zurzeit gar nichts freigeben lässt; null = möglich oder altes Modell. */
    public static function unavailable(): ?string
    {
        return match (true) {
            ! RoleModel::active() => null,
            IdentRoles::leads() => 'Die Schule vergibt Funktionen in EduKSX-Ident. Diese Freigabe gibt es nur für Funktionen der Registry.',
            default => AccessFunctions::unfinishedReturn() ?? AccessFunctions::unreleased(SupplementaryRoles::DELIVERY_REVIEWER),
        };
    }

    /** Gehört die Freigabe zum Modell, das gerade gilt, und ist ihre Zusatzrolle nicht beendet? */
    public static function fits(DeliveryReviewGrant $grant): bool
    {
        if (! RoleModel::active()) {
            return $grant->assignment_id === null;
        }
        $state = $grant->assignment_id === null ? null : Assignments::state($grant->assignment_id);

        return $state === Assignments::ACTIVE || ($state === Assignments::REQUESTED && $grant->status === 'pending');
    }

    /** Hat das Konto noch eine wirksame Funktion der Schulverwaltung, unabhängig von einer Freigabe? */
    public static function hasBase(User $user): bool
    {
        return ! RoleModel::active() || self::main($user) !== null;
    }

    /** Beantragen; nur in der Transaktion der Freigabe. */
    public static function request(User $actor, DeliveryReviewGrant $grant, User $target): void
    {
        if (! RoleModel::active()) {
            return;
        }
        $until = self::main($target)?->validUntil;
        if ($until === null) {
            throw ValidationException::withMessages(['user_id' => 'Das Konto hat keine befristete Funktion der Schulverwaltung.']);
        }
        self::translate('user_id', function () use ($actor, $grant, $target, $until): void {
            $scopes = ['organization' => Organization::id()] + array_map(fn (array $ids): string => $ids[0], self::scopes($grant->delivery));
            $base = Assignments::request(new Assignment(Assignment::PERSON, $target->id, Organization::id(), self::BASE, [], $scopes, now()->utc()->startOfSecond()->toImmutable(), $until, $grant->mandate_reference), $actor->id);
            if (Assignments::state($base) !== Assignments::ACTIVE) {
                throw new AssignmentRefused(['Die Zuordnung der Schule gibt der abgebenden Schulverwaltung heikle Rechte. Bitte zuerst die Zuordnung prüfen.']);
            }
            $grant->forceFill([
                'base_assignment_id' => $base,
                'assignment_id' => Assignments::requestSupplement($base, SupplementaryRoles::DELIVERY_REVIEWER, $until, $grant->mandate_reference, $actor->id),
            ])->save();
        });
    }

    /** Zweite Person: zusätzlich zu den Regeln der Registry die Wartefrist ab der Zuweisung. */
    public static function approverBlockReason(User $actor, DeliveryReviewGrant $grant): ?string
    {
        return RoleModel::active() ? AssignmentApproval::blockReason($actor, $grant->requested_by_id) : null;
    }

    public static function approve(User $actor, DeliveryReviewGrant $grant): void
    {
        if (! RoleModel::active()) {
            return;
        }
        self::translate('request', fn () => Assignments::approve((string) $grant->assignment_id, $actor->id));
    }

    /** Mit der Freigabe enden Zusatzrolle und Grundzuweisung, auch nach einem Wechsel des Modells. */
    public static function end(DeliveryReviewGrant $grant): void
    {
        SystemRevocation::of(array_values(array_filter([$grant->assignment_id, $grant->base_assignment_id])), 'delivery_review');
    }

    /** Gibt die Zusatzrolle dieses Recht für die Lieferung? Voraussichtlich, ohne Protokoll. */
    public static function shows(User $user, MunicipalityDelivery $delivery, string $ability): bool
    {
        return ! RoleModel::active() || RoleModel::showsWithin($user, $ability, self::scopes($delivery));
    }

    /** Verbindlich, nach der Bestätigung mit dem zweiten Faktor und mit Eintrag im Sicherheitsprotokoll. */
    public static function allows(User $user, MunicipalityDelivery $delivery, string $ability): bool
    {
        return ! RoleModel::active() || RoleModel::allowsWithin($user, $ability, self::scopes($delivery), [$delivery->id]);
    }

    /**
     * Kennungen der Registry, nicht jene von EduKSX-Ident: Diese Zuweisungen verlassen die Registry nie.
     *
     * @return array{transition: list<string>, sending_organization: list<string>}
     */
    private static function scopes(MunicipalityDelivery $delivery): array
    {
        return ['transition' => [$delivery->transition_round_id], 'sending_organization' => [$delivery->sending_municipality_id]];
    }

    /** Wirksame Funktion der Schulverwaltung mit dem spätesten Ende, ohne die Grundzuweisungen von Freigaben. */
    private static function main(User $user): ?Assignment
    {
        $held = array_filter(Assignments::effective(Organization::id(), $user->id), fn (Assignment $a): bool => in_array($a->functionRole, AccessFunctions::PRIMARY, true)
            && $a->validUntil !== null && ! isset($a->scopes['transition']));
        usort($held, fn (Assignment $a, Assignment $b): int => $b->validUntil <=> $a->validUntil);

        return $held[0] ?? null;
    }

    /** @param  \Closure(): void  $step */
    private static function translate(string $field, \Closure $step): void
    {
        try {
            $step();
        } catch (AssignmentRefused $e) {
            throw ValidationException::withMessages([$field => $e->problems[0] ?? 'Dieser Schritt ist zurzeit nicht möglich.']);
        }
    }
}
