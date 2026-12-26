<?php

namespace App\Documents;

use App\Models\SchoolLogo;
use GdImage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Logo der Schule (#578) für Dokumente und Mails (#579): Bilddaten und Masse; ohne Logo oder mit unlesbarem Bild null.
 * Dann steht der Name der Schule; ein Dokument oder eine Mail scheitert daran nie.
 *
 * @phpstan-type Logo array{bytes: string, mime: string, width: int, height: int}
 */
final class DocumentLogo
{
    /** Grösse in Mails: höchstens doppelte Anzeigegrösse, scharf auch auf dichten Bildschirmen. */
    private const MAIL_SCALE = 2;

    /** @return Logo|null */
    public static function current(): ?array
    {
        try {
            $logo = SchoolLogo::current();
            if ($logo === null) {
                return null;
            }
            $bytes = $logo->bytes();
            self::decode($bytes);

            return ['bytes' => $bytes, 'mime' => $logo->mime, 'width' => $logo->width, 'height' => $logo->height];
        } catch (Throwable $e) {
            return self::unreadable($e);
        }
    }

    /**
     * Logo für die HTML-Mail: verkleinert (nie vergrössert) samt Anzeigemassen in Bildpunkten. Das verkleinerte Bild liegt
     * nach seiner Prüfsumme im Zwischenspeicher.
     *
     * @return array{bytes: string, mime: string, width: int, height: int, display_width: int, display_height: int}|null
     */
    public static function forMail(): ?array
    {
        try {
            $logo = SchoolLogo::current();
            if ($logo === null) {
                return null;
            }
            // Masse wie im Kopf der Dokumente, in Bildpunkten (96 je Zoll)
            [$width, $height] = DocumentPdf::logoSize(['width' => $logo->width, 'height' => $logo->height]);
            $display = ['display_width' => (int) round($width * 96 / 25.4), 'display_height' => (int) round($height * 96 / 25.4)];
            $small = Cache::remember('mail-logo:'.$logo->sha256, now()->addDays(30), function () use ($logo, $display): array {
                $bytes = $logo->bytes();
                $image = self::decode($bytes);
                $target = self::MAIL_SCALE * max(1, $display['display_width']);
                if (imagesx($image) <= $target) {
                    return ['bytes' => base64_encode($bytes), 'width' => imagesx($image), 'height' => imagesy($image)];
                }
                $scaled = imagescale($image, $target, max(1, (int) round(imagesy($image) * $target / imagesx($image))));
                if ($scaled === false) {
                    throw new RuntimeException('Logo nicht verkleinerbar.');
                }
                ob_start();
                if ($logo->mime === 'image/png') {
                    imagealphablending($scaled, false);
                    imagesavealpha($scaled, true);
                    imagepng($scaled, null, 9);
                } else {
                    imagejpeg($scaled, null, 85);
                }

                return ['bytes' => base64_encode((string) ob_get_clean()), 'width' => imagesx($scaled), 'height' => imagesy($scaled)];
            });

            return ['bytes' => (string) base64_decode($small['bytes'], true), 'mime' => $logo->mime, 'width' => $small['width'], 'height' => $small['height']] + $display;
        } catch (Throwable $e) {
            return self::unreadable($e);
        }
    }

    private static function decode(string $bytes): GdImage
    {
        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            throw new RuntimeException('Logo ist kein lesbares Bild.');
        }
        imagepalettetotruecolor($image);

        return $image;
    }

    private static function unreadable(Throwable $e): null
    {
        Log::warning('Logo der Schule nicht lesbar.', ['exception' => $e::class]);

        return null;
    }
}
