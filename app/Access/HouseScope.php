<?php

namespace App\Access;

use App\Models\SecondarySchoolHouse;
use App\Models\SecondarySchoolHouseHead;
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

    /** @return list<string> dem Konto zugeordnete Schulhäuser, auch archivierte */
    public static function housesOf(User $user): array
    {
        /** @var list<string> */
        return SecondarySchoolHouseHead::query()->where('user_id', $user->id)->pluck('secondary_school_house_id')->all();
    }

    /** Führt die Registry höchstens ein Schulhaus? Archivierte zählen mit: Archivieren hebt die Beschränkung nie auf (Auflage 1554). */
    public static function single(): bool
    {
        return SecondarySchoolHouse::query()->count() < 2;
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
            throw new AuthorizationException('Klassen anderer Schulhäuser bearbeitet nur die Verwaltung.');
        }
    }
}
