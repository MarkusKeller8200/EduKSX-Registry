<?php

namespace App\Standards;

use App\Documents\DocumentTemplateCatalog;
use App\Documents\DocumentTemplates;
use App\Documents\Letterhead;
use App\Mail\Templates\MailTemplateCatalog;
use App\Mail\Templates\MailTemplates;
use App\Support\CodeList;
use App\Support\RegistrySettings;
use App\Support\SchoolHolidays;
use App\Support\TitlePictures;
use App\Transition\Parents\ParentTranslations;
use Closure;
use EduKSX\Core\Settings\Settings;
use InvalidArgumentException;

/**
 * Prüfregeln der Standardwerte an einem Ort: dieselben beim Speichern von Hand, beim Vergleich (#961) und beim Einlesen einer Datei (#963).
 *
 * @phpstan-import-type StandardItem from StandardCatalog
 */
final class StandardRules
{
    /** Auflage 1203: keine eigenen Links in Vorlagen und Signaturen. */
    public const URL_MESSAGE = 'Bitte keine Web-Adressen oder Links eintragen. Links setzt Registry selbst über Platzhalter ein; mehrere Mails dürfen gar keinen Link enthalten.';

    /**
     * @param  StandardItem  $item
     * @return mixed bereinigter Wert
     *
     * @throws InvalidArgumentException Meldung für die Oberfläche
     */
    public static function check(array $item, string $key, mixed $value): mixed
    {
        $definition = app(Settings::class)->definition($key);
        if (! is_scalar($value)) {
            throw new InvalidArgumentException("«{$definition->label}»: ungültiger Wert.");
        }
        if (is_string($value)) {
            $value = trim(str_replace(["\r\n", "\r"], "\n", $value));
        }
        if ($definition->type === 'bool' && ! is_bool($value)) {
            throw new InvalidArgumentException("«{$definition->label}»: ungültiger Wert.");
        }
        $value = $definition->validate($value);
        $problem = match (true) {
            $item['document'] !== null => DocumentTemplates::problem($item['document'], (string) $value),
            str_starts_with($item['id'], 'mail:') => self::mail($item, $key, (string) $value),
            $key === MailTemplates::SIGNATURE_SECONDARY => $value === '' ? 'Der Text fehlt.' : self::signature((string) $value),
            self::entryKey($key) !== null => self::listProblem($key, (string) $value),
            // eigene Bilder haben in einer anderen Installation eine andere ID
            str_starts_with($key, TitlePictures::PREFIX) => in_array($value, TitlePictures::motifs(), true) ? null : 'Diese Zeichnung gibt es hier nicht.',
            in_array($key, [Letterhead::SENDER, Letterhead::FOOTER], true) => self::letterhead($key, (string) $value),
            in_array($key, RegistrySettings::DAY_KEYS, true) && $value !== '' && ! RegistrySettings::validDay((string) $value) => "«{$definition->label}»: kein gültiger Kalendertag.",
            $value === '' && RegistrySettings::required($key) => "«{$definition->label}» ist erforderlich.",
            default => null,
        };

        return $problem === null ? self::canonical($key, $value) : throw new InvalidArgumentException($problem);
    }

    /** Einheitliche Form der Listen: Alte Schreibweisen, teilweise Übernahme und Datei können abweichen. Ein fehlerhafter Text bleibt, wie er ist. */
    public static function canonical(string $key, mixed $value): mixed
    {
        return match (true) {
            ! is_string($value) || self::entryKey($key) === null || self::listProblem($key, $value, false) !== null => $value,
            $key === SchoolHolidays::SETTING => SchoolHolidays::render(SchoolHolidays::parse($value)),
            ParentTranslations::isKey($key) => ParentTranslations::render(ParentTranslations::parse($value)),
            default => CodeList::render(CodeList::parse($value)),
        };
    }

    /** Fehler in Ländern, Sprachen oder Ferien, sonst null; ohne `$names` nur, was sich nicht lesen lässt */
    public static function listProblem(string $key, string $value, bool $names = true): ?string
    {
        return match (true) {
            $key === SchoolHolidays::SETTING => SchoolHolidays::problem($value, $names),
            isset(CodeList::LISTS[$key]) => CodeList::problem($key, $value),
            ParentTranslations::isKey($key) => ParentTranslations::problem($value),
            default => null,
        };
    }

    /**
     * Einstellung mit einem Absatz je Eintrag: Schlüssel eines Absatzes (Kürzel, Schuljahr); null = gewöhnlicher Text
     *
     * @return (Closure(string): string)|null
     */
    public static function entryKey(string $key): ?Closure
    {
        return match (true) {
            $key === SchoolHolidays::SETTING => fn (string $entry): string => (string) array_key_first(SchoolHolidays::years(SchoolHolidays::parse($entry))),
            isset(CodeList::LISTS[$key]) => fn (string $entry): string => explode(' ', $entry, 2)[0],
            ParentTranslations::isKey($key) => fn (string $entry): string => explode("\n", $entry, 2)[0],
            default => null,
        };
    }

    public static function mailSubject(string $key, string $subject): ?string
    {
        $unknown = MailTemplates::unknown($subject, array_values(array_diff(MailTemplateCatalog::placeholders($key), MailTemplateCatalog::NOT_IN_SUBJECT)));

        return match (true) {
            $subject === '' => 'Der Betreff fehlt.',
            mb_strlen($subject) > MailTemplates::MAX_SUBJECT => 'Der Betreff ist zu lang (höchstens '.MailTemplates::MAX_SUBJECT.' Zeichen).',
            // Auflage 1200: Betreff ohne Namen, Links, Codes und Signatur
            $unknown !== [] => self::unknown($unknown).' Namen, Links, Codes und Signatur gehören nicht in den Betreff.',
            MailTemplates::containsUrl($subject) => self::URL_MESSAGE,
            default => null,
        };
    }

    public static function mailBody(string $key, string $body): ?string
    {
        $unknown = MailTemplates::unknown($body, MailTemplateCatalog::placeholders($key));

        return match (true) {
            $body === '' => 'Der Text fehlt.',
            mb_strlen($body) > MailTemplates::MAX_BODY => 'Der Text ist zu lang (höchstens '.MailTemplates::MAX_BODY.' Zeichen).',
            $unknown !== [] => self::unknown($unknown),
            MailTemplates::containsUrl($body) => self::URL_MESSAGE,
            default => null,
        };
    }

    public static function signature(string $text): ?string
    {
        $unknown = MailTemplates::unknown($text, MailTemplates::SIGNATURE_PLACEHOLDERS);

        return match (true) {
            mb_strlen($text) > MailTemplates::MAX_SIGNATURE => 'Die Signatur ist zu lang (höchstens '.MailTemplates::MAX_SIGNATURE.' Zeichen).',
            $unknown !== [] => self::unknown($unknown),
            MailTemplates::containsUrl($text) => self::URL_MESSAGE,
            default => null,
        };
    }

    /** Absender- oder Fusszeile des Briefpapiers */
    public static function letterhead(string $key, string $text): ?string
    {
        [$name, $lines, $max] = $key === Letterhead::SENDER ? ['Absenderzeile', 1, Letterhead::MAX_SENDER] : ['Fusszeile', Letterhead::FOOTER_LINES, Letterhead::MAX_FOOTER];
        $unknown = MailTemplates::unknown($text, DocumentTemplateCatalog::COMMON);

        return match (true) {
            mb_strlen($text) > $max => "{$name}: höchstens {$max} Zeichen.",
            substr_count($text, "\n") >= $lines => $name.': höchstens '.($lines === 1 ? 'eine Zeile.' : $lines.' Zeilen.'),
            $unknown !== [] => self::unknown($unknown),
            DocumentTemplates::looseBraces($text) => 'Geschweifte Klammern sind nur für Platzhalter erlaubt.',
            default => null,
        };
    }

    /** @param  StandardItem  $item */
    private static function mail(array $item, string $key, string $text): ?string
    {
        $template = explode(':', $item['id'])[1];
        if ($key !== $item['keys'][0]) {
            return self::mailBody($template, $text);
        }

        return str_contains($text, "\n") ? 'Der Betreff hat nur eine Zeile.' : self::mailSubject($template, $text);
    }

    /** @param  list<string>  $unknown */
    private static function unknown(array $unknown): string
    {
        return 'Unbekannte Platzhalter: '.implode(', ', array_map(fn (string $name): string => '{'.$name.'}', $unknown)).'.';
    }
}
