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
 * Eigenes Bild eines Schulhauses der Sekundarschule für die Standortübersicht (#720): höchstens eines, nur für Angemeldete mit
 * den Rechten der Seite, keine erkennbaren Personen (Auflage 2160). Die Historie hält beim Bild nur «changed» fest.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $secondary_school_house_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class SecondarySchoolHouseImage extends Model
{
    use BelongsToOrganization, HasUuids, OwnPicture, RecordsDataChanges;

    /** @var list<string> */
    protected $fillable = ['secondary_school_house_id', 'mime', 'width', 'height', 'sha256', 'content'];

    /** @var list<string> */
    protected $hidden = ['content'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['width' => 'integer', 'height' => 'integer'];
    }

    public static function of(SecondarySchoolHouse $house): ?self
    {
        return self::query()->where('secondary_school_house_id', $house->id)->first();
    }

    /**
     * Adressen mit Stand des Bildes je Schulhaus, nur wo es eines gibt. Lädt die Bilder nicht.
     *
     * @return array<string, string>
     */
    public static function urls(): array
    {
        $urls = [];
        foreach (self::query()->pluck('sha256', 'secondary_school_house_id') as $id => $hash) {
            $urls[(string) $id] = route('verwaltung.sek-klassen.houses.image', ['house' => $id, 'v' => self::version((string) $hash)], false);
        }

        return $urls;
    }

    /**
     * Hochgeladenes Bild prüfen, neu schreiben und speichern (ersetzt ein bestehendes).
     *
     * @throws InvalidArgumentException Meldung für die Oberfläche
     */
    public static function store(SecondarySchoolHouse $house, string $upload): self
    {
        return self::storeFor(['secondary_school_house_id' => $house->id], $upload);
    }
}
