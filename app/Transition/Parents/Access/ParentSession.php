<?php

namespace App\Transition\Parents\Access;

use App\Models\ParentAccess;
use App\Models\TransitionStudent;
use App\Testing\TestMode;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Sitzung des Elternzugangs (#224 E1b, Muster App\Transition\Access\TransitionSession): getrennt vom Login der
 * Verwaltung und vom Zugang der KLP, an genau einen Zugang gebunden (ein Kind, eine Person). 15 Minuten Leerlauf,
 * 1 Stunde absolut; `session_version` des Zugangs beendet laufende Sitzungen sofort (Widerruf, Sperre, neuer Code).
 *
 * Vor der Anmeldung hält die Sitzung nur den Hash des Link-Tokens (nicht das Token, nicht den Zugang): Die Code-Seite
 * sieht für gültige und ungültige Links gleich aus (Auflage 735).
 *
 * Zwischen Schritt 1 (Link und Papiercode) und Schritt 2 (Einmalcode, #322) hält die Sitzung die Bestätigung im
 * Klartext (nur hier, in der Datenbank nur ihr Hash), den Zeitpunkt und die gekürzte Adresse, höchstens so lange, wie der
 * Einmalcode gilt (Auflage 8).
 *
 * Für E2–E5: `ParentSession::access($request)` und `ParentSession::student($request)` liefern nach der Middleware
 * EnsureParentSession den Zugang bzw. das Kind; nie eine Kind-ID aus der Adresse verwenden.
 */
final class ParentSession
{
    public const PENDING = 'parents.pending_link_hash';

    public const KEY = 'parents.access';

    public const ATTRIBUTE = 'parent_access';

    public const CHALLENGE = 'parents.one_time_challenge';

    /** So viele frühere Bestätigungen passen in die Gültigkeit eines Einmalcodes */
    private const KEPT = 8;

    /** Link aus dem URL-Fragment merken (nur der Hash, ungeprüft). */
    public static function pending(Request $request, string $token): void
    {
        $hash = ParentAccessToken::hash($token);
        // derselbe Link nochmals geöffnet: Der eben gesendete Einmalcode bleibt einlösbar
        if (self::pendingHash($request) !== $hash) {
            $request->session()->forget(self::CHALLENGE);
        }
        $request->session()->put(self::PENDING, $hash);
    }

    public static function pendingHash(Request $request): ?string
    {
        $hash = $request->session()->get(self::PENDING);

        return is_string($hash) && strlen($hash) === 64 ? $hash : null;
    }

    /**
     * Nach Schritt 1: Bestätigung für Schritt 2 merken (ersetzt eine frühere). $keep behält die früheren: Auf Anforderung (#745) erfährt
     * die Sitzung nicht, ob die Drossel einen neuen Code verhinderte; dann gilt der bisherige weiter.
     */
    public static function challenge(Request $request, #[\SensitiveParameter] string $challenge, string $maskedEmail, bool $keep = false): void
    {
        $previous = $keep ? self::challenges($request) : [];
        $request->session()->put(self::CHALLENGE, ['challenge' => $challenge, 'at' => now()->getTimestamp(), 'masked' => $maskedEmail,
            'previous' => array_slice($previous, 0, self::KEPT)]);
    }

    /** @return list<string> gültige Bestätigungen dieser Sitzung, neueste zuerst; welche noch einen Code hat, weiss der Zugang */
    public static function challenges(Request $request): array
    {
        $current = self::pendingChallenge($request);
        if ($current === null) {
            return [];
        }

        return [$current['challenge'], ...array_values(array_filter((array) $request->session()->get(self::CHALLENGE.'.previous', []), is_string(...)))];
    }

    /** Liegt die letzte Bestätigung erst so kurz zurück? Dann gibt es noch keinen neuen Einmalcode (#745), entschieden nur nach der Sitzung. */
    public static function challengedWithin(Request $request, int $seconds): bool
    {
        return self::pendingChallenge($request) !== null
            && now()->getTimestamp() - (int) $request->session()->get(self::CHALLENGE.'.at') < $seconds;
    }

    /**
     * Gültige Bestätigung aus Schritt 1 oder null (fehlt, abgelaufen oder ohne Link).
     *
     * @return array{challenge: string, masked: string}|null
     */
    public static function pendingChallenge(Request $request): ?array
    {
        $data = $request->session()->get(self::CHALLENGE);
        if (! is_array($data) || ! is_string($data['challenge'] ?? null) || self::pendingHash($request) === null) {
            return null;
        }
        if (now()->getTimestamp() - (int) ($data['at'] ?? 0) > 60 * ParentOneTimeCode::minutes()) {
            $request->session()->forget(self::CHALLENGE);

            return null;
        }

        return ['challenge' => $data['challenge'], 'masked' => (string) ($data['masked'] ?? '')];
    }

    public static function forgetChallenge(Request $request): void
    {
        $request->session()->forget(self::CHALLENGE);
    }

    /** Nach Link, Papiercode und Einmalcode: neue Sitzungs-ID, Sitzung an den Zugang binden. */
    public static function start(Request $request, ParentAccess $access): void
    {
        $now = now()->getTimestamp();
        $request->session()->forget([self::PENDING, self::CHALLENGE, TestMode::SESSION_PARENT]);
        $request->session()->regenerate(true);   // der bisherige Datensatz gilt nicht weiter (Auflage 2175)
        $request->session()->put(self::KEY, [
            'access_id' => $access->id,
            'version' => $access->session_version,
            'started_at' => $now,
            'seen_at' => $now,
        ]);
    }

    public static function end(Request $request): void
    {
        $request->session()->forget([self::KEY, self::PENDING, self::CHALLENGE, TestMode::SESSION_PARENT]);
        $request->session()->regenerate(true);   // der bisherige Datensatz gilt nicht weiter (Auflage 2175)
        // Browser-Historie der Elternseiten (verschlüsselt) beim nächsten Seitenaufruf leeren (Auflage 736)
        Inertia::clearHistory();
    }

    /** @return array{access_id: string, version: int, started_at: int, seen_at: int}|null */
    public static function data(Request $request): ?array
    {
        $data = $request->session()->get(self::KEY);
        if (! is_array($data) || ! is_string($data['access_id'] ?? null)) {
            return null;
        }

        return [
            'access_id' => $data['access_id'],
            'version' => (int) ($data['version'] ?? -1),
            'started_at' => (int) ($data['started_at'] ?? 0),
            'seen_at' => (int) ($data['seen_at'] ?? 0),
        ];
    }

    /**
     * Leerlauf oder absolute Dauer überschritten?
     *
     * @param  array{access_id: string, version: int, started_at: int, seen_at: int}  $data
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
