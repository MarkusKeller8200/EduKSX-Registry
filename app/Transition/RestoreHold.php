<?php

namespace App\Transition;

use App\Models\TransitionRound;
use App\Models\TransitionScope;
use App\Support\Organization;
use Carbon\CarbonInterface;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Facades\DB;

/**
 * Nach dem Zurückspielen einer Sicherung (#510, Auflage 1516): Seither abgeschlossene Einschulungen, widerrufene Links und beendete Freigaben
 * lebten sonst still wieder auf. Die Zugänge zu jeder offenen Einschulung bleiben gesperrt ({@see TransitionRound::isAccessible()}), bis die
 * Schulverwaltung den Stand bestätigt oder abschliesst. So lange geht auch nichts hinaus: keine Mails, auch keine alten Aufträge aus der
 * Sicherung (Auflage 1534), und keine Meldung eines offenen Übertritts an EduKSX-Ident.
 */
final class RestoreHold
{
    /** Alle offenen Einschulungen der Schule sperren, auch schon gesperrte: Es gilt das letzte Zurückspielen. Gibt die Anzahl zurück. */
    public static function hold(?CarbonInterface $backupAt = null): int
    {
        return DB::transaction(function () use ($backupAt): int {
            $count = TransitionRound::query()->where('status', RoundStatus::Open->value)->toBase()->increment('lock_version', 1, [
                'restored_at' => now(),
                'restored_backup_at' => $backupAt?->copy()->setTimezone((string) config('app.timezone')),
                'updated_at' => now(),
            ]);
            if ($count > 0) {
                SecurityLog::record('round.restore_held', Organization::id(), ['count' => $count, 'backup_at' => $backupAt?->toIso8601String()], actor: Actor::system());
            }

            return $count;
        });
    }

    /** Stand bestätigt: Die Zugänge gelten wieder, soweit sie nicht aus einem anderen Grund beendet sind. */
    public static function confirm(TransitionRound $round): bool
    {
        return DB::transaction(function () use ($round): bool {
            $locked = TransitionRound::query()->whereKey($round->id)->lockForUpdate()->first();
            if ($locked === null || ! $locked->isHeld()) {
                return false;
            }
            $since = $locked->restored_at?->toIso8601String();
            $locked->forceFill(['restored_at' => null, 'restored_backup_at' => null])->save();
            // Ident kann einen neueren Stand kennen: den bestätigten gleich neu melden, nicht erst mit dem täglichen Abgleich
            TransitionScope::query()->where('transition_round_id', $locked->id)->where('state', TransitionScope::OPEN)->whereNotNull('reported_at')->toBase()
                ->update(['confirmed_sequence' => null, 'confirmed_at' => null, 'next_attempt_at' => null, 'updated_at' => now()]);
            SecurityLog::record('round.restore_confirmed', $locked->organization_id, ['round_id' => $locked->id, 'held_since' => $since]);

            return true;
        });
    }
}
