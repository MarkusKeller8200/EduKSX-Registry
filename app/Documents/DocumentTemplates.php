<?php

namespace App\Documents;

use App\Mail\Templates\MailTemplates;
use App\Models\LetterTemplate;
use App\Standards\StandardSettings;
use EduKSX\Core\Settings\Settings;
use EduKSX\Core\Settings\SettingSource;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/**
 * Dokumentvorlagen (#585): Text aus den Einstellungen (Vorgabe aus `DocumentTemplateCatalog`), offene Punkte und fehlende
 * Angaben finden, Blöcke mit eingesetzten Platzhaltern liefern.
 *
 * Offene Punkte stehen als `[OFFEN: …]` im Text. Solange einer steht oder ein verwendeter Platzhalter leer ist, gilt das
 * Dokument als Entwurf (`problems`): Das PDF trägt den Vermerk, und versenden lässt es sich nicht.
 */
final class DocumentTemplates
{
    public const GROUP = 'Dokumentvorlagen';

    public const PREFIX = 'document.template.';

    public const MAX_BODY = 30000;

    public static function define(Settings $settings): void
    {
        foreach (DocumentTemplateCatalog::all() as $key => $template) {
            $settings->define(self::key($key), [
                'type' => 'text', 'label' => $template['label'], 'max' => self::MAX_BODY,
                'default' => $template['body'], 'group' => self::GROUP, 'hint' => '',
            ]);
        }
    }

    /** Schlüssel der Einstellung (eduksx/core: ohne Bindestrich). */
    public static function key(string $key): string
    {
        return self::PREFIX.str_replace('-', '_', $key).'.body';
    }

    /** Gespeicherter Text oder Vorgabe; unlesbare Einstellungen: Vorgabe. */
    public static function text(string $key): string
    {
        $template = DocumentTemplateCatalog::get($key) ?? throw new InvalidArgumentException("Unbekannte Dokumentvorlage «{$key}».");
        if (str_starts_with($key, LetterTemplate::PREFIX)) {
            return $template['body'];
        }
        try {
            $text = trim(app(StandardSettings::class)->pendingHold(self::key($key)) ?? app(Settings::class)->string(self::key($key)));
        } catch (Throwable $e) {
            Log::warning('Dokumentvorlage nicht lesbar, Vorgabe verwendet', ['template' => $key, 'exception' => $e::class]);
            $text = '';
        }

        return $text !== '' ? $text : self::standard($key);
    }

    /** Heutiger Standard einer mitgelieferten Vorlage, auch aus einer Eildatei (#969) */
    public static function standard(string $key): string
    {
        return (string) app(Settings::class)->definition(self::key($key))->defaultValue();
    }

    /**
     * Erfundene Werte für die Vorschau in der Administration, nie Angaben der eigenen Schule.
     *
     * @return array<string, string>
     */
    public static function exampleValues(string $key): array
    {
        $letter = ! (DocumentTemplateCatalog::get($key)['signatures'] ?? true);
        $values = [];
        foreach (DocumentTemplateCatalog::placeholders($key) as $name) {
            $values[$name] = DocumentTemplateCatalog::describe($name, $letter)[1];
        }

        return $values;
    }

    /** @return list<string> Texte der offenen Punkte, ohne «[OFFEN: …]» */
    public static function openPoints(string $text): array
    {
        preg_match_all(DocumentMarkup::OPEN_PATTERN, $text, $matches);

        $points = array_map(fn (string $point): string => trim((string) preg_replace('/^\[OFFEN:?|\]$/iu', '', $point)), $matches[0]);

        // im Zweifel offen: sonst liesse sich «[OFFEN: Frist» ohne Schlussklammer versenden
        return self::looseBrackets($text) ? [...$points, 'Eckige Klammer, die kein vollständiger offener Punkt ist'] : $points;
    }

    /** Steht eine eckige Klammer im Text, die nicht zu «[OFFEN: …]» gehört? */
    public static function looseBrackets(string $text): bool
    {
        return preg_match('/[\[\]]/', (string) preg_replace(DocumentMarkup::OPEN_PATTERN, '', $text)) === 1;
    }

    /** Wie {@see problem()} für eine eigene Vorlage, die es noch nicht gibt; die Regeln sind jene der mitgelieferten Briefe. */
    public static function letterProblem(string $body): ?string
    {
        return self::problem((string) array_key_first(DocumentTemplateCatalog::LETTERS), $body);
    }

    /** Bleiben geschweifte Klammern übrig, die kein Platzhalter sind, z. B. «{Gemeinde}»? */
    public static function looseBraces(string $text): bool
    {
        return preg_match('/[{}]/', (string) preg_replace(MailTemplates::TOKEN_PATTERN, '', $text)) === 1;
    }

    /**
     * Im Text verwendete Platzhalter ohne Wert.
     *
     * @param  array<string, string>  $values
     * @param  bool  $signatures  Vorlage mit Unterschriften: {unterschriften} ist dann ein Block, kein Wert
     * @return list<string>
     */
    public static function missing(string $text, array $values, bool $signatures = true): array
    {
        preg_match_all(MailTemplates::TOKEN_PATTERN, $text, $matches);

        return array_values(array_filter(array_unique($matches[1]), fn (string $name): bool => (! $signatures || $name !== DocumentTemplateCatalog::SIGNATURES) && trim($values[$name] ?? '') === ''));
    }

    /**
     * Blöcke mit Werten. Zuerst zerlegen, dann ersetzen: Ein Wert (z. B. ein Name mit «#» oder «**») wird nie zur
     * Auszeichnung. Leere Werte erscheinen als «[fehlt: …]» und sind wie offene Punkte hervorgehoben (`open`).
     *
     * @param  array<string, string>  $values
     * @return list<array{type: string, runs: list<array{text: string, bold: bool, open: bool}>, right?: list<array{text: string, bold: bool, open: bool}>}>
     */
    public static function blocks(string $text, array $values, bool $signatures = true): array
    {
        $gaps = [];
        foreach (self::missing($text, $values, $signatures) as $name) {
            $gaps['{'.$name.'}'] = '[fehlt: '.DocumentTemplateCatalog::describe($name, ! $signatures)[0].']';
        }
        $blocks = [];
        foreach (DocumentMarkup::parse($text, $signatures) as $block) {
            $block['runs'] = self::fill($block['runs'], $values, $gaps);
            if (isset($block['right'])) {
                $block['right'] = self::fill($block['right'], $values, $gaps);
            }
            $blocks[] = $block;
        }

        return $blocks;
    }

    /**
     * Werte einsetzen; eine fehlende Angabe wird ein eigenes, hervorgehobenes Stück.
     *
     * @param  list<array{text: string, bold: bool, open: bool}>  $runs
     * @param  array<string, string>  $values
     * @param  array<string, string>  $gaps  «{platzhalter}» => «[fehlt: …]»
     * @return list<array{text: string, bold: bool, open: bool}>
     */
    private static function fill(array $runs, array $values, array $gaps): array
    {
        $filled = [];
        $pattern = $gaps === [] ? null : '/('.implode('|', array_map(fn (string $token): string => preg_quote($token, '/'), array_keys($gaps))).')/u';
        foreach ($runs as $run) {
            $parts = $pattern === null ? [$run['text']] : (preg_split($pattern, $run['text'], -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [$run['text']]);
            foreach ($parts as $part) {
                $filled[] = isset($gaps[$part])
                    ? ['text' => $gaps[$part], 'bold' => $run['bold'], 'open' => true]
                    : ['text' => MailTemplates::replace($part, $values), 'bold' => $run['bold'], 'open' => $run['open']];
            }
        }

        return $filled;
    }

    /** Hat die Administration den mitgelieferten Text geändert? Eine eigene Vorlage hat keinen. */
    public static function customized(string $key): bool
    {
        if (str_starts_with($key, LetterTemplate::PREFIX)) {
            return false;
        }
        try {
            return app(Settings::class)->source(self::key($key)) === SettingSource::Administration;
        } catch (Throwable) {
            return false;   // unlesbare Einstellungen: Vorgabe, wie in text()
        }
    }

    /** Warum sich dieser Text nicht als Vorlage speichern lässt; null = in Ordnung. */
    public static function problem(string $key, string $body): ?string
    {
        $unknown = MailTemplates::unknown($body, DocumentTemplateCatalog::placeholders($key));
        $signatures = '{'.DocumentTemplateCatalog::SIGNATURES.'}';

        return match (true) {
            $body === '' => 'Der Text fehlt.',
            mb_strlen($body) > self::MAX_BODY => 'Der Text ist zu lang (höchstens '.self::MAX_BODY.' Zeichen).',
            $unknown !== [] => 'Unbekannte Platzhalter: '.implode(', ', array_map(fn (string $name): string => '{'.$name.'}', $unknown)).'.',
            self::looseBraces($body) => 'Geschweifte Klammern gelten nur für Platzhalter aus der Liste, klein geschrieben.',
            self::looseBrackets($body) => 'Eckige Klammern gelten nur für offene Punkte in der Form «[OFFEN: …]», jeweils mit Schlussklammer.',
            (DocumentTemplateCatalog::get($key)['signatures'] ?? false) && (substr_count($body, $signatures) > 1 || (str_contains($body, $signatures) && preg_match('/^[ \t]*'.preg_quote($signatures, '/').'[ \t]*$/m', $body) !== 1)) => $signatures.' darf nur einmal vorkommen und muss allein auf einer Zeile stehen.',
            default => null,
        };
    }
}
