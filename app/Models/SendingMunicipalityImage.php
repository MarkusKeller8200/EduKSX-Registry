<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\OwnPicture;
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
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class SendingMunicipalityImage extends Model
{
    use BelongsToOrganization, HasUuids, OwnPicture, RecordsDataChanges;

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

    /**
     * Hochgeladenes Bild prüfen, neu schreiben und speichern (ersetzt ein bestehendes).
     *
     * @throws InvalidArgumentException Meldung für die Oberfläche
     */
    public static function store(SendingMunicipality $municipality, string $upload): self
    {
        return self::storeFor(['sending_municipality_id' => $municipality->id], $upload);
    }
}
