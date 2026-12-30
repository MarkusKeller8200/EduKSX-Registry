<?php

namespace App\Support;

use App\Models\TitleImage;
use App\Standards\StandardSettings;
use EduKSX\Core\Settings\Settings;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Titelbilder der Seiten (#932): Seiten, Zeichnungen und Vorgaben stehen in resources/title-pages.json, dieselbe Datei liest die
 * Oberfläche. Die Wahl je Seite ist eine Einstellung (#964): die Zeichnung oder `image:<ID>` für ein eigenes Bild; darum gelten für
 * Zurückstellen, Vergleich, Datei und Eildatei dieselben Wege wie für Vorlagen. Keine Personendaten.
 *
 * @phpstan-type Catalog array{motifs: array<string, string>, pages: array<string, array{area: string, label: string, motif: string}>}
 */
final class TitlePictures
{
    /** Bereiche, deren Seiten ohne Konto offen sind (Link und Code): nur ihre Bilder sind ohne Anmeldung abrufbar (Auflage 2330). */
    private const WITHOUT_ACCOUNT = ['Klassenlehrperson', 'Eltern'];

    /** Einstellung je Seite */
    public const PREFIX = 'title_pictures.';

    public const GROUP = 'Titelbilder';

    private const IMAGE = 'image:';

    public static function define(Settings $settings): void
    {
        foreach (self::catalog()['pages'] as $page => ['area' => $area, 'label' => $label, 'motif' => $motif]) {
            $settings->define(self::PREFIX.$page, [
                'type' => 'text', 'label' => "{$area}: {$label}", 'max' => 60, 'group' => self::GROUP, 'hint' => '', 'default' => $motif,
                'pattern' => '/^(?:[a-z_-]+|image:[0-9a-f-]{36})$/', 'pattern_hint' => 'Zeichnung oder eigenes Bild.',
            ]);
        }
    }

    /** @return array<string, array{area: string, label: string}> nach Schlüssel der Einstellung */
    public static function items(): array
    {
        $items = [];
        foreach (self::catalog()['pages'] as $page => ['area' => $area, 'label' => $label]) {
            $items[self::PREFIX.$page] = ['area' => $area, 'label' => $label];
        }

        return $items;
    }

    /** @param  list<string>  $pages */
    public static function names(array $pages): string
    {
        return $pages === [] ? 'keiner Seite' : implode("\n", array_map(fn (string $page): string => self::catalog()['pages'][$page]['area'].': '.self::catalog()['pages'][$page]['label'], $pages));
    }

    /** Zeichnung oder eigenes Bild in Worten */
    public static function describe(string $value): string
    {
        $image = self::imageId($value);

        return match (true) {
            $image !== null => ($name = TitleImage::query()->whereKey($image)->value('name')) === null ? 'Eigenes Bild (gelöscht)' : "Eigenes Bild «{$name}»",
            default => self::catalog()['motifs'][$value] ?? 'Unbekannte Zeichnung',
        };
    }

    public static function imageId(string $value): ?string
    {
        return str_starts_with($value, self::IMAGE) ? substr($value, strlen(self::IMAGE)) : null;
    }

    /** @return list<string> Seiten, die dieses Bild zeigen */
    public static function pagesWith(TitleImage $image): array
    {
        return array_keys(self::values(), self::IMAGE.$image->id, true);
    }

    /** @return array<string, string> Wahl je Seite */
    private static function values(): array
    {
        $settings = app(Settings::class);
        $values = [];
        foreach (self::pages() as $page) {
            $values[$page] = $settings->string(self::PREFIX.$page);
        }

        return $values;
    }

    /** @return Catalog */
    private static function catalog(): array
    {
        /** @var Catalog $catalog */
        $catalog = once(fn (): array => File::json(resource_path('title-pages.json')));

        return $catalog;
    }

    /** @return list<string> */
    public static function pages(): array
    {
        return array_keys(self::catalog()['pages']);
    }

    /** @return list<string> */
    public static function motifs(): array
    {
        return array_keys(self::catalog()['motifs']);
    }

    /**
     * Seiten, deren Bild diese Person sehen darf.
     *
     * @return list<string>
     */
    private static function visible(bool $account): array
    {
        return array_keys(array_filter(self::catalog()['pages'], fn (array $page): bool => $account || in_array($page['area'], self::WITHOUT_ACCOUNT, true)));
    }

    /** Zeigt eine Seite, die diese Person sehen darf, das eigene Bild? */
    public static function shows(TitleImage $image, bool $account): bool
    {
        return array_intersect(self::pagesWith($image), self::visible($account)) !== [];
    }

    /**
     * Abweichungen von der Vorgabe für die Oberfläche, ohne die Bilder zu laden; ohne Konto nur für Seiten ohne Konto. Scheitert das Lesen, gelten die Vorgaben:
     * Ein Titelbild darf keine Seite verhindern.
     *
     * @return array<string, array{motif: string}|array{image: string, animated: bool}>
     */
    public static function chosen(bool $account = true): array
    {
        try {
            $values = array_intersect_key(self::values(), array_flip(self::visible($account)));
            $ids = array_values(array_unique(array_filter(array_map(self::imageId(...), $values))));
            $images = $ids === [] ? [] : TitleImage::query()->whereKey($ids)->get(['id', 'sha256', 'animated'])->keyBy('id')->all();
        } catch (Throwable $e) {
            report($e);

            return [];
        }
        $chosen = [];
        foreach ($values as $page => $value) {
            $image = $images[self::imageId($value) ?? ''] ?? null;
            if ($image !== null) {
                $chosen[$page] = ['image' => TitleImage::urlOf($image->id, $image->sha256), 'animated' => $image->animated];
            } elseif ($value !== self::catalog()['pages'][$page]['motif'] && in_array($value, self::motifs(), true)) {
                $chosen[$page] = ['motif' => $value];
            }
        }

        return $chosen;
    }

    /**
     * Bild für diese Seiten festlegen; ohne Zeichnung und Bild gilt wieder die Vorgabe.
     *
     * @param  list<string>  $pages
     */
    public static function choose(array $pages, ?string $motif, ?TitleImage $image, ?string $actorId = null): void
    {
        $settings = app(Settings::class);
        $values = [];
        foreach ($pages as $page) {
            $key = self::PREFIX.$page;
            $values[$key] = $image !== null ? self::IMAGE.$image->id : ($motif ?? (string) $settings->definition($key)->defaultValue());
        }
        app(StandardSettings::class)->set($values, $actorId);
    }
}
