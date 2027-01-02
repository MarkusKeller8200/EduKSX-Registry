<?php

namespace App\Support;

use App\Access\AccountRights;
use App\Demo\DemoMode;
use App\Jobs\Middleware\HoldMailForSignIn;
use App\Models\User;
use EduKSX\Core\Mail\MailConnections;
use Throwable;

/**
 * Warnung auf jeder Seite, wenn sich ein Versandkonto erneut bei Microsoft anmelden muss (#1071): Mails warten, also darf die
 * Meldung nicht per Mail kommen. Nur für Konten, die es beheben können (`settings.write`); ohne Adresse und ohne Namen der Verbindung.
 */
final class MailSignInNotice
{
    /** @return array{text: string, url: string}|null */
    public static function for(User $user): ?array
    {
        if (MailConnections::locked() || DemoMode::enabled() || ! AccountRights::has($user, 'settings.write')) {
            return null;
        }
        try {
            $outage = MailRouting::outage();
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        return $outage === null ? null : [
            'text' => 'Das Versandkonto muss bei Microsoft neu angemeldet und mit einer Testmail geprüft werden. '.($outage['over']
                ? 'E-Mails gehen nicht mehr hinaus und gelten als fehlgeschlagen. Nach der Testmail lassen sie sich unter «System» erneut senden.'
                : 'E-Mails warten bis zu '.MailRouting::WAIT_DAYS.' Tage und gehen danach innert '.intdiv(HoldMailForSignIn::WAIT, 60).' Minuten weg. Anmeldecodes kommen bis dahin nicht an.'),
            'url' => route('admin.mail.verbindungen', absolute: false),
        ];
    }
}
