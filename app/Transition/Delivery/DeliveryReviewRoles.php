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
use EduKSX\Core\Access\AccessState;
use EduKSX\Core\Access\Assignment;
use EduKSX\Core\Access\AssignmentRefused;
use EduKSX\Core\Access\Assignments;
use EduKSX\Core\Access\SupplementaryRoles;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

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
            AccessFunctions::unfinishedReturn() !== null => AccessFunctions::unfinishedReturn(),
            ! RoleModel::active() => null,
            IdentRoles::leads() => 'Die Schule vergibt Funktionen in EduKSX-Ident. Diese Freigabe gibt es nur für Funktionen der Registry.',
            default => AccessFunctions::unreleased(SupplementaryRoles::DELIVERY_REVIEWER),
        };
    }

    /**
     * Gehört die Freigabe zum Modell, das gerade gilt? Im Rollenmodell müssen die Funktion, von der sie ausgeht, und die Zusatzrolle
     * seither ohne Unterbruch bestehen: Neu vergeben oder entsperrt lebt keine Freigabe auf.
     */
    public static function fits(DeliveryReviewGrant $grant): bool
    {
        if (! RoleModel::active()) {
            return $grant->assignment_id === null;
        }
        $rows = $grant->assignment_id === null ? collect() : DB::table('access_assignments')->whereIn('id', [$grant->main_assignment_id, $grant->base_assignment_id, $grant->assignment_id])
            ->whereNull('dormant_at')->get(['id', 'state', 'resumed_at'])->keyBy('id');

        return $rows->count() === 3 && $rows->every(fn (stdClass $row): bool => ($row->state === Assignments::ACTIVE || ($row->id === $grant->assignment_id && $row->state === Assignments::REQUESTED && $grant->status === 'pending'))
            && ($row->resumed_at === null || ($row->id === $grant->main_assignment_id && Carbon::parse($row->resumed_at, 'UTC')->lessThan($grant->created_at))));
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
        $main = self::main($target);
        $until = $main === null ? null : $main['assignment']->validUntil;
        if ($main === null || $until === null) {
            throw ValidationException::withMessages(['user_id' => 'Das Konto hat keine befristete Funktion der Schulverwaltung.']);
        }
        self::translate('user_id', function () use ($actor, $grant, $target, $main, $until): void {
            $scopes = ['organization' => Organization::id()] + array_map(fn (array $ids): string => $ids[0], self::scopes($grant->delivery));
            $base = Assignments::request(new Assignment(Assignment::PERSON, $target->id, Organization::id(), self::BASE, [], $scopes, now()->utc()->startOfSecond()->toImmutable(), $until, $grant->mandate_reference), $actor->id);
            if (Assignments::state($base) !== Assignments::ACTIVE) {
                throw new AssignmentRefused(['Die Zuordnung der Schule gibt der abgebenden Schulverwaltung heikle Rechte. Bitte zuerst die Zuordnung prüfen.']);
            }
            $grant->forceFill([
                'main_assignment_id' => $main['id'],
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

    /** Zeile der Organisation im Core sperren, bevor eine Freigabe gesperrt wird: gleiche Reihenfolge wie bei jedem Schritt des Core. */
    public static function hold(): void
    {
        if (RoleModel::stage() !== RoleModel::OFF && AccessState::enabled() && AccessState::local()) {
            AccessState::hold(Organization::id());
        }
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

    /** Grundzuweisung einer Freigabe? Sie zählt nirgends als Funktion des Kontos. */
    public static function isOwn(Assignment $assignment): bool
    {
        return isset($assignment->scopes['transition']);
    }

    /**
     * Wirksame Funktion der Schulverwaltung mit dem spätesten Ende, ohne die Grundzuweisungen von Freigaben.
     *
     * @return array{id: string, assignment: Assignment}|null
     */
    private static function main(User $user): ?array
    {
        $main = null;
        foreach (Assignments::effective(Organization::id(), $user->id) as $id => $assignment) {
            if (in_array($assignment->functionRole, AccessFunctions::PRIMARY, true) && $assignment->validUntil !== null && ! self::isOwn($assignment)
                && ($main === null || $assignment->validUntil > $main['assignment']->validUntil)) {
                $main = ['id' => (string) $id, 'assignment' => $assignment];
            }
        }

        return $main;
    }

    /** @param  \Closure(): void  $step */
    private static function translate(string $field, \Closure $step): void
    {
        try {
            $step();
        } catch (AssignmentRefused $e) {
            // ohne die Kürzel der Regeln, z. B. «(E133)»
            throw ValidationException::withMessages([$field => trim((string) preg_replace('/\s*\([A-Z]{1,2}\d+[^)]*\)/', '', $e->problems[0] ?? 'Dieser Schritt ist zurzeit nicht möglich.'))]);
        }
    }
}
