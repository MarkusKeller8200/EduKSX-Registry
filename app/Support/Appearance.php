<?php

namespace App\Support;

use EduKSX\Core\Settings\Settings;
use Throwable;

/**
 * Themes der Schule (#251, EduKSX-Architektur KONZEPT-DESIGN §5, DS11): Die Administration legt das Vorgabe-Theme fest
 * und welche mitgelieferten Themes die Personen im Fenster «Erscheinungsbild» wählen dürfen. Die Wahl der Person liegt
 * nur im Browser (`eduksx:theme`); hier steht nur die Vorgabe der Schule. Keine Personendaten.
 *
 * Schlüssel wie in `@eduksx/ui` (`APPEARANCE_THEMES`, `data-theme`). «EduKSX - Orange» ist der Standard und immer
 * wählbar; das Vorgabe-Theme ist immer wählbar, auch wenn es nicht angekreuzt ist. Eigene Farben (Theme der
 * Organisation) gibt es noch nicht.
 */
final class Appearance
{
    public const GROUP = 'Erscheinungsbild';

    public const DEFAULT_THEME = 'appearance.theme';

    /** Schalter je wählbarem Theme: appearance.theme_<schlüssel> */
    public const THEME_PREFIX = 'appearance.theme_';

    public const STANDARD = 'eduksx';

    /** Mitgelieferte Themes: Schlüssel → Name wie in @eduksx/ui */
    public const THEMES = [
        'eduksx' => 'EduKSX - Orange (Standard)',
        'blau' => 'EduKSX - Blau',
        'violett' => 'EduKSX - Violett',
        'neutral' => 'EduKSX - Neutral',
    ];

    public static function define(Settings $settings): void
    {
        $settings->define(self::DEFAULT_THEME, [
            'type' => 'choice', 'label' => 'Vorgabe-Theme', 'options' => self::THEMES, 'default' => self::STANDARD,
            'group' => self::GROUP,
            'hint' => 'Farbe für alle, die im Fenster «Erscheinungsbild» nichts anderes gewählt haben (Verwaltung, Lehrpersonen, Eltern, öffentliche Seiten). Hell, dunkel und Kontrast wählt jede Person selbst. Die Wortmarke bleibt in den EduKSX-Farben.',
        ]);
        foreach (self::THEMES as $key => $name) {
            if ($key === self::STANDARD) {
                continue;
            }
            $settings->define(self::THEME_PREFIX.$key, [
                'type' => 'bool', 'label' => $name.' zur Wahl', 'default' => true, 'group' => self::GROUP,
                'hint' => 'Aus: erscheint nicht im Fenster «Erscheinungsbild»; wer es gewählt hatte, sieht wieder die Vorgabe. «EduKSX - Orange» und das Vorgabe-Theme sind immer wählbar.',
            ]);
        }
    }

    /**
     * Vorgabe und wählbare Themes für die Oberfläche; bei unlesbaren Einstellungen der Standard mit allen Themes.
     *
     * @return array{theme: string, themes: list<string>}
     */
    public static function current(): array
    {
        try {
            $settings = app(Settings::class);
            $theme = (string) $settings->get(self::DEFAULT_THEME);
            if (! array_key_exists($theme, self::THEMES)) {
                $theme = self::STANDARD;
            }
            $themes = [];
            foreach (array_keys(self::THEMES) as $key) {
                if ($key === self::STANDARD || $key === $theme || $settings->bool(self::THEME_PREFIX.$key)) {
                    $themes[] = $key;
                }
            }

            return ['theme' => $theme, 'themes' => $themes];
        } catch (Throwable) {
            return ['theme' => self::STANDARD, 'themes' => array_keys(self::THEMES)];
        }
    }
}
