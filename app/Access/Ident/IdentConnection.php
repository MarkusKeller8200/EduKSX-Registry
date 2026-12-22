<?php

namespace App\Access\Ident;

use EduKSX\Core\Events\IdentAccountEvents;
use EduKSX\Core\Events\PlatformEventReceived;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Federation\Identity;
use EduKSX\Core\Problem\ProblemException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;

/**
 * Anbindung an EduKSX-Ident (#430, KONZEPT-PLATTFORM S3, S4): Kontomodell, Abschluss der Anmeldung und Ereignisse beim
 * Core eintragen.
 *
 * Ist die Anbindung ausgeschaltet, kennt der Core den Aussteller nicht und nähme Sperren und Löschungen ohne Wirkung an.
 * Solange Verknüpfungen bestehen, weist die Registry sie darum mit einem Fehler ab: Ident wiederholt.
 */
final class IdentConnection
{
    public static function register(): void
    {
        Federation::accountsUsing(new IdentAccounts);
        Federation::completeUsing(fn (Request $request, Identity $identity) => IdentLogin::complete($request, $identity));
        Event::listen('eduksx:'.IdentAccountEvents::USER_DISABLED, self::refuseWhileOff(...));
        Event::listen('eduksx:'.IdentAccountEvents::USER_DELETED, self::refuseWhileOff(...));
    }

    public static function refuseWhileOff(PlatformEventReceived $event): void
    {
        if (! IdentAccountEvents::enabled() && DB::table(Federation::TABLE)->exists()) {
            Log::error('registry.ident.events_while_off', ['type' => $event->type]);

            throw ProblemException::common(500, 'event_failed', 'Die Anbindung an Ident ist ausgeschaltet.');
        }
    }
}
