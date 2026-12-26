<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use EduKSX\Core\Data\RecordsDataChanges;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * Logo der Sekundarschule (#578): eines je Organisation, öffentlich lesbar, keine Personendaten. Das Bild wird geprüft und
 * mit GD neu geschrieben; dabei fallen Metadaten und alles Angehängte weg. Kein SVG. Die Historie hält beim Bild nur
 * «changed» fest.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $mime image/png oder image/jpeg
 * @property int $width Pixel
 * @property int $height Pixel
 * @property string $sha256
 * @property string $content Base64; nie direkt ausgeben, bytes() verwenden
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class SchoolLogo extends Model
{
    use BelongsToOrganization, HasUuids, RecordsDataChanges;

    /** Höchstgrösse der hochgeladenen Datei. */
    public const MAX_KILOBYTES = 1024;

    /** Höchste Breite bzw. Höhe in Pixel; begrenzt auch den Speicher beim Neuschreiben. */
    public const MAX_SIDE = 2000;

    /** @var list<string> */
    protected $fillable = ['mime', 'width', 'height', 'sha256', 'content'];

    /** @var list<string> */
    protected $hidden = ['content'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['width' => 'integer', 'height' => 'integer'];
    }

    /** Logo der laufenden Organisation, ohne Logo null. */
    public static function current(): ?self
    {
        return self::query()->first();
    }

    /** Adresse mit Stand des Bildes (für den Zwischenspeicher), ohne Logo null. Lädt das Bild nicht. */
    public static function url(): ?string
    {
        $hash = self::query()->value('sha256');

        return is_string($hash) ? route('school-logo', ['v' => self::version($hash)], false) : null;
    }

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
     * Hochgeladenes Bild prüfen, neu schreiben und als Logo speichern (ersetzt ein bestehendes).
     *
     * @throws InvalidArgumentException Meldung für die Oberfläche
     */
    public static function store(string $upload): self
    {
        // Art und Abmessungen aus dem Inhalt, nicht aus Name oder Angabe des Browsers; vor dem Dekodieren
        $info = @getimagesizefromstring($upload);
        if ($info === false || ! in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) {
            throw new InvalidArgumentException('Die Datei ist kein PNG- oder JPEG-Bild.');
        }
        if ($info[0] > self::MAX_SIDE || $info[1] > self::MAX_SIDE) {
            throw new InvalidArgumentException('Das Bild darf höchstens '.self::MAX_SIDE.' × '.self::MAX_SIDE.' Pixel haben.');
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
        // neu geschrieben kann ein Bild grösser sein als die hochgeladene Datei
        if ($clean === '' || strlen($clean) > 2 * self::MAX_KILOBYTES * 1024) {
            throw new InvalidArgumentException('Das Bild ist zu gross. Bitte mit kleineren Abmessungen speichern.');
        }
        $logo = self::current() ?? new self;
        $logo->fill([
            'mime' => $png ? 'image/png' : 'image/jpeg',
            'width' => imagesx($image),
            'height' => imagesy($image),
            'sha256' => hash('sha256', $clean),
            'content' => base64_encode($clean),
        ])->save();

        return $logo;
    }
}
