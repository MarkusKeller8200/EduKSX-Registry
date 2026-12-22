<?php

namespace App\Access;

use App\Models\User;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Data\DataChanges;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Facades\DB;

/**
 * Konto löschen (#410, Auflage 1285): gemeinsamer Weg für alle Stellen, damit die Kennung überall verschwindet.
 * Der Nachweis nennt das Konto nur als Ziel; `SecurityLog::forget()` entfernt danach die Kennung, das Pseudonym hält
 * die Kette gültig. Frühere Einträge mit der Kennung in den Angaben werden zur leeren Hülle, auch vor Ablauf der Frist.
 */
final class AccountDeletion
{
    /** @param  array<string, mixed>  $details  Angaben zum Nachweis, ohne Kennung des Kontos */
    public static function delete(User $user, string $action, array $details = [], ?Actor $actor = null): void
    {
        DB::transaction(function () use ($user, $action, $details, $actor): void {
            // zuerst das Konto sperren, wie beim Bestätigen: gleiche Reihenfolge Konto, dann Protokoll
            User::query()->whereKey($user->id)->lockForUpdate()->first();
            SecurityLog::step($action, ['type' => 'account', 'id' => $user->id], 'ok', $user->organization_id, $details, null, $actor);
            DataChanges::forget($user->id);
            SecurityLog::forget($user->id);
            $user->delete();
        });
    }
}
