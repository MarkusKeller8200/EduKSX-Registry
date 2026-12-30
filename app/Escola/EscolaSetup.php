<?php

namespace App\Escola;

/**
 * Einrichtung der Übertragung an Escola für die Oberfläche (#17, #1001): Betriebsart und was noch fehlt. `text` ist für
 * alle verständlich, `detail` nennt die Umgebungsvariable. Nie Werte von Schlüsseln oder Adressen (Auflage 2583).
 *
 * @phpstan-type Problem array{text: string, detail: string}
 */
final class EscolaSetup
{
    /**
     * @return array{driver: string, folders: bool, allowlist: list<int>|null, session_minutes: int, problems: list<Problem>}
     */
    public static function for(EscolaClient $client): array
    {
        $allowlist = EscolaAllowlist::fromConfig();

        return [
            'driver' => $client->provider(),
            'folders' => self::folder('folder_transition') && self::folder('folder_special_needs'),
            'allowlist' => $allowlist->enforced ? $allowlist->ids : null,
            'session_minutes' => EscolaSession::minutes(),
            'problems' => self::problems($client->provider(), $allowlist),
        ];
    }

    public static function folder(string $key): bool
    {
        return trim((string) config('registry.escola.'.$key)) !== '';
    }

    /** Adresse und Schlüssel der Verbindung eingetragen (der Testbetrieb braucht keine) */
    public static function connected(string $driver): bool
    {
        return $driver === 'fake'
            || (trim((string) config('registry.escola.connector_url')) !== '' && trim((string) config('registry.escola.connector_api_key')) !== '');
    }

    /** @return list<Problem> */
    private static function problems(string $driver, EscolaAllowlist $allowlist): array
    {
        $problems = [];
        if (! self::connected($driver)) {
            $problems[] = ['text' => 'Die Verbindung zu Escola ist noch nicht eingerichtet.', 'detail' => 'ESCOLA_CONNECTOR_URL, ESCOLA_CONNECTOR_API_KEY'];
        }
        $folders = array_keys(array_filter([
            'ESCOLA_FOLDER_TRANSITION' => ! self::folder('folder_transition'),
            'ESCOLA_FOLDER_SPECIAL_NEEDS' => ! self::folder('folder_special_needs'),
        ]));
        if ($folders !== []) {
            $problems[] = ['text' => 'Die Zielordner in Escola sind noch nicht eingerichtet.', 'detail' => implode(', ', $folders)];
        }
        if ($allowlist->enforced && $allowlist->ids === []) {
            $problems[] = ['text' => 'Es ist noch keine Person in Escola für die Übertragung freigegeben.', 'detail' => 'REGISTRY_ESCOLA_WRITE_ALLOWLIST'];
        }

        return $problems;
    }
}
