<?php

namespace App\Access;

use App\Models\User;
use Closure;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Data\DataChanges;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Facades\DB;

/**
 * Konto löschen (#410, Auflage 1285): gemeinsamer Weg für alle Stellen, damit die Kennung überall verschwindet.
 * Der Nachweis nennt das Konto nur als Ziel; `SecurityLog::forget()` entfernt danach die Kennung, das Pseudonym hält
 * die Kette gültig. Frühere Einträge mit der Kennung in den Angaben werden zur leeren Hülle, auch vor Ablauf der Frist.
 *
 * Bedingungen, die sich bis zur Sperre ändern können, gehören in `$assert` (#417): Es erhält das gesperrte, neu
 * gelesene Konto und bricht mit einer Ausnahme ab; dann bleibt alles unverändert.
 */
final class AccountDeletion
{
    /**
     * @param  array<string, mixed>  $details  Angaben zum Nachweis, ohne Kennung des Kontos
     * @param  (Closure(User): void)|null  $assert  Prüfung nach der Sperre
     * @return bool false, wenn das Konto inzwischen gelöscht ist
     */
    public static function delete(User $user, string $action, array $details = [], ?Actor $actor = null, ?Closure $assert = null): bool
    {
        return DB::transaction(function () use ($user, $action, $details, $actor, $assert): bool {
            // zuerst das Konto sperren, wie beim Bestätigen: gleiche Reihenfolge Konto, dann Protokoll
            $locked = User::query()->lockForUpdate()->find($user->id);
            if (! $locked instanceof User) {
                return false;
            }
            if ($assert !== null) {
                $assert($locked);
            }
            SecurityLog::step($action, ['type' => 'account', 'id' => $user->id], 'ok', $user->organization_id, $details, null, $actor);
            DataChanges::forget($user->id);
            SecurityLog::forget($user->id);
            $user->delete();

            return true;
        });
    }
}
