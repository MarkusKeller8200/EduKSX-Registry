<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Transition\NameKey;
use Database\Factories\SendingSchoolFactory;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Abgebende Schule bzw. Schulhaus einer Primarschulgemeinde (Übertrittsdaten, U5).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $sending_municipality_id
 * @property string $name
 * @property string|null $name_key normalisierter Name für den Abgleich (App\Transition\NameKey)
 * @property string|null $postal_street Anschrift (#596), ohne Personennamen
 * @property string|null $postal_locality PLZ und Ort
 * @property string|null $platform_id
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read SendingMunicipality $municipality
 */
class SendingSchool extends Model
{
    /** @use HasFactory<SendingSchoolFactory> */
    use BelongsToOrganization, HasFactory, HasUuids, OptimisticLocking, RecordsDataChanges;

    /** @var list<string> */
    protected $fillable = ['sending_municipality_id', 'name', 'postal_street', 'postal_locality', 'platform_id'];

    /** @var array<string, mixed> */
    protected $attributes = ['lock_version' => 0];

    protected static function booted(): void
    {
        static::saving(function (SendingSchool $school): void {
            // nur bei geändertem Namen neu: Altbestand mit Kollision behält «key#id» aus der Migration 040100
            if ($school->isDirty('name') || $school->getAttribute('name_key') === null) {
                $school->name_key = NameKey::normalize($school->name);
            }
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['lock_version' => 'integer'];
    }

    /** @return BelongsTo<SendingMunicipality, $this> */
    public function municipality(): BelongsTo
    {
        return $this->belongsTo(SendingMunicipality::class, 'sending_municipality_id');
    }
}
