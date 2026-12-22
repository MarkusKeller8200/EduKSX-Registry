<?php

namespace App\Access\Ident;

use App\Models\User;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Von Ident gemeldete Sperren und Löschungen, welche die Registry zurückhält (#430, Auflagen 1295, 1298): jede Löschung,
 * und Sperren des letzten Kontos der Administration. Anzeige unter System, bis der Fall erledigt ist.
 */
final class IdentHeld
{
    public const ACTION = 'account.ident_held';

    public const LOCK = 'lock';

    public const DELETE = 'delete';

    /** Festhalten, höchstens einmal je Konto, Art und Tag (Ident wiederholt die Zustellung); eine Löschung sperrt das Konto. */
    public static function report(string $accountId, string $kind): void
    {
        $user = User::query()->find($accountId);
        if ($user === null) {
            return;
        }
        $lastAdmin = ! IdentAccounts::block($accountId);
        Log::error('registry.ident.held', ['kind' => $kind]);
        $known = DB::table('security_events')->where('action', self::ACTION)->where('target_id', $accountId)
            ->where('occurred_at', '>=', now()->subDay()->utc()->toDateTimeString())->pluck('details')
            ->contains(fn (mixed $details): bool => self::kind($details) === $kind);
        if (! $known) {
            SecurityLog::step(self::ACTION, ['type' => 'account', 'id' => $accountId], 'denied', $user->organization_id,
                ['kind' => $kind, 'last_admin' => $lastAdmin], null, Actor::system());
        }
    }

    /**
     * Offene Meldungen: Löschung, solange das Konto besteht; Sperre, solange es aktiv ist.
     *
     * @return array{delete: int, lock: int}
     */
    public static function open(): array
    {
        $rows = DB::table('security_events')->where('action', self::ACTION)->whereNotNull('target_id')->get(['target_id', 'details']);
        $users = User::query()->whereIn('id', $rows->pluck('target_id')->unique()->all())->get()->keyBy('id');
        $open = [self::DELETE => [], self::LOCK => []];
        foreach ($rows as $row) {
            $user = $users->get((string) $row->target_id);
            $kind = self::kind($row->details);
            if ($user !== null && ($kind === self::DELETE || ($kind === self::LOCK && $user->isActive()))) {
                $open[$kind][$user->id] = true;
            }
        }

        return [self::DELETE => count($open[self::DELETE]), self::LOCK => count($open[self::LOCK])];
    }

    private static function kind(mixed $details): ?string
    {
        $decoded = is_string($details) ? json_decode($details, true) : null;

        return is_array($decoded) && is_string($decoded['kind'] ?? null) ? $decoded['kind'] : null;
    }
}
