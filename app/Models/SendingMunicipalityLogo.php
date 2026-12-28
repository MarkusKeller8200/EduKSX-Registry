<?php

namespace App\Models;

use App\Documents\LogoPlacement;
use App\Documents\LogoPurpose;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\SenderLogo;
use EduKSX\Core\Data\RecordsDataChanges;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * Logos einer Primarschulgemeinde (#812): eines für die Briefe der Klassenlehrperson an die Eltern, eines unter der eigenen
 * Mail-Signatur der Gemeinde. Keine Personendaten. Fehlt das für Briefe, gilt das der
 * Sekundarschule; unter der eigenen Signatur steht dann keines (`DocumentLogo`).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $sending_municipality_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class SendingMunicipalityLogo extends Model
{
    use BelongsToOrganization, HasUuids, RecordsDataChanges, SenderLogo;

    /** @var list<string> */
    protected $fillable = ['sending_municipality_id', 'purpose', 'placement', 'mime', 'width', 'height', 'sha256', 'content'];

    public static function of(string $municipalityId, LogoPurpose $purpose): ?self
    {
        return self::query()->where('sending_municipality_id', $municipalityId)->where('purpose', $purpose->value)->first();
    }

    /**
     * Je Zweck, für die Oberfläche.
     *
     * @param  string  $base  Adresse, unter der `/logo/{purpose}` liegt
     * @return array<string, array{url: string, width: int, height: int, placement: string}|null>
     */
    public static function describe(string $municipalityId, string $base): array
    {
        return self::describeFor(['sending_municipality_id' => $municipalityId], fn (LogoPurpose $purpose): string => $base.'/logo/'.$purpose->value);
    }

    /**
     * Hochgeladenes Bild prüfen, neu schreiben und speichern (ersetzt ein bestehendes).
     *
     * @throws InvalidArgumentException Meldung für die Oberfläche
     */
    public static function store(SendingMunicipality $municipality, string $upload, LogoPurpose $purpose = LogoPurpose::Document, ?LogoPlacement $placement = null): self
    {
        return self::storeLogo(['sending_municipality_id' => $municipality->id], $purpose, $upload, $placement);
    }
}
