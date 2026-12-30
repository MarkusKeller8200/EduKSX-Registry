<?php

namespace App\Support;

use EduKSX\Core\Settings\Settings;
use Illuminate\Support\HtmlString;
use Throwable;

/**
 * Erscheinungsbild der Schule (#251, #785, EduKSX-Architektur KONZEPT-DESIGN §5, DS11, DS20–DS22, DS37): Die
 * Administration legt für alle Angaben des Fensters «Erscheinungsbild» die Vorgabe fest und welche mitgelieferten Themes
 * die Personen wählen dürfen. Die Wahl der Person liegt nur im Browser (`eduksx:*`); hier steht nur die Vorgabe der
 * Schule. Keine Personendaten.
 *
 * Schlüssel wie in `@eduksx/ui` (`Appearance`, `ViewAlign`). «EduKSX - Orange» ist immer wählbar; das Vorgabe-Theme ist
 * immer wählbar, auch wenn es nicht angekreuzt ist. Eigene Farben (Theme der Organisation) gibt es noch nicht.
 *
 * @phpstan-type SchoolAppearance array{stil: string, moduleSymbols: string, theme: string, themes: list<string>, density: string, align: string, alignInHeader: bool, reduceMotion: bool, reduceTransparency: bool}
 */
final class Appearance
{
    public const GROUP = 'Erscheinungsbild';

    public const DEFAULT_THEME = 'appearance.theme';

    /** Schalter je wählbarem Theme: appearance.theme_<schlüssel> */
    public const THEME_PREFIX = 'appearance.theme_';

    public const STYLE = 'appearance.style';

    public const MODULE_SYMBOLS = 'appearance.module_symbols';

    public const DENSITY = 'appearance.density';

    public const ALIGN = 'appearance.align';

    public const ALIGN_IN_HEADER = 'appearance.align_in_header';

    public const REDUCE_MOTION = 'appearance.reduce_motion';

    public const REDUCE_TRANSPARENCY = 'appearance.reduce_transparency';

    /** Theme ohne `data-theme` in @eduksx/ui, immer wählbar */
    public const BASE_THEME = 'eduksx';

    /** Mitgelieferte Themes: Schlüssel → Name wie in @eduksx/ui */
    public const THEMES = [
        'eduksx' => 'EduKSX - Orange',
        'blau' => 'EduKSX - Blau',
        'violett' => 'EduKSX - Violett',
        'neutral' => 'EduKSX - Neutral',
    ];

    public const STYLES = ['klassisch' => 'Klassisch', 'campus' => 'Campus', 'buehne' => 'Bühne', 'clay' => 'Clay'];

    public const SYMBOLS = ['stil' => 'Wie Stil', 'klar' => 'Klar', 'campus-2d' => 'Campus 2D', 'buehne-flach' => 'Bühne', 'clay' => 'Clay'];

    public const DENSITIES = ['kompakt' => 'Kompakt', 'normal' => 'Normal', 'komfortabel' => 'Komfortabel'];

    public const ALIGNS = ['auto' => 'Automatisch', 'center' => 'Zentriert', 'start' => 'Links'];

    /** Vorgaben ab Werk (Entscheid 28.12.2026, #785) */
    private const FACTORY = [
        'stil' => 'campus',
        'moduleSymbols' => 'stil',
        'theme' => 'blau',
        'density' => 'normal',
        'align' => 'auto',
        'alignInHeader' => true,
        'reduceMotion' => false,
        'reduceTransparency' => false,
    ];

    /** @return list<string> alle Schlüssel in der Reihenfolge der Rubrik */
    public static function keys(): array
    {
        return [
            self::STYLE, self::MODULE_SYMBOLS, self::DEFAULT_THEME,
            ...array_map(fn (string $theme): string => self::THEME_PREFIX.$theme, array_values(array_diff(array_keys(self::THEMES), [self::BASE_THEME]))),
            self::DENSITY, self::ALIGN, self::ALIGN_IN_HEADER, self::REDUCE_MOTION, self::REDUCE_TRANSPARENCY,
        ];
    }

    public static function define(Settings $settings): void
    {
        self::choice($settings, self::STYLE, 'Stil', self::STYLES, self::FACTORY['stil'],
            'Formen, Schatten und Titelschrift; Farben und Inhalt bleiben gleich. Diese und die folgenden Angaben gelten für alle, die im Fenster «Erscheinungsbild» nichts anderes gewählt haben (Verwaltung, Lehrpersonen, Eltern, öffentliche Seiten).');
        self::choice($settings, self::MODULE_SYMBOLS, 'Modul-Symbole', self::SYMBOLS, self::FACTORY['moduleSymbols'],
            '«Wie Stil» nimmt die Symbole, die zum Stil gehören.');
        self::choice($settings, self::DEFAULT_THEME, 'Theme', self::THEMES, self::FACTORY['theme'],
            'Hell, dunkel und Kontrast wählt jede Person selbst. Die Wortmarke bleibt in den EduKSX-Farben.');
        foreach (self::THEMES as $key => $name) {
            if ($key === self::BASE_THEME) {
                continue;
            }
            self::toggle($settings, self::THEME_PREFIX.$key, $name.' zur Wahl', true,
                'Aus: erscheint nicht im Fenster «Erscheinungsbild»; wer es gewählt hatte, sieht wieder die Vorgabe. «EduKSX - Orange» und das vorgegebene Theme sind immer wählbar.');
        }
        self::choice($settings, self::DENSITY, 'Informationsdichte', self::DENSITIES, self::FACTORY['density'],
            'Kompakt wirkt nur mit Maus oder Trackpad, nicht auf Touch-Geräten.');
        self::choice($settings, self::ALIGN, 'Ausrichtung der Seite', self::ALIGNS, self::FACTORY['align'],
            'Wirkt, wenn die Seite schmaler als das Fenster ist. Automatisch: links mit Seitenleiste, sonst zentriert.');
        self::toggle($settings, self::ALIGN_IN_HEADER, 'Ausrichtung in der Kopfzeile zeigen', self::FACTORY['alignInHeader'],
            'Drei Knöpfe neben der Breite, zum schnellen Umschalten; ab 1024 Pixel Fensterbreite.');
        self::toggle($settings, self::REDUCE_MOTION, 'Animationen reduzieren', self::FACTORY['reduceMotion'],
            'Keine Übergänge und Bewegungen, zusätzlich zur Einstellung des Betriebssystems.');
        self::toggle($settings, self::REDUCE_TRANSPARENCY, 'Transparenz deaktivieren', self::FACTORY['reduceTransparency'],
            'Deckende Flächen statt durchscheinender, z. B. hinter Dialogen.');
    }

    /**
     * Vorgabe und wählbare Themes für die Oberfläche; bei unlesbaren Einstellungen die Vorgaben ab Werk mit allen Themes.
     *
     * @return SchoolAppearance
     */
    public static function current(): array
    {
        try {
            $settings = app(Settings::class);
            $theme = self::chosen($settings, self::DEFAULT_THEME, self::THEMES, self::FACTORY['theme']);
            $themes = [];
            foreach (array_keys(self::THEMES) as $key) {
                if ($key === self::BASE_THEME || $key === $theme || $settings->bool(self::THEME_PREFIX.$key)) {
                    $themes[] = $key;
                }
            }

            return [
                'stil' => self::chosen($settings, self::STYLE, self::STYLES, self::FACTORY['stil']),
                'moduleSymbols' => self::chosen($settings, self::MODULE_SYMBOLS, self::SYMBOLS, self::FACTORY['moduleSymbols']),
                'theme' => $theme,
                'themes' => $themes,
                'density' => self::chosen($settings, self::DENSITY, self::DENSITIES, self::FACTORY['density']),
                'align' => self::chosen($settings, self::ALIGN, self::ALIGNS, self::FACTORY['align']),
                'alignInHeader' => $settings->bool(self::ALIGN_IN_HEADER),
                'reduceMotion' => $settings->bool(self::REDUCE_MOTION),
                'reduceTransparency' => $settings->bool(self::REDUCE_TRANSPARENCY),
            ];
        } catch (Throwable) {
            return [...self::FACTORY, 'themes' => array_keys(self::THEMES)];
        }
    }

    /**
     * Attribute der Vorgabe am `<html>`, damit sie schon beim ersten Zeichnen gilt; gleiche Regeln wie `applyAppearance`
     * in @eduksx/ui (Grundwert = kein Attribut). Eine eigene Wahl im Browser setzt das Startskript darüber.
     */
    public static function htmlAttributes(): HtmlString
    {
        $current = self::current();
        $attributes = array_filter([
            'data-theme' => $current['theme'] === self::BASE_THEME ? null : $current['theme'],
            'data-stil' => $current['stil'] === 'klassisch' ? null : $current['stil'],
            'data-symbole' => $current['moduleSymbols'] === 'stil' ? null : $current['moduleSymbols'],
            'data-dichte' => $current['density'] === 'normal' ? null : $current['density'],
            'data-bewegung' => $current['reduceMotion'] ? 'aus' : null,
            'data-transparenz' => $current['reduceTransparency'] ? 'aus' : null,
        ]);

        return new HtmlString(implode(' ', array_map(
            fn (string $name, string $value): string => $name.'="'.e($value).'"',
            array_keys($attributes),
            $attributes,
        )));
    }

    /** @param array<string, string> $options */
    private static function choice(Settings $settings, string $key, string $label, array $options, string $default, string $hint): void
    {
        $settings->define($key, [
            'type' => 'choice', 'label' => $label, 'options' => $options, 'default' => $default, 'group' => self::GROUP, 'hint' => $hint,
        ]);
    }

    private static function toggle(Settings $settings, string $key, string $label, bool $default, string $hint): void
    {
        $settings->define($key, ['type' => 'bool', 'label' => $label, 'default' => $default, 'group' => self::GROUP, 'hint' => $hint]);
    }

    /** @param array<string, string> $options */
    private static function chosen(Settings $settings, string $key, array $options, string $default): string
    {
        $value = (string) $settings->get($key);

        return array_key_exists($value, $options) ? $value : $default;
    }
}
