<?php

namespace App\Documents;

use TCPDF;

/**
 * Logo im Kopf eines Briefs auf A4 (#812), gleich für alle PDF und die Word-Dateien: rechts oben im Satzspiegel oder als
 * Band über die ganze Seitenbreite ab dem oberen Rand. Masse in mm.
 *
 * @phpstan-import-type Logo from DocumentLogo
 */
final class LogoHead
{
    public const PAGE_WIDTH = 210.0;

    /** Höchstmasse rechts oben. */
    public const WIDTH = 60.0;

    public const HEIGHT = 14.0;

    /** Unterkante rechts oben, knapp über der Linie des Kopfs. */
    public const BASE = 19.5;

    /** Höchste Höhe des Bands; ein höheres Bild wird kleiner und steht in der Mitte. */
    public const FULL_HEIGHT = 40.0;

    /**
     * Auf die Höchstmasse gebracht, Seitenverhältnis erhalten.
     *
     * @param  array{width: int, height: int, ...}  $logo
     * @return array{0: float, 1: float} Breite und Höhe
     */
    public static function size(array $logo, float $width = self::WIDTH, float $height = self::HEIGHT): array
    {
        $scale = min($width / max(1, $logo['width']), $height / max(1, $logo['height']));

        return [round($logo['width'] * $scale, 2), round($logo['height'] * $scale, 2)];
    }

    /** @param  Logo|null  $logo */
    public static function full(?array $logo): bool
    {
        return $logo !== null && $logo['placement'] === LogoPlacement::Full->value;
    }

    /**
     * Ort auf der Seite.
     *
     * @param  Logo  $logo
     * @return array{x: float, y: float, width: float, height: float}
     */
    public static function box(array $logo, float $marginRight): array
    {
        if (self::full($logo)) {
            [$width, $height] = self::size($logo, self::PAGE_WIDTH, self::FULL_HEIGHT);

            return ['x' => round((self::PAGE_WIDTH - $width) / 2, 2), 'y' => 0.0, 'width' => $width, 'height' => $height];
        }
        [$width, $height] = self::size($logo);

        return ['x' => self::PAGE_WIDTH - $marginRight - $width, 'y' => self::BASE - $height, 'width' => $width, 'height' => $height];
    }

    /**
     * Unterkante des Bands; 0 ohne Band.
     *
     * @param  Logo|null  $logo
     */
    public static function band(?array $logo): float
    {
        return $logo !== null && self::full($logo) ? self::box($logo, 0)['height'] : 0.0;
    }

    /** @param  Logo|null  $logo */
    public static function draw(TCPDF $pdf, ?array $logo, float $marginRight): void
    {
        if ($logo === null) {
            return;
        }
        $box = self::box($logo, $marginRight);
        $pdf->Image('@'.$logo['bytes'], $box['x'], $box['y'], $box['width'], $box['height'], $logo['mime'] === 'image/png' ? 'PNG' : 'JPEG');
    }
}
