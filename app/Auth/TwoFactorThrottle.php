<?php

namespace App\Auth;

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Fehlversuche beim Code des zweiten Faktors, gemeinsam für die Anmeldung und das Verknüpfen mit EduKSX-Ident (#430,
 * Auflage 1300): 5 in einer Minute je Konto und Adresse, dazu 10 in 15 Minuten je Konto über alle Adressen.
 */
final class TwoFactorThrottle
{
    private const ATTEMPTS = 5;

    private const ACCOUNT_ATTEMPTS = 10;

    /** Sekunden bis zum nächsten Versuch, 0 = erlaubt. */
    public static function blockedFor(User $user, ?string $address): int
    {
        foreach ([[self::accountKey($user), self::ACCOUNT_ATTEMPTS], [self::key($user, $address), self::ATTEMPTS]] as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                return max(1, RateLimiter::availableIn($key));
            }
        }

        return 0;
    }

    public static function hit(User $user, ?string $address): void
    {
        RateLimiter::hit(self::key($user, $address), 60);
        RateLimiter::hit(self::accountKey($user), 900);
    }

    public static function clear(User $user, ?string $address): void
    {
        RateLimiter::clear(self::key($user, $address));
        RateLimiter::clear(self::accountKey($user));
    }

    private static function key(User $user, ?string $address): string
    {
        return 'registry-2fa:'.$user->id.'|'.$address;
    }

    private static function accountKey(User $user): string
    {
        return 'registry-2fa-account:'.$user->id;
    }
}
