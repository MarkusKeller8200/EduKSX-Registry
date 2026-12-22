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
     * Offene Meldungen je Konto: Löschung, solange das Konto besteht (auch wenn es wieder entsperrt wurde); Sperre, bis
     * das Konto seither einmal gesperrt war.
     *
     * @return array<string, 'delete'|'lock'> Konto-ID → Art; eine Löschung geht vor
     */
    public static function open(): array
    {
        $rows = DB::table('security_events')->where('action', self::ACTION)->whereNotNull('target_id')->orderBy('occurred_at')->get(['target_id', 'details', 'occurred_at']);
        if ($rows->isEmpty()) {
            return [];
        }
        $users = User::query()->whereIn('id', $rows->pluck('target_id')->unique()->all())->get()->keyBy('id');
        $open = [];
        foreach ($rows as $row) {
            $user = $users->get((string) $row->target_id);
            $kind = self::kind($row->details);
            if ($user === null) {
                continue;
            }
            if ($kind === self::DELETE) {
                $open[$user->id] = self::DELETE;
            } elseif ($kind === self::LOCK && ! isset($open[$user->id]) && $user->isActive() && ! self::disabledSince($user, (string) $row->occurred_at)) {
                $open[$user->id] = self::LOCK;
            }
        }

        return $open;
    }

    /** Wurde das Konto seit der Meldung gesperrt? Dann ist sie erledigt, auch wenn es heute wieder aktiv ist. */
    private static function disabledSince(User $user, string $since): bool
    {
        return DB::table('security_events')->where('action', 'account.disabled')->where('occurred_at', '>=', $since)->pluck('details')
            ->contains(fn (mixed $details): bool => is_string($details) && (json_decode($details, true)['user_id'] ?? null) === $user->id);
    }

    private static function kind(mixed $details): ?string
    {
        $decoded = is_string($details) ? json_decode($details, true) : null;

        return is_array($decoded) && is_string($decoded['kind'] ?? null) ? $decoded['kind'] : null;
    }
}
