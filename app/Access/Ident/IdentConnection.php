<?php

namespace App\Access\Ident;

use EduKSX\Core\Events\IdentAccountEvents;
use EduKSX\Core\Events\PlatformEventReceived;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Federation\Identity;
use EduKSX\Core\Federation\ModuleAssignment;
use EduKSX\Core\Federation\Provider;
use EduKSX\Core\Problem\ProblemException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * Anbindung an EduKSX-Ident (#430, KONZEPT-PLATTFORM S3, S4): Kontomodell, Abschluss der Anmeldung und Ereignisse beim
 * Core eintragen.
 *
 * Ist die Anbindung ausgeschaltet, kennt der Core den Aussteller nicht und nähme Sperren und Löschungen ohne Wirkung an.
 * Solange Verknüpfungen bestehen, weist die Registry sie darum mit einem Fehler ab: Ident wiederholt.
 */
final class IdentConnection
{
    /** Gesetzt, wenn Aussteller oder Client-ID eingetragen, aber ungültig sind. */
    public const INVALID = 'registry.ident_invalid';

    /**
     * Ungültig eingetragenes Ident gilt als ausgeschaltet (Auflage 1378). Der Core liest den Aussteller auch beim Sperren,
     * Lösen und Löschen eines Kontos; mit einem ungültigen Eintrag bräche er dort ab. Vor den Routen des Core aufrufen.
     */
    public static function dropInvalid(): void
    {
        $providers = config('eduksx.federation.providers');
        if (! is_array($providers) || ! is_array($providers[IdentLogin::PROVIDER] ?? null)) {
            return;
        }
        try {
            Provider::fromArray(IdentLogin::PROVIDER, $providers[IdentLogin::PROVIDER]);
        } catch (InvalidArgumentException) {
            unset($providers[IdentLogin::PROVIDER]);
            config([
                self::INVALID => true,
                'eduksx.federation.providers' => $providers,
                'eduksx.federation.ident_provider' => null,
                'eduksx.federation.routes' => false,
            ]);
        }
    }

    public static function register(): void
    {
        Federation::accountsUsing(new IdentAccounts);
        Federation::completeUsing(fn (Request $request, Identity $identity, array $profile, ?ModuleAssignment $assignment) => IdentLogin::complete($request, $identity, $profile, $assignment));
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
