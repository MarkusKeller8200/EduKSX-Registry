<?php

namespace App\Transition\Parents\Access;

use App\Models\ParentAccess;
use App\Models\TransitionStudent;
use App\Testing\TestMode;
use EduKSX\Core\Access\GuestAccess;
use EduKSX\Core\Access\GuestSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Inertia\Inertia;

/**
 * Sitzung des Elternzugangs (#224 E1b, Muster App\Transition\Access\TransitionSession): getrennt vom Login der
 * Verwaltung und vom Zugang der KLP, an genau einen Zugang gebunden (ein Kind, eine Person). 15 Minuten Leerlauf,
 * 1 Stunde absolut; `session_version` des Zugangs beendet laufende Sitzungen sofort (Widerruf, Sperre, neuer Code).
 *
 * Dazu gehört die Sitzung des Core (#440, `guest`); ohne sie gilt nur die Sicht aus dem Testmodus.
 *
 * Vor der Anmeldung hält die Sitzung den Link verschlüsselt, ungeprüft und höchstens {@see TOKEN_MINUTES} Minuten seit dem letzten Schritt:
 * Die Code-Seite sieht für gültige und ungültige Links gleich aus (Auflage 735). Dazu kommt zwischen Schritt 1 und 2 die Bestätigung des Core
 * mit der gekürzten Adresse, höchstens so lange, wie der Einmalcode gilt (Auflage 8).
 *
 * Für E2–E5: `ParentSession::access($request)` und `ParentSession::student($request)` liefern nach der Middleware
 * EnsureParentSession den Zugang bzw. das Kind; nie eine Kind-ID aus der Adresse verwenden.
 */
final class ParentSession
{
    public const KEY = 'parents.access';

    public const ATTRIBUTE = 'parent_access';

    public const CHALLENGE = 'parents.one_time_challenge';

    public const TOKEN = 'parents.pending_token';

    /** So lange nach dem letzten Schritt bleibt der Link in der Sitzung */
    private const TOKEN_MINUTES = 15;

    /** Link aus dem URL-Fragment merken: ungeprüft und verschlüsselt, der Core braucht ihn bis zum Einmalcode im Klartext. */
    public static function pending(Request $request, #[\SensitiveParameter] string $token): void
    {
        // derselbe Link nochmals geöffnet: Der eben gesendete Einmalcode bleibt einlösbar
        if (self::pendingToken($request) !== $token) {
            $request->session()->forget(self::CHALLENGE);
        }
        $request->session()->put(self::TOKEN, ['token' => Crypt::encryptString($token), 'at' => now()->getTimestamp()]);
    }

    public static function pendingToken(Request $request): ?string
    {
        $data = $request->session()->get(self::TOKEN);
        if (! is_array($data) || ! is_string($data['token'] ?? null)) {
            return null;
        }
        if (now()->getTimestamp() - (int) ($data['at'] ?? 0) > 60 * self::TOKEN_MINUTES) {
            $request->session()->forget([self::TOKEN, self::CHALLENGE]);

            return null;
        }

        return Crypt::decryptString($data['token']);
    }

    /**
     * Nach Schritt 1 bzw. der Anforderung: Bestätigung für Schritt 2 merken. null = kein neuer Code ging hinaus: Eine frühere Bestätigung gilt
     * weiter, sonst steht hier ein wertloser Platzhalter, damit die Seite für jeden Link gleich aussieht (#745).
     */
    public static function challenge(Request $request, #[\SensitiveParameter] ?string $challenge, string $maskedEmail): void
    {
        if ($challenge === null && self::pendingChallenge($request) !== null) {
            return;
        }
        $request->session()->put(self::CHALLENGE, ['challenge' => $challenge ?? '', 'at' => now()->getTimestamp(), 'masked' => $maskedEmail]);
        $request->session()->put(self::TOKEN.'.at', now()->getTimestamp());
    }

    /**
     * Bestätigung aus Schritt 1 oder null (fehlt, abgelaufen oder ohne Link); leer = Platzhalter.
     *
     * @return array{challenge: string, masked: string}|null
     */
    public static function pendingChallenge(Request $request): ?array
    {
        $data = $request->session()->get(self::CHALLENGE);
        if (! is_array($data) || ! is_string($data['challenge'] ?? null) || self::pendingToken($request) === null) {
            return null;
        }
        if (now()->getTimestamp() - (int) ($data['at'] ?? 0) > 60 * ParentOneTimeCode::minutes()) {
            $request->session()->forget(self::CHALLENGE);

            return null;
        }

        return ['challenge' => $data['challenge'], 'masked' => (string) ($data['masked'] ?? '')];
    }

    /** Nach Link, Zugangscode und Einmalcode: neue Sitzungs-ID, Sitzung an den Zugang binden. Ohne Sitzung des Core nur für den Testmodus. */
    public static function start(Request $request, ParentAccess $access, ?GuestSession $guest): void
    {
        $now = now()->getTimestamp();
        $request->session()->forget([self::TOKEN, self::CHALLENGE, TestMode::SESSION_PARENT]);
        $request->session()->regenerate(true);   // der bisherige Datensatz gilt nicht weiter (Auflage 2175)
        $request->session()->put(self::KEY, [
            'access_id' => $access->id,
            'guest' => $guest?->id,
            'version' => $access->session_version,
            'started_at' => $now,
            'seen_at' => $now,
        ]);
    }

    public static function end(Request $request): void
    {
        $guest = self::data($request)['guest'] ?? null;
        if ($guest !== null) {
            GuestAccess::end($guest);
        }
        $request->session()->forget([self::KEY, self::TOKEN, self::CHALLENGE, TestMode::SESSION_PARENT]);
        $request->session()->regenerate(true);   // der bisherige Datensatz gilt nicht weiter (Auflage 2175)
        // Browser-Historie der Elternseiten (verschlüsselt) beim nächsten Seitenaufruf leeren (Auflage 736)
        Inertia::clearHistory();
    }

    /** @return array{access_id: string, guest: string|null, version: int, started_at: int, seen_at: int}|null */
    public static function data(Request $request): ?array
    {
        $data = $request->session()->get(self::KEY);
        if (! is_array($data) || ! is_string($data['access_id'] ?? null)) {
            return null;
        }

        return [
            'access_id' => $data['access_id'],
            'guest' => is_string($data['guest'] ?? null) ? $data['guest'] : null,
            'version' => (int) ($data['version'] ?? -1),
            'started_at' => (int) ($data['started_at'] ?? 0),
            'seen_at' => (int) ($data['seen_at'] ?? 0),
        ];
    }

    /**
     * Leerlauf oder absolute Dauer überschritten?
     *
     * @param  array{access_id: string, guest: string|null, version: int, started_at: int, seen_at: int}  $data
     */
    public static function expired(array $data): bool
    {
        $now = now()->getTimestamp();

        return $now - $data['seen_at'] > 60 * self::idleMinutes()
            || $now - $data['started_at'] > 60 * self::absoluteMinutes();
    }

    /**
     * Restzeit für die Warnung vor dem Ablauf (WCAG 2.2.1): Sekunden bis zum Leerlauf-Ende (nach diesem Aufruf) und bis
     * zum absoluten Ende.
     *
     * @return array{idle_seconds: int, absolute_seconds: int}
     */
    public static function remaining(Request $request): array
    {
        $data = self::data($request);
        $absolute = $data !== null ? max(0, $data['started_at'] + 60 * self::absoluteMinutes() - now()->getTimestamp()) : 0;

        return ['idle_seconds' => 60 * self::idleMinutes(), 'absolute_seconds' => $absolute];
    }

    public static function access(Request $request): ParentAccess
    {
        $access = $request->attributes->get(self::ATTRIBUTE);
        if (! $access instanceof ParentAccess) {
            abort(401);
        }

        return $access;
    }

    public static function student(Request $request): TransitionStudent
    {
        return self::access($request)->student;
    }

    public static function idleMinutes(): int
    {
        return max(1, (int) config('registry.parents.idle_minutes', 15));
    }

    public static function absoluteMinutes(): int
    {
        return max(1, (int) config('registry.parents.absolute_minutes', 60));
    }
}
