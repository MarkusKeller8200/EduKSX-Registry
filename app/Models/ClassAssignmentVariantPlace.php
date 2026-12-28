<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Platz eines Kindes in einer Variante (#757): Schulhaus oder Klasse, nie beides. Ohne Zeile ist das Kind in der Variante nicht
 * eingeteilt.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_round_id
 * @property string $class_assignment_variant_id
 * @property string $transition_student_id
 * @property string|null $secondary_school_house_id nur Schulhaus, Klasse noch offen
 * @property string|null $secondary_class_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read ClassAssignmentVariant $variant
 * @property-read SecondarySchoolHouse|null $house
 * @property-read SecondaryClass|null $secondaryClass
 */
class ClassAssignmentVariantPlace extends Model
{
    use BelongsToOrganization, HasUuids;

    /** @var list<string> */
    protected $fillable = [];

    /** @return BelongsTo<ClassAssignmentVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ClassAssignmentVariant::class, 'class_assignment_variant_id');
    }

    /** @return BelongsTo<SecondarySchoolHouse, $this> */
    public function house(): BelongsTo
    {
        return $this->belongsTo(SecondarySchoolHouse::class, 'secondary_school_house_id');
    }

    /** @return BelongsTo<SecondaryClass, $this> */
    public function secondaryClass(): BelongsTo
    {
        return $this->belongsTo(SecondaryClass::class);
    }
}
