<?php

namespace App\Access\Ident;

use App\Access\RoleModel;
use App\Support\Organization;
use EduKSX\Core\Access\AccessState;
use EduKSX\Core\Access\IdentTransitions;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Federation\FederationFailed;
use EduKSX\Core\Federation\Identity;
use Illuminate\Http\Request;

/**
 * Rollen und zweiter Faktor aus EduKSX-Ident (#432, Pakete A und B), nur gemeinsam. Einzige Stelle, die den Core dafür
 * einstellt. Ab Werk aus: Es gibt noch keine Umgebungsvariable, bis Zuordnung und Anzeigen gebaut sind.
 *
 * Eingeschaltet gilt je Sitzung genau eine Quelle: über Ident angemeldet die Rollen aus dem Token, sonst die lokalen.
 */
final class IdentRoles
{
    public const SWITCH = 'registry.ident_roles';

    /** Dem Core die Quelle nennen. Im `register()`, nach dem Rollenmodell und vor den Routen des Core. */
    public static function apply(): void
    {
        Federation::organizationUsing(null);
        if (config(self::SWITCH.'.enabled') !== true || self::problems() !== []) {
            return;
        }
        $provider = 'eduksx.federation.providers.'.IdentLogin::PROVIDER;
        config([
            $provider.'.kind' => 'ident',
            $provider.'.second_factor' => true,
            'eduksx.access_state.ident_url' => config(self::SWITCH.'.url'),
            'eduksx.access_state.token' => config(self::SWITCH.'.token'),
            'eduksx.access_state.local_with_ident' => true,
        ]);
        // Das Token muss die Schule dieser Instanz nennen, geprüft vor der Anmeldung (R5)
        Federation::organizationUsing(static fn (): string => Organization::id());
    }

    /**
     * Was zum Einschalten fehlt. Mit einer Lücke bleibt der Schalter ohne Wirkung.
     *
     * @return list<string>
     */
    public static function problems(): array
    {
        $url = config(self::SWITCH.'.url');

        return array_values(array_filter([
            RoleModel::stage() !== RoleModel::ON ? 'Rollenmodell: REGISTRY_ACCESS_CORE=ein.' : null,
            ! is_array(config('eduksx.federation.providers.'.IdentLogin::PROVIDER)) ? 'Die Anmeldung mit EduKSX-Ident ist nicht eingerichtet.' : null,
            ! is_string($url) || ! str_starts_with($url, 'https://') || filter_var($url, FILTER_VALIDATE_URL) === false ? 'Die Adresse von EduKSX-Ident fehlt oder ist keine https-Adresse.' : null,
            ! is_string(config(self::SWITCH.'.token')) || config(self::SWITCH.'.token') === '' ? 'Das Token für den Sperrstand fehlt.' : null,
            ...(RoleModel::withoutRealData() ? [] : AccessState::besideProblems()),
        ]));
    }

    /** Kommen Rollen und zweiter Faktor aus Ident? */
    public static function enabled(): bool
    {
        return AccessState::connected();
    }

    /** Läuft diese Sitzung über Ident, mit Rollen und zweitem Faktor von dort? */
    public static function session(Request $request): bool
    {
        return self::enabled() && $request->hasSession() && IdentLogin::session($request);
    }

    /**
     * Vor der Suche nach einem Konto prüfen, damit die Antwort nichts über Konten verrät (R9). Ohne Zuordnung der Schule
     * keine Anmeldung: Schon die erste ordnete sie sonst zu, und die lokalen Rollen ruhten (MX9, MX19).
     */
    public static function assertLogin(Identity $identity): void
    {
        if (! self::enabled()) {
            return;
        }
        if (! RoleModel::active() || IdentTransitions::ledSince(Organization::id()) === null) {
            throw FederationFailed::because('not_configured');
        }
        if (! $identity->providerFactor) {
            throw FederationFailed::because('denied');   // ohne belegten zweiten Faktor; eigener Code fehlt im Core
        }
    }
}
