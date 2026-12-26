<?php

namespace App\Documents;

use App\Mail\Templates\MailTemplates;
use EduKSX\Core\Settings\Settings;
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
        try {
            $text = trim(app(Settings::class)->string(self::key($key)));
        } catch (Throwable $e) {
            Log::warning('Dokumentvorlage nicht lesbar, Vorgabe verwendet', ['template' => $key, 'exception' => $e::class]);
            $text = '';
        }

        return $text !== '' ? $text : $template['body'];
    }

    /**
     * Erfundene Werte für die Vorschau in der Administration; die Angaben der Schule gelten, soweit erfasst.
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

        return array_filter(MailTemplates::schoolValues(), fn (string $value): bool => $value !== '') + $values;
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
     * Auszeichnung. Leere Werte erscheinen als «[fehlt: …]».
     *
     * @param  array<string, string>  $values
     * @return list<array{type: string, runs: list<array{text: string, bold: bool, open: bool}>, right?: list<array{text: string, bold: bool, open: bool}>}>
     */
    public static function blocks(string $text, array $values, bool $signatures = true): array
    {
        foreach (self::missing($text, $values, $signatures) as $name) {
            $values[$name] = '[fehlt: '.DocumentTemplateCatalog::describe($name, ! $signatures)[0].']';
        }
        $fill = fn (array $runs): array => array_values(array_map(fn (array $run): array => ['text' => MailTemplates::replace($run['text'], $values), 'bold' => $run['bold'], 'open' => $run['open']], $runs));

        return array_map(function (array $block) use ($fill): array {
            $block['runs'] = $fill($block['runs']);
            if (isset($block['right'])) {
                $block['right'] = $fill($block['right']);
            }

            return $block;
        }, DocumentMarkup::parse($text, $signatures));
    }
}
