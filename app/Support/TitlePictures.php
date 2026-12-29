<?php

namespace App\Support;

use App\Models\TitleImage;
use App\Models\TitlePictureChoice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Titelbilder der Seiten (#932): Seiten, Zeichnungen und Vorgaben stehen in resources/title-pages.json, dieselbe Datei liest die
 * Oberfläche. Gespeichert wird nur, was von der Vorgabe abweicht. Keine Personendaten.
 *
 * @phpstan-type Catalog array{motifs: array<string, string>, pages: array<string, array{area: string, label: string, motif: string}>}
 */
final class TitlePictures
{
    /** Bereiche, deren Seiten ohne Konto offen sind (Link und Code): nur ihre Bilder sind ohne Anmeldung abrufbar (Auflage 2330). */
    private const WITHOUT_ACCOUNT = ['Klassenlehrperson', 'Eltern'];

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
        return TitlePictureChoice::query()->where('title_image_id', $image->id)->whereIn('page', self::visible($account))->exists();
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
            $rows = TitlePictureChoice::query()->whereIn('title_picture_choices.page', self::visible($account))
                ->leftJoin('title_images', 'title_images.id', '=', 'title_picture_choices.title_image_id')
                ->get(['title_picture_choices.page', 'title_picture_choices.motif', 'title_picture_choices.title_image_id', 'title_images.sha256', 'title_images.animated']);
        } catch (Throwable $e) {
            report($e);

            return [];
        }
        $chosen = [];
        foreach ($rows as $row) {
            $hash = $row->getAttribute('sha256');
            if ($row->title_image_id !== null && is_string($hash)) {
                $chosen[$row->page] = ['image' => TitleImage::urlOf($row->title_image_id, $hash), 'animated' => (bool) $row->getAttribute('animated')];
            } elseif ($row->motif !== null && in_array($row->motif, self::motifs(), true)) {
                $chosen[$row->page] = ['motif' => $row->motif];
            }
        }

        return $chosen;
    }

    /**
     * Bild für diese Seiten festlegen; ohne Zeichnung und Bild bzw. mit der Zeichnung der Vorgabe gilt wieder die Vorgabe.
     *
     * @param  list<string>  $pages
     */
    public static function choose(array $pages, ?string $motif, ?TitleImage $image): void
    {
        DB::transaction(function () use ($pages, $motif, $image): void {
            foreach ($pages as $page) {
                $existing = TitlePictureChoice::query()->where('page', $page)->first();
                if ($image === null && ($motif === null || $motif === self::catalog()['pages'][$page]['motif'])) {
                    $existing?->delete();

                    continue;
                }
                $values = ['motif' => $image === null ? $motif : null, 'title_image_id' => $image?->id];
                ($existing ?? TitlePictureChoice::query()->createOrFirst(['page' => $page], $values))->fill($values)->save();
            }
        });
    }
}
