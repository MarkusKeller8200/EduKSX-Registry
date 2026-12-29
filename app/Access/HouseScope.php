<?php

namespace App\Access;

use App\Models\Learner;
use App\Models\SecondarySchoolHouse;
use App\Models\SecondarySchoolHouseHead;
use App\Models\TransitionStudent;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Geltungsbereich «eigenes Schulhaus» der Schulleitung (#439, docs/plan/PLAN-439-SCHULHAUS-SCHULLEITUNG-2026-12.md). Immer
 * ausdrücklich aufgerufen, nie als globaler Scope. Die Zuordnung allein gibt nie ein Recht (R10).
 */
final class HouseScope
{
    /** Pflege der Schulhäuser, ihrer Schulleitungen und Regeln; nie Schulleitung (H3) */
    public const MANAGE = 'class_assignments.manage_houses';

    /** @return list<string> dem Konto zugeordnete Schulhäuser; archivierte nicht: Deren Kinder sieht nur die Verwaltung (H2, Auflage 1553) */
    public static function housesOf(User $user): array
    {
        /** @var list<string> */
        return SecondarySchoolHouseHead::query()->where('user_id', $user->id)
            ->whereIn('secondary_school_house_id', SecondarySchoolHouse::query()->whereNull('archived_at')->select('id'))
            ->pluck('secondary_school_house_id')->all();
    }

    /** Führt die Registry höchstens ein Schulhaus? Archivierte zählen mit: Archivieren hebt die Beschränkung nie auf (Auflage 1554). */
    public static function single(): bool
    {
        return SecondarySchoolHouse::query()->count() < 2;
    }

    /**
     * Welche Kinder sieht das Konto mit diesem Recht (R3, R5)? Beschränkt ist nur, was allein aus der Funktion Schulleitung kommt; mehrere
     * Rechte zusammen gelten so eng wie das engste.
     */
    public static function sight(User $user, string ...$abilities): HouseSight
    {
        if (! array_any($abilities, fn (string $ability): bool => RoleModel::onlySchoolHead($user, $ability))) {
            return new HouseSight(null);
        }

        // beim Aufbau einer Seite nur einmal lesen; Aktionen prüfen neu
        $page = app()->bound('request') && request()->route() !== null && request()->isMethodSafe() ? request() : null;
        $sight = $page?->attributes->get('registry.house_sight.'.$user->id);
        if (! $sight instanceof HouseSight) {
            $sight = new HouseSight(self::single() ? null : self::housesOf($user), $page !== null);
            $page?->attributes->set('registry.house_sight.'.$user->id, $sight);
        }

        return $sight;
    }

    /** Recht für dieses Kind (Auflage 1551): wie {@see AccountRights::has()}, dazu das Schulhaus. */
    public static function has(User $user, TransitionStudent $student, string ...$abilities): bool
    {
        return array_all($abilities, fn (string $ability): bool => AccountRights::has($user, $ability)) && self::sight($user, ...$abilities)->includes($student);
    }

    /** Wie {@see AccountRights::granted()} für dieses Kind; ein fremdes Kind zählt nicht als Zugriff. */
    public static function granted(User $user, TransitionStudent $student, string ...$abilities): bool
    {
        return self::has($user, $student, ...$abilities) && AccountRights::granted($user, ...$abilities);
    }

    /**
     * Recht für diese Person der Schullaufbahn (R2). Sonderpädagogische Massnahmen sieht eine Schulleitung nur, wenn das Schulhaus bekannt
     * und ihres ist (H5).
     */
    public static function hasLearner(User $user, Learner $learner, string ...$abilities): bool
    {
        return array_all($abilities, fn (string $ability): bool => AccountRights::has($user, $ability) && self::sight($user, $ability)->includesLearner($learner, self::needsKnownHouse($ability)));
    }

    /** Wie {@see hasLearner()}, als festgehaltener Zugriff. */
    public static function grantedLearner(User $user, Learner $learner, string ...$abilities): bool
    {
        return self::hasLearner($user, $learner, ...$abilities) && AccountRights::granted($user, ...$abilities);
    }

    private static function needsKnownHouse(string $ability): bool
    {
        return str_starts_with($ability, 'career_measures.');
    }

    /**
     * Schulhäuser, deren Klassen das Konto bearbeiten darf.
     *
     * @return list<string>|null null = alle
     */
    public static function classHouses(User $user): ?array
    {
        return self::single() || AccountRights::has($user, self::MANAGE) ? null : self::housesOf($user);
    }

    /** @throws AuthorizationException Klasse eines anderen Schulhauses */
    public static function authorizeClass(User $user, string $houseId): void
    {
        $houses = self::classHouses($user);
        if ($houses !== null && ! in_array($houseId, $houses, true)) {
            throw new AuthorizationException('Klassen anderer Schulhäuser bearbeitet nur die Administration.');
        }
    }
}
