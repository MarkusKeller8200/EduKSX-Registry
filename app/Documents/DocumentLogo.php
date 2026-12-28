<?php

namespace App\Documents;

use App\Models\SchoolLogo;
use App\Models\SendingMunicipalityLogo;
use Closure;
use GdImage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Logos der Absender (#578, #812) für Dokumente und Mails (#579): Bilddaten, Masse und Platz; ohne Logo oder mit unlesbarem
 * Bild null. Dann steht der Name der Schule; ein Dokument oder eine Mail scheitert daran nie.
 *
 * @phpstan-type Logo array{bytes: string, mime: string, width: int, height: int, placement: string}
 * @phpstan-type MailLogo array{bytes: string, mime: string, width: int, height: int, display_width: int, display_height: int}
 */
final class DocumentLogo
{
    /** Grösse in Mails: höchstens doppelte Anzeigegrösse, scharf auch auf dichten Bildschirmen. */
    private const MAIL_SCALE = 2;

    /** Höchste Höhe unter der Signatur in mm; die Breite wie auf dem Brief. */
    private const SIGNATURE_HEIGHT = 20.0;

    /**
     * Logo der Sekundarschule für Briefe und PDF.
     *
     * @return Logo|null
     */
    public static function current(): ?array
    {
        return self::read(fn (): ?SchoolLogo => SchoolLogo::current());
    }

    /**
     * Eigenes Logo der Schulgemeinde für Briefe der Klassenlehrperson; ohne eigenes null.
     *
     * @return Logo|null
     */
    public static function ofMunicipality(string $municipalityId): ?array
    {
        return self::read(fn (): ?SendingMunicipalityLogo => SendingMunicipalityLogo::of($municipalityId, LogoPurpose::Document));
    }

    /**
     * Logo im Kopf der HTML-Mail.
     *
     * @return MailLogo|null
     */
    public static function forMail(): ?array
    {
        return self::small(fn (): ?SchoolLogo => SchoolLogo::current(), LogoHead::HEIGHT);
    }

    /**
     * Logo unter der Signatur (#812): Es gehört der Stelle, die unterschreibt. Mit der Signatur einer Schulgemeinde nur deren
     * Logo, sonst das der Sekundarschule.
     *
     * @param  array{id: string, organization_id: string, ...}|null  $municipality  Schulgemeinde mit eigener Signatur
     * @return MailLogo|null
     */
    public static function forSignature(?array $municipality): ?array
    {
        return self::small(fn (): SchoolLogo|SendingMunicipalityLogo|null => $municipality === null
            ? SchoolLogo::current(LogoPurpose::Mail)
            // die Organisation stammt aus dem Datensatz der Gemeinde; Aufträge laufen ohne ihren Kontext
            : SendingMunicipalityLogo::query()->inOrganization($municipality['organization_id'])
                ->where('sending_municipality_id', $municipality['id'])->where('purpose', LogoPurpose::Mail->value)->first(), self::SIGNATURE_HEIGHT);
    }

    /**
     * @param  Closure(): (SchoolLogo|SendingMunicipalityLogo|null)  $find
     * @return Logo|null
     */
    private static function read(Closure $find): ?array
    {
        try {
            $logo = $find();
            if ($logo === null) {
                return null;
            }
            $picture = $logo->picture();
            self::decode($picture['bytes']);

            return $picture;
        } catch (Throwable $e) {
            return self::unreadable($e);
        }
    }

    /**
     * Für Mails verkleinert (nie vergrössert) samt Anzeigemassen in Bildpunkten. Das verkleinerte Bild liegt nach seiner
     * Prüfsumme im Zwischenspeicher.
     *
     * @param  Closure(): (SchoolLogo|SendingMunicipalityLogo|null)  $find
     * @return MailLogo|null
     */
    private static function small(Closure $find, float $maxHeight): ?array
    {
        try {
            $logo = $find();
            if ($logo === null) {
                return null;
            }
            // Masse in mm, für die Anzeige in Bildpunkten (96 je Zoll)
            [$width, $height] = LogoHead::size(['width' => $logo->width, 'height' => $logo->height], height: $maxHeight);
            $display = ['display_width' => (int) round($width * 96 / 25.4), 'display_height' => (int) round($height * 96 / 25.4)];
            $small = Cache::remember('mail-logo:'.$logo->sha256.':'.$display['display_width'], now()->addDays(30), function () use ($logo, $display): array {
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
        Log::warning('Logo nicht lesbar.', ['exception' => $e::class]);

        return null;
    }
}
