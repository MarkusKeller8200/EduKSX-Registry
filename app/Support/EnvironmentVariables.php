<?php

namespace App\Support;

use Illuminate\Support\Env;
use Illuminate\Support\Facades\File;

/**
 * Umgebungsvariablen für Administration › Einstellungen › Umgebungsvariablen (#311, KONZEPT-ADMIN AD12).
 *
 * Bekannt sind die Variablen aus `.env.example` (Beschreibung aus den Kommentaren darüber) und aus den `env()`-Aufrufen
 * in `config/*.php` (Vorgabe im Code, sofern ein einfacher Wert; Beschreibung aus dem Kommentar darüber, falls
 * `.env.example` keine hat). Dazu kommen weitere gesetzte Variablen mit den
 * Präfixen der Anwendung; Systemvariablen wie PATH oder HOSTNAME erscheinen nie.
 *
 * Schutz (Auflagen 1160–1169): Geheimnisse verlassen den Server nie, nicht einmal Länge oder Anfang; Zugangsdaten in
 * Adressen werden entfernt; E-Mail-Adressen von Personen nur mit verborgenem lokalem Teil, Funktionsadressen sichtbar;
 * freie Texte mit Personenangaben ganz verborgen.
 */
final class EnvironmentVariables
{
    /** Name deutet auf ein Geheimnis */
    private const SECRET = '/(^APP_KEY$|^APP_PREVIOUS_KEYS$|PASSWORD|PASSWD|PASSPHRASE|SECRET|TOKEN|PRIVATE|CREDENTIAL|SALT|_DSN$|_KEY$|_KEYS$|_KEY_ID$|API_KEY|_CODE$)/';

    /** Weitere gesetzte Variablen nur mit diesen Präfixen */
    private const PREFIXES = '/^(APP|ASSET|AUTH|AWS|BCRYPT|BROADCAST|CACHE|DB|DEEPSIGN|EDUKSX|ESCOLA|FILESYSTEM|GLOSSARY|LOG|MAIL|MEMCACHED|PHP_CLI|POSTMARK|QUEUE|REDIS|REGISTRY|RESEND|SES|SESSION|SLACK|VITE)_/';

    /** Funktionsadressen: E-Mail-Adresse bleibt sichtbar */
    private const FUNCTION_ADDRESSES = ['MAIL_FROM_ADDRESS', 'REGISTRY_SCHOOL_HEAD_EMAIL', 'REGISTRY_OFFICE_EMAIL', 'REGISTRY_SCHOOL_EMAIL'];

    /** Freier Text mit Personenangaben: ganz verborgen */
    private const PERSONAL_TEXT = ['REGISTRY_DEMO_CONTACT'];

    /** Konfigurationsdateien von Laravel und Inertia: Kommentare englisch, nicht als Beschreibung übernehmen */
    private const LARAVEL_CONFIG = ['app', 'auth', 'broadcasting', 'cache', 'database', 'filesystems', 'logging', 'mail', 'queue', 'services', 'session', 'inertia'];

    /** Kurzbeschreibung für häufige Variablen von Laravel ohne Kommentar in `.env.example` */
    private const DESCRIPTIONS = [
        'APP_NAME' => 'Name der Anwendung (Titel, Absendername).',
        'APP_ENV' => 'Umgebung: local, staging (dev, test), testing oder production.',
        'APP_KEY' => 'Hauptschlüssel für Verschlüsselung und Sitzungen.',
        'APP_DEBUG' => 'Fehlerdetails im Browser; ausserhalb der Entwicklung immer false.',
        'APP_URL' => 'Öffentliche Adresse der Instanz (Links in Mails).',
        'APP_TIMEZONE' => 'Zeitzone der Anwendung.',
        'LOG_CHANNEL' => 'Kanal der Anwendungsprotokolle.',
        'LOG_LEVEL' => 'Mindeststufe der Protokolle (debug, info, warning, error).',
        'DB_CONNECTION' => 'Datenbank: sqlite oder pgsql.',
        'DB_HOST' => 'Server der Datenbank.',
        'DB_PORT' => 'Port der Datenbank.',
        'DB_DATABASE' => 'Name bzw. Datei der Datenbank.',
        'DB_USERNAME' => 'Benutzer der Datenbank.',
        'DB_PASSWORD' => 'Passwort der Datenbank.',
        'MAIL_MAILER' => 'Versandart der Server-Einstellung: smtp, log oder array.',
        'MAIL_HOST' => 'SMTP-Server der Server-Einstellung.',
        'MAIL_PORT' => 'Port des SMTP-Servers.',
        'MAIL_USERNAME' => 'Benutzer am SMTP-Server.',
        'MAIL_PASSWORD' => 'Passwort am SMTP-Server.',
        'MAIL_FROM_ADDRESS' => 'Absenderadresse (Funktionsadresse), solange keine geprüfte Verbindung gilt.',
        'MAIL_FROM_NAME' => 'Absendername.',
        'SESSION_DRIVER' => 'Ablage der Sitzungen.',
        'SESSION_LIFETIME' => 'Sitzungsdauer in Minuten ohne Aktivität.',
        'QUEUE_CONNECTION' => 'Warteschlange für Aufträge im Hintergrund.',
        'CACHE_STORE' => 'Ablage des Caches.',
        'FILESYSTEM_DISK' => 'Standardablage für Dateien.',
    ];

    private const EMAIL = '/([A-Za-z0-9._%+\-]+)@([A-Za-z0-9.\-]+\.[A-Za-z]{2,})/';

    /**
     * @return list<array{name: string, group: string, state: 'gesetzt'|'leer'|'vorgabe', value: string|null,
     *     hidden: 'geheim'|'person'|null, default: string|null, example: string|null, description: string|null,
     *     sources: list<string>}>
     */
    public static function all(): array
    {
        $known = [];
        foreach (self::fromExample() as $name => $entry) {
            $known[$name] = ['example' => $entry['example'], 'description' => $entry['description'], 'default' => null, 'sources' => ['.env.example']];
        }
        // Reihenfolge der Beschreibung: .env.example, dann Kurzbeschreibung hier, dann Kommentar in config/*.php
        foreach (self::DESCRIPTIONS as $name => $description) {
            if (isset($known[$name])) {
                $known[$name]['description'] ??= $description;
            }
        }
        foreach (self::fromConfig() as $name => $entry) {
            $known[$name] ??= ['example' => null, 'description' => null, 'default' => null, 'sources' => []];
            $known[$name]['default'] ??= $entry['default'];
            $known[$name]['description'] ??= $entry['description'];
            $known[$name]['sources'] = array_values(array_unique([...$known[$name]['sources'], ...$entry['sources']]));
        }
        foreach (self::setNames() as $name) {
            $known[$name] ??= ['example' => null, 'description' => null, 'default' => null, 'sources' => ['nur gesetzt']];
        }
        ksort($known);

        $rows = [];
        foreach ($known as $name => $entry) {
            $raw = self::raw($name);
            $state = $raw === null ? 'vorgabe' : (trim($raw) === '' ? 'leer' : 'gesetzt');
            [$value, $hidden] = $state === 'gesetzt' ? self::display($name, $raw) : [null, null];

            $rows[] = [
                'name' => $name,
                'group' => explode('_', $name)[0],
                'state' => $state,
                'value' => $value,
                'hidden' => $hidden,
                'default' => $entry['default'] === null ? null : self::display($name, $entry['default'])[0],
                'example' => $entry['example'] === null || $entry['example'] === '' ? null : self::display($name, $entry['example'])[0],
                'description' => $entry['description'],
                'sources' => $entry['sources'],
            ];
        }

        return $rows;
    }

    /**
     * Wert für die Anzeige: [Text oder null, Grund des Verbergens oder null].
     *
     * @return array{0: string|null, 1: 'geheim'|'person'|null}
     */
    public static function display(string $name, string $value): array
    {
        if (preg_match(self::SECRET, $name) === 1 || str_starts_with($value, 'base64:')) {
            return [null, 'geheim'];
        }
        if (in_array($name, self::PERSONAL_TEXT, true)) {
            return [null, 'person'];
        }
        // Zugangsdaten in Adressen (scheme://benutzer:passwort@host)
        $value = (string) preg_replace('~([a-z][a-z0-9+.\-]*://)[^/@\s]+@~i', '$1•••@', $value);
        if (! in_array($name, self::FUNCTION_ADDRESSES, true)) {
            $value = (string) preg_replace(self::EMAIL, '•••@$2', $value);
        }

        return [$value, null];
    }

    /** Rohwert aus der Umgebung (wie env(), aber ohne Umwandlung von «true»/«null») oder null, wenn nicht gesetzt */
    private static function raw(string $name): ?string
    {
        $value = Env::getRepository()->get($name);

        return is_string($value) ? $value : null;
    }

    /** @return list<string> */
    private static function setNames(): array
    {
        $names = array_keys([...getenv(), ...$_ENV, ...array_filter($_SERVER, 'is_string')]);

        return array_values(array_filter($names, fn ($name): bool => is_string($name) && preg_match(self::PREFIXES, $name) === 1));
    }

    /** @return array<string, array{example: string|null, description: string|null}> */
    private static function fromExample(): array
    {
        $path = base_path('.env.example');
        if (! is_file($path)) {
            return [];
        }

        $entries = [];
        $comments = [];
        foreach (preg_split('/\R/', (string) file_get_contents($path)) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                $comments = [];

                continue;
            }
            if (preg_match('/^#?\s*([A-Z][A-Z0-9_]*)=(.*)$/', $line, $m) === 1) {
                $entries[$m[1]] ??= [
                    'example' => self::unquote($m[2]),
                    'description' => $comments === [] ? null : implode(' ', $comments),
                ];
                $comments = [];

                continue;
            }
            if (str_starts_with($line, '#')) {
                $comments[] = trim(ltrim($line, '#'));
            }
        }

        return $entries;
    }

    /** @return array<string, array{default: string|null, description: string|null, sources: list<string>}> */
    private static function fromConfig(): array
    {
        $entries = [];
        foreach (File::files(config_path()) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $source = 'config/'.$file->getFilename();
            $describe = ! in_array($file->getBasename('.php'), self::LARAVEL_CONFIG, true);
            $lines = preg_split('/\R/', (string) file_get_contents($file->getPathname())) ?: [];
            foreach ($lines as $index => $line) {
                preg_match_all("/env\(\s*'([A-Z][A-Z0-9_]*)'\s*(?:,\s*([^()\n]*?))?\s*\)/", $line, $matches, PREG_SET_ORDER);
                foreach ($matches as $m) {
                    $entries[$m[1]] ??= ['default' => null, 'description' => null, 'sources' => []];
                    $entries[$m[1]]['default'] ??= self::literal($m[2] ?? '');
                    if ($describe) {
                        $entries[$m[1]]['description'] ??= self::commentAbove($lines, $index);
                    }
                    if (! in_array($source, $entries[$m[1]]['sources'], true)) {
                        $entries[$m[1]]['sources'][] = $source;
                    }
                }
            }
        }

        return $entries;
    }

    /**
     * Kommentar über der Zeile (//, Docblock oder Laravel-Block mit «|»). Übersprungen werden Leerzeilen, das Ende
     * eines Blockkommentars und Zeilen, die nur ein Array öffnen (`'test_mode' => [`); jede andere Zeile beendet die
     * Suche. Höchstens 400 Zeichen.
     *
     * @param  list<string>  $lines
     */
    private static function commentAbove(array $lines, int $index): ?string
    {
        $comments = [];
        for ($i = $index - 1; $i >= 0; $i--) {
            $line = trim($lines[$i]);
            if ($comments === [] && ($line === '' || $line === '*/' || preg_match("/^'[\\w.]+'\s*=>\s*\[$/", $line) === 1)) {
                continue;
            }
            if (preg_match('~^(//|\||\*(?!/)|/\*\*?)\s?(.*)$~', $line, $m) !== 1) {
                break;
            }
            $text = trim(rtrim($m[2], '*/'));
            if ($text !== '' && ! str_starts_with($text, '@') && preg_match('/^[-=|]+$/', $text) !== 1) {
                array_unshift($comments, $text);
            }
            if (str_starts_with($line, '/*')) {
                break;
            }
        }
        if ($comments === []) {
            return null;
        }
        $text = implode(' ', $comments);

        return mb_strlen($text) > 400 ? mb_substr($text, 0, 399).'…' : $text;
    }

    /** Vorgabe aus dem Code: nur einfache Werte, sonst «berechnet»; ohne Vorgabe null */
    private static function literal(string $code): ?string
    {
        $code = trim($code);
        if ($code === '') {
            return null;
        }
        if (preg_match('/^\'([^\']*)\'$|^"([^"$]*)"$/', $code, $m) === 1) {
            return ($m[1] ?? '') !== '' ? $m[1] : ($m[2] ?? '');
        }
        if (preg_match('/^(-?\d+(\.\d+)?|true|false|null)$/i', $code) === 1) {
            return strtolower($code);
        }

        return '(berechnet)';
    }

    private static function unquote(string $value): string
    {
        $value = trim($value);
        if (strlen($value) >= 2 && ($value[0] === '"' || $value[0] === "'") && $value[-1] === $value[0]) {
            return substr($value, 1, -1);
        }

        return $value;
    }
}
