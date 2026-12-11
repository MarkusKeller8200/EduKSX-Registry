<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use EduKSX\Core\Data\RecordsDataChanges;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Schulleitung eines Sek-Schulhauses (#221, Kontrollpunkt 1.3): Konto mit Rolle school_head ↔ Schulhaus. Nur über
 * App\Transition\ClassAssignment\SecondarySchoolHouseHeads; die Rolle wird dort geprüft (Auflage 701).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $secondary_school_house_id
 * @property string $user_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read SecondarySchoolHouse $house
 * @property-read User $user
 */
class SecondarySchoolHouseHead extends Model
{
    use BelongsToOrganization, HasUuids, RecordsDataChanges;

    /** @var list<string> */
    protected $fillable = [];

    /** @return BelongsTo<SecondarySchoolHouse, $this> */
    public function house(): BelongsTo
    {
        return $this->belongsTo(SecondarySchoolHouse::class, 'secondary_school_house_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
