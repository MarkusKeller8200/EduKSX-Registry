<?php

namespace App\Transition\Parents;

use EduKSX\Core\Settings\Settings;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Eigene Übersetzungen des Elternzugangs (#968, Auflagen 2370, 2371): je Sprache eine Einstellung, nur mit den Abweichungen vom Standard
 * aus `resources/js/locales/parents`. Ein Absatz je Text mit drei Zeilen: «Deutsch: …», «Standard: …» (Übersetzung von EduKSX beim Speichern)
 * und «Eigen: …». Der deutsche Text ist der Schlüssel: Ändert er sich, gilt die eigene Übersetzung nicht mehr und steht auf «zu prüfen».
 *
 * @phpstan-type Translation array{german: string, standard: string, own: string}
 */
final class ParentTranslations
{
    public const PREFIX = 'translations.';

    /** eigene Seite, nicht unter «Einstellungen» */
    public const GROUP = 'Übersetzungen';

    /** Zeichen je Text und je Sprache; die eigenen Texte aller Sprachen gehen mit jeder Elternseite mit */
    public const MAX_TEXT = 1500;

    public const MAX_LENGTH = 30_000;

    /** Web- oder E-Mail-Adresse, auch mit unbekannter Endung; Abkürzungen wie «p.sh.» haben nur einen Buchstaben vor dem Punkt */
    private const ADDRESS = '~://|@|[\p{L}\p{N}\-]{2,}\.[a-z]{2,}~iu';

    private const LINES = ['german' => 'Deutsch: ', 'standard' => 'Standard: ', 'own' => 'Eigen: '];

    /** @var array<string, array<string, string>> Sprache → deutscher Text → Übersetzung von EduKSX */
    private static array $standard = [];

    /** @var array<string, true>|null */
    private static ?array $protected = null;

    public static function key(string $code): string
    {
        return self::PREFIX.$code;
    }

    public static function isKey(string $key): bool
    {
        return str_starts_with($key, self::PREFIX) && isset(ParentLanguages::NAMES[substr($key, strlen(self::PREFIX))]);
    }

    public static function define(Settings $settings): void
    {
        foreach (ParentLanguages::NAMES as $code => $name) {
            $settings->define(self::key($code), [
                'type' => 'text', 'label' => 'Eigene Übersetzungen '.$name, 'max' => self::MAX_LENGTH, 'group' => self::GROUP,
                'default' => '', 'hint' => '',
            ]);
        }
    }

    /** @return array<string, string> deutscher Text → Übersetzung von EduKSX */
    public static function standard(string $code): array
    {
        if (! isset(self::$standard[$code])) {
            $catalog = self::read($code);
            self::$standard[$code] = [...$catalog['pages'], ...$catalog['server']];
        }

        return self::$standard[$code];
    }

    /** Text zum Datenschutz oder zur verbindlichen Fassung: hier nicht änderbar */
    public static function isProtected(string $german): bool
    {
        self::$protected ??= array_fill_keys(self::read('texts')['protected'], true);

        return isset(self::$protected[$german]);
    }

    /** @return array<string, Translation> nach deutschem Text */
    public static function parse(string $text): array
    {
        $entries = [];
        foreach (self::paragraphs($text) as $lines) {
            $entry = [];
            foreach (array_values(self::LINES) as $i => $prefix) {
                $entry[] = str_starts_with($lines[$i] ?? '', $prefix) ? trim(substr($lines[$i], strlen($prefix))) : '';
            }
            [$german, $standard, $own] = $entry;
            if (count($lines) === 3 && $german !== '' && $own !== '') {
                $entries[$german] = compact('german', 'standard', 'own');
            }
        }
        ksort($entries, SORT_STRING);

        return $entries;
    }

    /** @param  array<string, Translation>  $entries */
    public static function render(array $entries): string
    {
        ksort($entries, SORT_STRING);

        return implode("\n\n", array_map(fn (array $entry): string => implode("\n", array_map(
            fn (string $field, string $prefix): string => $prefix.$entry[$field], array_keys(self::LINES), self::LINES,
        )), $entries));
    }

    /** Fehler im Text einer Sprache, sonst null */
    public static function problem(string $text): ?string
    {
        if (mb_strlen($text) > self::MAX_LENGTH) {
            return 'Die eigenen Übersetzungen dieser Sprache haben zusammen mehr als '.self::MAX_LENGTH.' Zeichen. Bitte zuerst andere zurückstellen.';
        }
        $entries = self::parse($text);
        if (count($entries) !== count(self::paragraphs($text))) {
            return 'Je Text drei Zeilen: «Deutsch: …», «Standard: …» und «Eigen: …», jeder deutsche Text nur einmal.';
        }
        foreach ($entries as $entry) {
            $problem = self::ownProblem($entry['german'], $entry['own']);
            if ($problem !== null) {
                return '«'.mb_strimwidth($entry['german'], 0, 60, '…').'»: '.$problem;
            }
        }

        return null;
    }

    /** Fehler einer eigenen Übersetzung, sonst null */
    public static function ownProblem(string $german, string $own): ?string
    {
        return match (true) {
            self::isProtected($german) => 'Texte zum Datenschutz lassen sich nicht ändern.',
            $own === '' => 'Bitte eine Übersetzung eingeben.',
            mb_strlen($own) > self::MAX_TEXT => 'Höchstens '.self::MAX_TEXT.' Zeichen.',
            // Steuerzeichen und Umkehrung der Schreibrichtung; Verbinder braucht Tamil
            preg_match('/[\x00-\x1F\x7F\x{202A}-\x{202E}\x{2066}-\x{2069}<>]/u', $own) !== 0 => 'Bitte eine Zeile ohne Sonderzeichen wie «<» oder «>».',
            self::holders($german) !== self::holders($own) => self::holders($german) === []
                ? 'Keine Platzhalter wie {0}: Der deutsche Text hat keine.'
                : 'Bitte die Platzhalter des deutschen Texts übernehmen: '.implode(' ', self::holders($german)).'.',
            preg_match(self::ADDRESS, $own) === 1 => 'Bitte keine Web- oder E-Mail-Adresse: Eltern könnten ihr folgen. Nach einem Punkt steht ein Leerzeichen.',
            default => null,
        };
    }

    /** @return array<string, Translation> eigene Übersetzungen einer Sprache, auch solche zu einem früheren deutschen Text */
    public static function entries(string $code): array
    {
        return self::parse(app(Settings::class)->string(self::key($code)));
    }

    /**
     * Was Eltern statt des Standards sehen, für alle freigegebenen Sprachen zusammen: Die Antwort verrät so nicht, welche jemand liest
     * (Auflage 2223). Eigene Übersetzungen zu einem früheren deutschen Text fehlen. Unlesbar = Standard.
     *
     * @param  list<string>  $released
     * @return array<string, array<string, string>>
     */
    public static function shared(array $released): array
    {
        $shared = [];
        foreach ($released as $code) {
            try {
                $entries = self::entries($code);
                // ohne eigene Fassungen keine Datei lesen: gilt für fast jede Elternseite
                $own = $entries === [] ? [] : array_filter(array_intersect_key($entries, self::standard($code)), fn (array $entry): bool => self::ownProblem($entry['german'], $entry['own']) === null);
            } catch (Throwable $e) {
                Log::warning('Eigene Übersetzungen nicht lesbar.', ['exception' => $e::class]);

                return [];
            }
            if ($own !== []) {
                $shared[$code] = array_column($own, 'own', 'german');
            }
        }

        return $shared;
    }

    /**
     * Angaben zu den Sprachen für eine Seite des Elternzugangs; leer ohne freigegebene Sprache
     *
     * @return array{parentLanguages?: list<string>, parentTranslations?: array<string, array<string, string>>}
     */
    public static function props(): array
    {
        $released = ParentLanguages::released();
        $own = self::shared($released);

        return ($released === [] ? [] : ['parentLanguages' => $released]) + ($own === [] ? [] : ['parentTranslations' => $own]);
    }

    /** @return list<string> */
    private static function holders(string $text): array
    {
        preg_match_all('/\{\d\}/', $text, $found);
        sort($found[0]);

        return $found[0];
    }

    /** @return list<list<string>> */
    private static function paragraphs(string $text): array
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));

        return $text === '' ? [] : array_map(fn (string $part): array => explode("\n", trim($part)), preg_split('/\n\s*\n/', $text) ?: []);
    }

    /** @return array<string, mixed> */
    private static function read(string $file): array
    {
        return (array) json_decode((string) file_get_contents(resource_path("js/locales/parents/{$file}.json")), true, flags: JSON_THROW_ON_ERROR);
    }
}
