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
    private const ISSUED = ['account.created', 'account.confirmation_sent', 'password.reset', 'primary_staff.confirmed', 'primary_staff.password_reset'];

    /** Diese Schritte senden einen Link nur mit der Angabe `password_link` (Konten ohne bisherige Anmeldung). */
    private const ISSUED_IF_MARKED = ['delivery.invited', 'delivery.reminded'];

    private const USED = 'password.set';

    /** @return list<string> Kennungen der Konten mit offenem Link */
    public static function open(): array
    {
        $open = [];
        $events = DB::table(SecurityLog::table())
            ->whereIn('action', [...self::ISSUED, ...self::ISSUED_IF_MARKED, self::USED])
            ->where('occurred_at', '>=', now()->utc()->subHours(AccountAdministration::longestInvitationHours())->toDateTimeString())
            ->orderBy('id')->get(['action', 'actor_type', 'details', 'erasable_value']);
        foreach ($events as $event) {
            $details = json_decode((string) $event->details, true);
            $id = AccountLog::accountOf($event);
            if ($id === null) {
                continue;
            }
            if ($event->action === self::USED) {
                unset($open[$id]);
            } elseif (in_array($event->action, self::ISSUED_IF_MARKED, true)) {
                // Einträge von vor #408 haben die Angabe nicht: im Zweifel gilt der Link als offen
                if (($details['password_link'] ?? true) === true) {
                    $open[$id] = true;
                }
            } elseif ($event->actor_type === 'user') {
                $open[$id] = true;
            } else {
                // registry:konto-anlegen (keine angemeldete Person) setzt ein Passwort: frühere Links gelten nicht mehr
                unset($open[$id]);
            }
        }

        // Startpasswörter (#593) unabhängig vom Alter: Die anlegende Person kennt sie, und ein Link lässt sich erneut senden
        foreach (DB::table('users')->whereNotNull('email_unconfirmed_since')->pluck('id') as $id) {
            $open[$id] = true;
        }

        return array_map(strval(...), array_keys($open));
    }

    /** Alle offenen Links ungültig machen; gibt die Anzahl der Konten zurück. */
    public static function revokeOpen(): int
    {
        // ohne Eloquent: der Notfall betrifft alle Schulen der Instanz. Hashes vor dem Protokoll lesen und nur bei
        // unverändertem Hash ersetzen: Ein inzwischen gesetztes Passwort hat den Link schon ungültig gemacht
        $hashes = DB::table('users')->pluck('password', 'id');
        $count = 0;
        foreach (self::open() as $id) {
            if (! $hashes->has($id)) {
                continue;
            }
            $unchanged = fn () => DB::table('users')->where('id', $id)->where('password', $hashes->get($id));
            // Ohne gültiges Startpasswort hilft die Bestätigung nicht mehr: Das Konto braucht eine Einladung (#593)
            $count += $unchanged()->whereNull('last_login_on')
                ->update(['password' => Hash::make(AccountAdministration::unusablePassword()), 'email_unconfirmed_since' => null])
                ?: $unchanged()->update(['password' => Hash::make(AccountAdministration::unusablePassword())]);
        }

        return $count;
    }
}
