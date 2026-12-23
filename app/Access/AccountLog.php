<?php

namespace App\Access;

use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Facades\DB;

/**
 * Einträge im Sicherheitsprotokoll zu einem Konto (#436, Auflage 1339). Das betroffene Konto (`user_id`) steht als
 * leerbare Angabe ausserhalb der Kette (DB-Standard A7a Regel 10): Wird das Konto gelöscht, verschwindet nur seine
 * Kennung. Aktion, Rolle, Zeitpunkt, handelnde Person und Geschäftsnummer bleiben als Nachweis lesbar. In den Angaben
 * stünde die Kennung in der Kette, und SecurityLog::forget() machte den ganzen Eintrag zur leeren Hülle.
 *
 * Nicht als Ziel (`target`): Mit einem Ziel ohne Ende gälten 10 statt 5 Jahre (config/eduksx.php › security_log).
 */
final class AccountLog
{
    /**
     * Wie SecurityLog::record(); `user_id` in den Angaben wird zur leerbaren Angabe.
     *
     * @param  array<string, mixed>  $details
     */
    public static function record(string $action, ?string $organizationId = null, array $details = [], ?string $reason = null, ?Actor $actor = null): string
    {
        $account = $details['user_id'] ?? null;
        unset($details['user_id']);

        return SecurityLog::step($action, null, null, $organizationId, $details, $reason, $actor,
            is_string($account) && $account !== '' ? ['name' => 'user_id', 'value' => $account] : null);
    }

    /**
     * Wie LocalLogin::log().
     *
     * @param  array<string, mixed>  $details
     */
    public static function log(string $event, ?string $organizationId = null, ?Actor $actor = null, array $details = [], ?string $reason = null): string
    {
        return self::record($event, $organizationId, $details, $reason, $actor);
    }

    /** Betroffenes Konto eines Eintrags; ältere Einträge (vor #436) nennen es in den Angaben. */
    public static function accountOf(object $event): ?string
    {
        if (is_string($event->erasable_value ?? null)) {
            return $event->erasable_value;
        }
        $details = is_string($event->details ?? null) ? json_decode($event->details, true) : null;
        $id = is_array($details) ? ($details['user_id'] ?? null) : null;

        return is_string($id) ? $id : null;
    }

    /** Kennung des Kontos in allen diesen Einträgen leeren; Einträge unter einem Halt folgen bei dessen Aufhebung. */
    public static function forget(string $accountId): void
    {
        $actions = DB::table(SecurityLog::table())->where('erasable_value', strtolower($accountId))->distinct()->pluck('action');
        foreach ($actions as $action) {
            SecurityLog::clearErasable((string) $action, null, [$accountId]);
        }
    }
}
