<?php

namespace App\Access;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Zweiter Weg neben der Mail, wenn die Technik etwas am E-Mail-Versand ändert (#322, Auflage 1362): Hinweis in der Registry für
 * die Schulleitung und alle, die als zweite Person genehmigen. Die Mail geht über die geänderte Verbindung und könnte ausbleiben.
 */
final class MailSettingsNotice
{
    /** Vermerk in `settings`: letzte Änderung. Keine Einstellung der Oberfläche. */
    public const KEY = 'access.mail_settings_changed_at';

    private const DAYS = 30;

    public static function mark(): void
    {
        try {
            DB::table('settings')->updateOrInsert(['key' => self::KEY], ['value' => json_encode(now()->toIso8601String()), 'updated_at' => now()]);
        } catch (Throwable $e) {
            report($e);   // die Mail geht trotzdem hinaus
        }
    }

    /** Text für dieses Konto, null ohne Änderung in den letzten 30 Tagen oder wenn das Konto nicht zuständig ist. */
    public static function for(User $user): ?string
    {
        if (! RoleModel::active()) {
            return null;
        }
        try {
            $value = DB::table('settings')->where('key', self::KEY)->value('value');
            $at = is_string($value) ? Carbon::parse((string) json_decode($value)) : null;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
        if ($at === null || $at->isBefore(now()->subDays(self::DAYS)) || ! (AccountRights::has($user, 'roles.confirm') || AccountRights::isSchoolHead($user))) {
            return null;
        }

        return 'Zuletzt am '.$at->setTimezone('Europe/Zurich')->format('d.m.Y').' hat die Technik den E-Mail-Versand geändert. War das nicht vorgesehen, klären Sie es bitte sofort. Wer es war, steht im Sicherheitsprotokoll.';
    }
}
