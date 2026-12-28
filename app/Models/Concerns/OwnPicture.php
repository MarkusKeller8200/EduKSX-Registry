<?php

namespace App\Models\Concerns;

use App\Support\UploadedPicture;
use InvalidArgumentException;

/**
 * Eigenes Bild zu einem Datensatz (Schulgemeinde #621, Schulhaus #720): höchstens eines, als Base64 in der Datenbank, vom
 * Server geprüft und neu geschrieben (UploadedPicture).
 *
 * @property string $mime image/png oder image/jpeg
 * @property int $width Pixel
 * @property int $height Pixel
 * @property string $sha256
 * @property string $content Base64; nie direkt ausgeben, bytes() verwenden
 */
trait OwnPicture
{
    /** Höchstgrösse der hochgeladenen Datei; der Browser verkleinert Fotos vorher. */
    public const MAX_KILOBYTES = 2048;

    /** Höchste Breite bzw. Höhe in Pixel; begrenzt auch den Speicher beim Neuschreiben. */
    public const MAX_SIDE = 2000;

    /** Stand des Bildes in der Adresse, für den Zwischenspeicher des Browsers. */
    public static function version(string $sha256): string
    {
        return substr($sha256, 0, 16);
    }

    /** Bilddaten (PNG bzw. JPEG laut mime). */
    public function bytes(): string
    {
        return (string) base64_decode($this->content, true);
    }

    /**
     * Hochgeladenes Bild prüfen, neu schreiben und speichern (ersetzt ein bestehendes).
     *
     * @param  array<string, string>  $owner  Merkmale des Datensatzes, zu dem es höchstens ein Bild gibt
     * @param  array<string, string>  $extra  weitere Felder neben dem Bild
     *
     * @throws InvalidArgumentException Meldung für die Oberfläche
     */
    private static function storeFor(array $owner, string $upload, array $extra = []): self
    {
        $picture = UploadedPicture::clean($upload, self::MAX_SIDE, 2 * self::MAX_KILOBYTES * 1024) + $extra;
        $image = self::query()->where($owner)->first()
            ?? self::query()->createOrFirst($owner, $picture);   // zwei gleichzeitige Uploads
        $image->fill($picture)->save();

        return $image;
    }
}
