<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\TransitionStudentFactory;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Kind im Übertritt (Übertrittsdaten bis Connect, U5). Datensparsam (U7): nur Name, Vorname, Jahrgang und Klasse.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_round_id
 * @property string $transition_class_id
 * @property string|null $import_run_id
 * @property string $family_name
 * @property string $given_name
 * @property int $birth_year
 * @property string|null $external_ref
 * @property string|null $platform_id
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read TransitionClass $transitionClass
 */
class TransitionStudent extends Model
{
    /** @use HasFactory<TransitionStudentFactory> */
    use BelongsToOrganization, HasFactory, HasUuids, OptimisticLocking, RecordsDataChanges;

    /** @var list<string> */
    protected $fillable = ['transition_round_id', 'transition_class_id', 'import_run_id', 'family_name', 'given_name', 'birth_year', 'external_ref'];

    /** @var array<string, mixed> */
    protected $attributes = ['lock_version' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'birth_year' => 'integer',
            'lock_version' => 'integer',
        ];
    }

    /** @return BelongsTo<TransitionClass, $this> */
    public function transitionClass(): BelongsTo
    {
        return $this->belongsTo(TransitionClass::class, 'transition_class_id');
    }

    /** @return HasMany<PlacementDecision, $this> */
    public function placementDecisions(): HasMany
    {
        return $this->hasMany(PlacementDecision::class);
    }
}
