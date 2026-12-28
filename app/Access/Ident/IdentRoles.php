<?php

namespace App\Access\Ident;

use App\Access\RoleModel;
use App\Support\Organization;
use App\Transition\Access\TransitionCodes;
use EduKSX\Core\Access\AccessState;
use EduKSX\Core\Access\IdentTransitions;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Federation\FederationFailed;
use EduKSX\Core\Federation\Identity;
use Illuminate\Http\Request;

/**
 * Rollen und zweiter Faktor aus EduKSX-Ident (#432, Pakete A und B), nur gemeinsam. Einzige Stelle, die den Core dafür
 * einstellt. Ab Werk aus (`REGISTRY_IDENT_ROLES`), mit echten Daten noch gesperrt.
 *
 * Eingeschaltet gilt je Sitzung genau eine Quelle: über Ident angemeldet die Rollen aus dem Token, sonst die lokalen.
 */
final class IdentRoles
{
    public const GRANTED_THERE = 'Funktionen vergibt die Schule in EduKSX-Ident, nicht in der Registry.';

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
            // Entzug wirkt sofort, nicht erst mit dem Abgleich jede Minute (R11, 1384); der Zwischenspeicher enthält den Eintrag schon
            'eduksx.manifest.events_consumed' => array_values(array_unique([...(array) config('eduksx.manifest.events_consumed'), AccessState::EVENT])),
        ]);
        if (IdentNewAccounts::wanted() || TransitionCodes::wanted()) {
            // auch für abgebende Lehrpersonen (#510). Name und Adresse fordert der Core damit nur für ein neues Konto an, nach der bestätigten Hinweisseite (FA8)
            config(['eduksx.federation.profile_claims' => IdentNewAccounts::CLAIMS]);
        }
        // Das Token muss die Schule dieser Instanz nennen, geprüft vor der Anmeldung (R5)
        Federation::organizationUsing(static fn (): string => Organization::id());
    }

    /**
     * Was zum Einschalten fehlt. Mit einer Lücke kommen keine Rollen aus Ident, und verknüpfte Konten haben keine ({@see broken()}).
     *
     * @return list<string>
     */
    public static function problems(): array
    {
        $url = config(self::SWITCH.'.url');

        return array_values(array_filter([
            RoleModel::withoutRealData() ? null : 'Mit echten Daten noch gesperrt (docs/DATENSCHUTZ.md, Auflagen 1319 bis 1321 und 1380 bis 1409).',
            RoleModel::stage() !== RoleModel::ON ? 'Rollenmodell: REGISTRY_ACCESS_CORE=ein.' : null,
            ! is_array(config('eduksx.federation.providers.'.IdentLogin::PROVIDER)) ? 'Die Anmeldung mit EduKSX-Ident ist nicht eingerichtet.' : null,
            ! is_string($url) || ! str_starts_with($url, 'https://') || filter_var($url, FILTER_VALIDATE_URL) === false ? 'Die Adresse von EduKSX-Ident fehlt oder ist keine https-Adresse.' : null,
            ! is_string(config(self::SWITCH.'.token')) || config(self::SWITCH.'.token') === '' ? 'Das Token für den Sperrstand fehlt.' : null,
        ]));
    }

    /**
     * Eingeschaltet, aber unvollständig: Dann haben verknüpfte Konten keine Rechte. Sonst gälten nach einem Fehler in der
     * Umgebung still wieder ihre lokalen Rollen (Auflage 1384).
     */
    public static function broken(): bool
    {
        return config(self::SWITCH.'.enabled') === true && ! self::enabled();
    }

    /** Kommen Rollen und zweiter Faktor aus Ident? */
    public static function enabled(): bool
    {
        return AccessState::connected();
    }

    /** Führt Ident die Rollen dieser Schule? Dann vergibt sie nur Ident (#432 R16), auch bei einer Lücke in der Umgebung. */
    public static function leads(): bool
    {
        return (self::enabled() || self::broken()) && IdentTransitions::ledSince(Organization::id()) !== null;
    }

    /** Ist die Anmeldung über Ident möglich? Ohne Zuordnung der Schule weist {@see assertLogin()} jede ab. */
    public static function loginOpen(): bool
    {
        return IdentLogin::enabled() && self::enabled() && self::leads();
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
            throw FederationFailed::because('factor_missing');
        }
    }
}
