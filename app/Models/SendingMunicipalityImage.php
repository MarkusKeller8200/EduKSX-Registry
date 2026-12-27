<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Support\UploadedPicture;
use EduKSX\Core\Data\RecordsDataChanges;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * Eigenes Bild einer Primarschulgemeinde für den Kopf ihrer Seite (#621): höchstens eines je Schulgemeinde, nur für
 * Angemeldete mit `organizations.write`, keine erkennbaren Personen (Auflage 1660). Geprüft und neu geschrieben wie das
 * Logo der Schule; die Historie hält beim Bild nur «changed» fest.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $sending_municipality_id
 * @property string $mime image/png oder image/jpeg
 * @property int $width Pixel
 * @property int $height Pixel
 * @property string $sha256
 * @property string $content Base64; nie direkt ausgeben, bytes() verwenden
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class SendingMunicipalityImage extends Model
{
    use BelongsToOrganization, HasUuids, RecordsDataChanges;

    /** Höchstgrösse der hochgeladenen Datei; der Browser verkleinert Fotos vorher. */
    public const MAX_KILOBYTES = 2048;

    /** Höchste Breite bzw. Höhe in Pixel; begrenzt auch den Speicher beim Neuschreiben. */
    public const MAX_SIDE = 2000;

    /** @var list<string> */
    protected $fillable = ['sending_municipality_id', 'mime', 'width', 'height', 'sha256', 'content'];

    /** @var list<string> */
    protected $hidden = ['content'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['width' => 'integer', 'height' => 'integer'];
    }

    public static function of(SendingMunicipality $municipality): ?self
    {
        return self::query()->where('sending_municipality_id', $municipality->id)->first();
    }

    /** Adresse mit Stand des Bildes (für den Zwischenspeicher), ohne eigenes Bild null. Lädt das Bild nicht. */
    public static function url(SendingMunicipality $municipality): ?string
    {
        $hash = self::query()->where('sending_municipality_id', $municipality->id)->value('sha256');

        return is_string($hash) ? route('verwaltung.schulen.bild.show', [$municipality, 'v' => self::version($hash)], false) : null;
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
     * Hochgeladenes Bild prüfen, neu schreiben und speichern (ersetzt ein bestehendes).
     *
     * @throws InvalidArgumentException Meldung für die Oberfläche
     */
    public static function store(SendingMunicipality $municipality, string $upload): self
    {
        $picture = UploadedPicture::clean($upload, self::MAX_SIDE, 2 * self::MAX_KILOBYTES * 1024);
        $image = self::of($municipality)
            ?? self::query()->createOrFirst(['sending_municipality_id' => $municipality->id], $picture);   // zwei gleichzeitige Uploads
        $image->fill($picture)->save();

        return $image;
    }
}
