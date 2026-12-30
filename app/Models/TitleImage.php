<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\OwnPicture;
use App\Support\UploadedPicture;
use EduKSX\Core\Data\RecordsDataChanges;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * Eigenes Titelbild der Sekundarschule (#932): auf beliebig vielen Seiten verwendbar, keine erkennbaren Personen (Auflage 2330).
 * Den Ausschnitt schneidet der Browser zu. Die Historie hält beim Bild nur «changed» fest.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $name
 * @property bool $animated Schnee, Blüten, Samen oder Blätter der Jahreszeit über dem Bild
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class TitleImage extends Model
{
    use BelongsToOrganization, HasUuids, OwnPicture, RecordsDataChanges;

    /** Format aller Titelbilder, wie die Zeichnungen */
    public const FORMAT = [1000, 230];

    public const MAX_NAME = 80;

    /** So viele eigene Bilder hält eine Schule höchstens vor. */
    public const MAX_IMAGES = 30;

    /** @var list<string> */
    protected $fillable = ['name', 'mime', 'width', 'height', 'sha256', 'content', 'animated'];

    /** @var list<string> */
    protected $hidden = ['content'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['width' => 'integer', 'height' => 'integer', 'animated' => 'boolean'];
    }

    /** Adresse mit Stand des Bildes, für den Zwischenspeicher des Browsers. */
    public static function urlOf(string $id, string $sha256): string
    {
        return route('title-image', ['image' => $id, 'v' => self::version($sha256)], false);
    }

    /**
     * Hochgeladenes Bild prüfen, neu schreiben und speichern.
     *
     * @throws InvalidArgumentException Meldung für die Oberfläche
     */
    public static function add(string $name, string $upload, bool $animated = true): self
    {
        return self::query()->create(['name' => $name, 'animated' => $animated] + self::clean($upload));
    }

    /**
     * @return array{mime: string, width: int, height: int, sha256: string, content: string}
     *
     * @throws InvalidArgumentException Meldung für die Oberfläche
     */
    public static function clean(string $upload): array
    {
        $picture = UploadedPicture::clean($upload, self::MAX_SIDE, 2 * self::MAX_KILOBYTES * 1024);
        [$width, $height] = self::FORMAT;
        // höchstens ein Hundertstel neben dem Format, sonst schneidet die Seite das Bild anders zu als die Vorschau
        if (abs($picture['width'] * $height / ($picture['height'] * $width) - 1) > 0.01) {
            throw new InvalidArgumentException("Das Bild muss das Format {$width} × {$height} haben.");
        }

        return $picture;
    }
}
