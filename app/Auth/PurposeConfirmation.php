<?php

namespace App\Auth;

use App\Http\Middleware\EnsureRecentTwoFactor;
use EduKSX\Core\Auth\StepUp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Neue Bestätigung mit dem zweiten Faktor für genau einen Abruf (#1029, Auflagen 2634, 2635): Anders als «frisch» (AD8) zählt weder
 * die Anmeldung noch eine Bestätigung für etwas anderes. Die Sitzung merkt sich eine zufällige Kennung mit Zweck; nur das
 * Fenster, das diese Kennung mitgibt, bestätigt sie, und sie gilt einmal und nur für dieses Konto. Eingelöste Kennungen merkt sich der
 * Zwischenspeicher, weil eine gleichzeitige Anfrage den alten Stand der Sitzung zurückschreiben kann.
 */
final class PurposeConfirmation
{
    /** Merkmal an den Adressen der Bestätigung */
    public const PARAMETER = 'bestaetigung';

    private const SESSION = 'auth.purpose_confirmation';

    private const SESSION_TAB = 'auth.purpose_confirmation_tab';

    /** Einlösen: true genau einmal nach der Bestätigung für diesen Zweck. */
    public static function consume(Request $request, string $purpose): bool
    {
        $entry = self::entry($request);
        if ($entry === null || $entry['purpose'] !== $purpose || $entry['confirmed_at'] === null || self::expired($entry['confirmed_at'])
            || ! Cache::add('purpose-confirmation:'.hash('sha256', $entry['id']), true, 2 * TwoFactor::minutes() * 60)) {
            return false;
        }
        $request->session()->forget(self::SESSION);

        return true;
    }

    /** Antwort 423 wie {@see EnsureRecentTwoFactor}, mit neuer Kennung für diesen Zweck. */
    public static function ask(Request $request, string $purpose): JsonResponse
    {
        $id = Str::random(40);
        $request->session()->put(self::SESSION, ['id' => $id, 'user' => $request->user()?->getAuthIdentifier(), 'purpose' => $purpose, 'asked_at' => now()->getTimestamp(), 'confirmed_at' => null]);

        return EnsureRecentTwoFactor::question($request, [self::PARAMETER => $id]);
    }

    /** Nach dem richtigen Code auf der Adresse mit der Kennung. */
    public static function confirm(Request $request, mixed $id): void
    {
        $entry = self::entry($request);
        if ($entry !== null && is_string($id) && hash_equals($entry['id'], $id) && ! self::expired($entry['asked_at'])) {
            $request->session()->put(self::SESSION, ['confirmed_at' => now()->getTimestamp()] + $entry);
        }
    }

    /** Bestätigung bei EduKSX-Ident im neuen Tab beginnt: Es zählt nur eine, die danach eintrifft. */
    public static function startTab(Request $request, mixed $id): void
    {
        if (is_string($id)) {
            $request->session()->put(self::SESSION_TAB, ['id' => $id, 'at' => now()->getTimestamp(), 'before' => (int) $request->session()->get(StepUp::SESSION, 0)]);
        } else {
            $request->session()->forget(self::SESSION_TAB);
        }
    }

    /** Rückkehr aus EduKSX-Ident; den Zeitpunkt setzt nur der Core nach seiner Prüfung. */
    public static function finishTab(Request $request): void
    {
        $tab = $request->session()->pull(self::SESSION_TAB);
        $at = (int) $request->session()->get(StepUp::SESSION, 0);
        if (is_array($tab) && $at >= (int) $tab['at'] && $at !== (int) $tab['before']) {
            self::confirm($request, $tab['id']);
        }
    }

    /** @return array{id: string, user: mixed, purpose: string, asked_at: int, confirmed_at: int|null}|null */
    private static function entry(Request $request): ?array
    {
        /** @var array{id: string, user: mixed, purpose: string, asked_at: int, confirmed_at: int|null}|null $entry */
        $entry = $request->session()->get(self::SESSION);

        return $entry !== null && $entry['user'] === $request->user()?->getAuthIdentifier() ? $entry : null;
    }

    private static function expired(int $at): bool
    {
        return now()->getTimestamp() - $at > TwoFactor::minutes() * 60;
    }
}
