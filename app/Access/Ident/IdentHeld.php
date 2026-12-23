<?php

namespace App\Access\Ident;

use App\Models\User;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Von Ident gemeldete Sperren und Löschungen, welche die Registry zurückhält (#430, Auflagen 1295, 1298): jede Löschung,
 * und Sperren des letzten Kontos der Administration. Der Vermerk steht am Konto (#436) und endet
 * - bei einer Löschung nur mit dem Entscheid: löschen oder behalten (App\Access\AccountErasure);
 * - bei einer Sperre, sobald das Konto gesperrt wird (User::booted).
 */
final class IdentHeld
{
    public const ACTION = 'account.ident_held';

    public const LOCK = 'lock';

    public const DELETE = 'delete';

    /** Festhalten, einmal je Konto und Art (Ident wiederholt die Zustellung); eine Löschung sperrt das Konto. */
    public static function report(string $accountId, string $kind): void
    {
        if (User::query()->find($accountId) === null) {
            return;
        }
        $lastAdmin = ! IdentAccounts::block($accountId);
        Log::error('registry.ident.held', ['kind' => $kind]);
        DB::transaction(function () use ($accountId, $kind, $lastAdmin): void {
            $user = User::query()->lockForUpdate()->find($accountId);
            // eine Löschung geht vor; eine Sperre, die inzwischen gelang, ist erledigt
            if (! $user instanceof User || in_array($user->ident_held, [$kind, self::DELETE], true) || ($kind === self::LOCK && ! $user->isActive())) {
                return;
            }
            $user->forceFill(['ident_held' => $kind, 'ident_held_at' => now()])->save();
            SecurityLog::step(self::ACTION, ['type' => 'account', 'id' => $accountId], 'denied', $user->organization_id,
                ['kind' => $kind, 'last_admin' => $lastAdmin], null, Actor::system());
        });
    }

    /** @return array<string, 'delete'|'lock'> offene Meldungen: Konto-ID → Art */
    public static function open(): array
    {
        $open = [];
        foreach (User::query()->whereNotNull('ident_held')->pluck('ident_held', 'id') as $id => $kind) {
            $open[(string) $id] = $kind === self::DELETE ? self::DELETE : self::LOCK;
        }

        return $open;
    }
}
