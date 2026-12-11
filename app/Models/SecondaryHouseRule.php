<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use EduKSX\Core\Data\RecordsDataChanges;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Regel «Primarschulhaus → Sek-Schulhaus» je Einschulung (#223, Kontrollpunkt 1.5): nur Vorschlag beim Einteilen, nie
 * automatisch gespeichert (Auflage 709). Keine Personendaten.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_round_id
 * @property string $sending_school_id
 * @property string $secondary_school_house_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read SendingSchool $school
 * @property-read SecondarySchoolHouse $house
 */
class SecondaryHouseRule extends Model
{
    use BelongsToOrganization, HasUuids, RecordsDataChanges;

    /** @var list<string> */
    protected $fillable = [];

    /** @return BelongsTo<SendingSchool, $this> */
    public function school(): BelongsTo
    {
        return $this->belongsTo(SendingSchool::class, 'sending_school_id');
    }

    /** @return BelongsTo<SecondarySchoolHouse, $this> */
    public function house(): BelongsTo
    {
        return $this->belongsTo(SecondarySchoolHouse::class, 'secondary_school_house_id');
    }
}
