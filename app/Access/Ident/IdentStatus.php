<?php

namespace App\Access\Ident;

use EduKSX\Core\Events\IdentAccountEvents;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Settings\Settings;
use Illuminate\Support\Facades\DB;

/** Zustand der Anbindung an EduKSX-Ident für Administration › System (#430): nur Status und Zahlen, nie Werte. */
final class IdentStatus
{
    /** @return list<array{name: string, status: 'ok'|'warning'|'error', text: string}> */
    public static function checks(): array
    {
        $on = Federation::enabled();
        $links = DB::table(Federation::TABLE)->exists();

        $checks = [
            ['name' => 'Anmeldung', ...self::login($on)],
            ['name' => 'Sperren und Löschungen', ...self::events($on, $links)],
        ];
        $issuer = config('eduksx.federation.providers.'.IdentLogin::PROVIDER.'.issuer');
        if ($on && DB::table(Federation::TABLE)->where('issuer', '!=', rtrim(trim((string) $issuer), '/'))->exists()) {
            $checks[] = ['name' => 'Verknüpfungen', ...self::error('Es bestehen Verknüpfungen mit einem anderen Aussteller: Für diese Konten wirken Sperren und Löschungen nicht. EDUKSX_IDENT_ISSUER prüfen.')];
        }
        $held = IdentHeld::open();
        if ($held[IdentHeld::DELETE] > 0) {
            $checks[] = ['name' => 'Gemeldete Löschungen', ...self::error("Konten: {$held[IdentHeld::DELETE]}. In EduKSX-Ident gelöscht, in der Registry gesperrt und nicht gelöscht. Einträge «".IdentHeld::ACTION.'» im Sicherheitsprotokoll nennen die Konten; über die Löschung entscheidet die Schule.')];
        }
        if ($held[IdentHeld::LOCK] > 0) {
            $checks[] = ['name' => 'Zurückgehaltene Sperren', ...self::error('Das letzte Konto mit Administration ist in EduKSX-Ident gesperrt, hier aber noch aktiv. Ein weiteres Konto mit Administration anlegen, danach dieses unter Benutzer sperren.')];
        }

        return $checks;
    }

    /** @return array{status: 'ok'|'warning'|'error', text: string} */
    private static function login(bool $on): array
    {
        if (! $on) {
            return self::ok('ausgeschaltet');
        }
        if ((string) app(Settings::class)->get('federation.'.IdentLogin::PROVIDER.'.client_secret') === '') {
            return self::warning('Es fehlt: EDUKSX_FEDERATION_IDENT_SECRET.');
        }

        return IdentAccountEvents::misconfiguration() === null
            ? self::ok('eingeschaltet')
            : self::error('Ungültig eingerichtet: Aussteller (https-Adresse) und Client-ID prüfen.');
    }

    /** @return array{status: 'ok'|'warning'|'error', text: string} */
    private static function events(bool $on, bool $links): array
    {
        if (! $on) {
            return $links
                ? self::error('Es bestehen Verknüpfungen, aber die Anbindung ist ausgeschaltet: Sperren und Löschungen werden abgewiesen.')
                : self::ok('ausgeschaltet');
        }

        return config('eduksx.events.keys', []) !== [] && config('eduksx.events.sources', []) !== []
            ? self::ok('eingeschaltet')
            : self::warning('Kommen nicht an: EDUKSX_EVENTS_KEYS und EDUKSX_EVENTS_SOURCES setzen.');
    }

    /** @return array{status: 'ok', text: string} */
    private static function ok(string $text): array
    {
        return ['status' => 'ok', 'text' => $text];
    }

    /** @return array{status: 'warning', text: string} */
    private static function warning(string $text): array
    {
        return ['status' => 'warning', 'text' => $text];
    }

    /** @return array{status: 'error', text: string} */
    private static function error(string $text): array
    {
        return ['status' => 'error', 'text' => $text];
    }
}
