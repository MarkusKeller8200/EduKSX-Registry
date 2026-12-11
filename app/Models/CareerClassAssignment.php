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
 * Klassenzuteilung mit Zeitraum in der Schullaufbahn (#31, K8, KONZEPT-REGISTRY R6): Schulhaus und Klasse ab Beginn des
 * Schuljahres, Ende offen. Abschrift der Namen (überdauert die Einschulung), keine Abteilung (Auflage 534).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $learner_id
 * @property int $school_year_start
 * @property Carbon $starts_on
 * @property Carbon|null $ends_on
 * @property string|null $secondary_school_house_id
 * @property string $school_house_name
 * @property string|null $class_name
 * @property string|null $recorded_by_id
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Learner $learner
 */
class CareerClassAssignment extends Model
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
            'school_year_start' => 'integer',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'lock_version' => 'integer',
        ];
    }

    /** @return BelongsTo<Learner, $this> */
    public function learner(): BelongsTo
    {
        return $this->belongsTo(Learner::class);
    }
}
