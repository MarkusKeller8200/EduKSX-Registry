<?php

namespace App\Access;

use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Offene Links zum Setzen des Passworts (#408, Auflage 1287). Ein Link ist an den Passwort-Hash gebunden
 * ({@see AccountAdministration::passwordVersion()}); ein neues, unbekanntes Passwort macht ihn ungültig. Betroffen sind
 * nur Konten, denen innerhalb der Gültigkeit ein Link gesendet wurde und die ihn noch nicht benutzt haben. Konten aus
 * `registry:konto-anlegen` erhalten keinen Link und behalten ihr Passwort.
 */
final class PasswordLinks
{
    /** Diese Schritte senden einen Link. */
    private const ISSUED = ['account.created', 'password.reset', 'primary_staff.confirmed', 'primary_staff.password_reset'];

    /** Diese Schritte senden einen Link nur an Konten, die sich noch nie angemeldet haben. */
    private const ISSUED_BEFORE_LOGIN = ['delivery.invited', 'delivery.reminded'];

    private const USED = 'password.set';

    /** @return list<string> Kennungen der Konten mit offenem Link */
    public static function open(): array
    {
        $open = [];
        $beforeLogin = [];
        $events = DB::table(SecurityLog::table())
            ->whereIn('action', [...self::ISSUED, ...self::ISSUED_BEFORE_LOGIN, self::USED])
            ->where('occurred_at', '>=', now()->utc()->subHours(AccountAdministration::invitationHours())->toDateTimeString())
            ->orderBy('id')->get(['action', 'actor_type', 'details']);
        foreach ($events as $event) {
            $details = json_decode((string) $event->details, true);
            $id = is_array($details) ? ($details['user_id'] ?? null) : null;
            if (! is_string($id)) {
                continue;
            }
            if ($event->action === self::USED) {
                unset($open[$id], $beforeLogin[$id]);
            } elseif (in_array($event->action, self::ISSUED_BEFORE_LOGIN, true)) {
                $beforeLogin[$id] = true;
            } elseif ($event->actor_type === 'user') {
                // ohne handelnde Person: registry:konto-anlegen, zeigt das Passwort an und sendet keinen Link
                $open[$id] = true;
            }
        }
        if ($beforeLogin !== []) {
            // ohne Eloquent: der Notfall betrifft alle Schulen der Instanz
            foreach (DB::table('users')->whereIn('id', array_keys($beforeLogin))->whereNull('last_login_on')->pluck('id') as $id) {
                $open[(string) $id] = true;
            }
        }

        return array_map(strval(...), array_keys($open));
    }

    /** Alle offenen Links ungültig machen; gibt die Anzahl der Konten zurück. */
    public static function revokeOpen(): int
    {
        $count = 0;
        foreach (self::open() as $id) {
            $count += DB::table('users')->where('id', $id)->update(['password' => Hash::make(AccountAdministration::unusablePassword())]);
        }

        return $count;
    }
}
