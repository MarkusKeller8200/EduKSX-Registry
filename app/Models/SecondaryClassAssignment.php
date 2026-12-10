<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Einteilung eines eintretenden Kindes in Sek-Schulhaus und (optional) Sek-Klasse (#31, K2). Eine Zeile je Kind;
 * schreiben nur über App\Transition\ClassAssignment\ClassAssignmentService.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_round_id
 * @property string $transition_student_id
 * @property string $secondary_school_house_id
 * @property string|null $secondary_class_id leer = nur Schulhaus, Klasse offen (F5)
 * @property string|null $division_at_assignment verschlüsselt: massgebende Abteilung beim Einteilen
 * @property Carbon $assigned_at
 * @property string|null $assigned_by_id
 * @property Carbon|null $changed_after_completion_at Umteilung nach dem Abschlussvermerk (F8)
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read TransitionStudent $student
 * @property-read SecondarySchoolHouse $house
 * @property-read SecondaryClass|null $secondaryClass
 */
class SecondaryClassAssignment extends Model
{
    use BelongsToOrganization, HasUuids, OptimisticLocking, RecordsDataChanges;

    /** @var list<string> */
    protected $fillable = [];

    /** @var array<string, mixed> */
    protected $attributes = ['lock_version' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'division_at_assignment' => 'encrypted',
            'assigned_at' => 'datetime',
            'changed_after_completion_at' => 'datetime',
            'lock_version' => 'integer',
        ];
    }

    /** @return BelongsTo<TransitionStudent, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(TransitionStudent::class, 'transition_student_id');
    }

    /** @return BelongsTo<SecondarySchoolHouse, $this> */
    public function house(): BelongsTo
    {
        return $this->belongsTo(SecondarySchoolHouse::class, 'secondary_school_house_id');
    }

    /** @return BelongsTo<SecondaryClass, $this> */
    public function secondaryClass(): BelongsTo
    {
        return $this->belongsTo(SecondaryClass::class, 'secondary_class_id');
    }
}
