<?php

namespace App\Transition\Access;

use App\Models\AccessLink;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Sitzung der Klassenlehrperson (Konzept §3, Auflage 7): getrennt vom Login der Verwaltung, an genau einen Link
 * gebunden (eine Klasse). 30 Minuten Leerlauf, 4 Stunden absolut; für die Rückseite zusätzlich ein frischer Code
 * (höchstens 15 Minuten alt) und höchstens 2 Stunden Sitzung (Auflage 40).
 */
final class TransitionSession
{
    public const PENDING = 'transition.pending_link_id';

    public const KEY = 'transition.access';

    public const ATTRIBUTE = 'transition_access';

    public static function pending(Request $request, AccessLink $link): void
    {
        $request->session()->put(self::PENDING, $link->id);
    }

    public static function pendingLink(Request $request): ?AccessLink
    {
        $id = $request->session()->get(self::PENDING);
        $link = is_string($id) ? AccessLink::query()->find($id) : null;

        return $link !== null && InvitationService::usable($link) && $link->locked_at === null ? $link : null;
    }

    /** Nach richtigem Code: neue Sitzungs-ID, Sitzung an den Link binden. */
    public static function start(Request $request, AccessLink $link): void
    {
        $now = now()->getTimestamp();
        $request->session()->forget(self::PENDING);
        $request->session()->regenerate(true);   // der bisherige Datensatz gilt nicht weiter (#808, Auflage 2176)
        $request->session()->put(self::KEY, ['link_id' => $link->id, 'started_at' => $now, 'seen_at' => $now, 'code_at' => $now]);
    }

    /** Erneuter Code in laufender Sitzung (Step-up für die Rückseite). */
    public static function refreshCode(Request $request): void
    {
        $data = self::data($request);
        if ($data !== null) {
            $data['code_at'] = now()->getTimestamp();
            $request->session()->put(self::KEY, $data);
        }
    }

    /** Leerlauf oder Höchstdauer der Sitzung abgelaufen (Auflage 7)? */
    public static function expired(Request $request): bool
    {
        $data = self::data($request);
        $now = now()->getTimestamp();

        return $data !== null && (
            $now - $data['seen_at'] > 60 * (int) config('registry.access.idle_minutes', 30)
            || $now - $data['started_at'] > 60 * (int) config('registry.access.absolute_minutes', 240)
        );
    }

    public static function end(Request $request): void
    {
        // auch die Sicht aus dem Testmodus (KONZEPT-ADMIN AD23) endet
        $request->session()->forget([self::KEY, self::PENDING, 'testmode.transition']);
        $request->session()->regenerate(true);   // der bisherige Datensatz gilt nicht weiter (#808, Auflage 2176)
        // Browser-Historie der KLP-Seiten (verschlüsselt) beim nächsten Seitenaufruf leeren (#201, Auflage 648)
        Inertia::clearHistory();
    }

    /** @return array{link_id: string, started_at: int, seen_at: int, code_at: int}|null */
    public static function data(Request $request): ?array
    {
        $data = $request->session()->get(self::KEY);
        if (! is_array($data) || ! is_string($data['link_id'] ?? null)) {
            return null;
        }

        return [
            'link_id' => $data['link_id'],
            'started_at' => (int) ($data['started_at'] ?? 0),
            'seen_at' => (int) ($data['seen_at'] ?? 0),
            'code_at' => (int) ($data['code_at'] ?? 0),
        ];
    }

    /** Darf die Rückseite gezeigt werden (frischer Code, Sitzung nicht zu alt)? */
    public static function specialNeedsAllowed(Request $request): bool
    {
        $data = self::data($request);
        if ($data === null) {
            return false;
        }
        $now = now()->getTimestamp();

        return $now - $data['code_at'] <= 60 * (int) config('registry.access.special_needs_step_up_minutes', 15)
            && $now - $data['started_at'] <= 60 * (int) config('registry.access.special_needs_absolute_minutes', 120);
    }

    /** Sitzung für die Rückseite zu alt (über 2 Stunden): ganz neu anmelden statt Step-up. */
    public static function specialNeedsSessionExpired(Request $request): bool
    {
        $data = self::data($request);

        return $data === null
            || now()->getTimestamp() - $data['started_at'] > 60 * (int) config('registry.access.special_needs_absolute_minutes', 120);
    }

    public static function access(Request $request): TeacherAccess
    {
        $access = $request->attributes->get(self::ATTRIBUTE);
        if (! $access instanceof TeacherAccess) {
            abort(401);
        }

        return $access;
    }
}
