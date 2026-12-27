<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Hochgeladenes Bild prüfen und mit GD neu schreiben: nur PNG und JPEG, Metadaten (z. B. Aufnahmeort) und alles
 * Angehängte fallen weg. Für das Logo der Schule (#578) und das Bild einer Schulgemeinde (#621).
 */
final class UploadedPicture
{
    /**
     * @return array{mime: string, width: int, height: int, sha256: string, content: string} content = Base64
     *
     * @throws InvalidArgumentException Meldung für die Oberfläche
     */
    public static function clean(string $upload, int $maxSide, int $maxBytes): array
    {
        // Art und Abmessungen aus dem Inhalt, nicht aus Name oder Angabe des Browsers; vor dem Dekodieren
        $info = @getimagesizefromstring($upload);
        if ($info === false || ! in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) {
            throw new InvalidArgumentException('Die Datei ist kein PNG- oder JPEG-Bild.');
        }
        if ($info[0] > $maxSide || $info[1] > $maxSide) {
            throw new InvalidArgumentException("Das Bild darf höchstens {$maxSide} × {$maxSide} Pixel haben.");
        }
        $image = @imagecreatefromstring($upload);
        if ($image === false) {
            throw new InvalidArgumentException('Das Bild ist beschädigt und kann nicht gelesen werden.');
        }
        $png = $info[2] === IMAGETYPE_PNG;
        ob_start();
        if ($png) {
            // Transparenz erhalten, auch bei Palettenbildern
            imagepalettetotruecolor($image);
            imagealphablending($image, false);
            imagesavealpha($image, true);
            imagepng($image, null, 9);
        } else {
            imagejpeg($image, null, 90);
        }
        $clean = (string) ob_get_clean();
        if ($clean === '' || strlen($clean) > $maxBytes) {
            throw new InvalidArgumentException('Das Bild ist zu gross. Bitte mit kleineren Abmessungen speichern.');
        }

        return [
            'mime' => $png ? 'image/png' : 'image/jpeg',
            'width' => imagesx($image),
            'height' => imagesy($image),
            'sha256' => hash('sha256', $clean),
            'content' => base64_encode($clean),
        ];
    }
}
