<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Transition\ClassStatus;
use Database\Factories\TransitionClassFactory;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * 6. Klasse einer abgebenden Schule in einer Einschulung (Übertrittsdaten, U5).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_round_id
 * @property string $sending_school_id
 * @property string $name
 * @property ClassStatus $status
 * @property Carbon|null $deadline_extended_until verlängerte Frist der Klasse (H1, #21)
 * @property string|null $platform_id
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read SendingSchool $school
 * @property-read TransitionRound $round
 * @property-read Collection<int, TransitionStudent> $students
 * @property-read Collection<int, TransitionTeacher> $teachers
 */
class TransitionClass extends Model
{
    /** @use HasFactory<TransitionClassFactory> */
    use BelongsToOrganization, HasFactory, HasUuids, OptimisticLocking, RecordsDataChanges;

    /** @var list<string> */
    protected $fillable = ['transition_round_id', 'sending_school_id', 'name', 'status'];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'pending', 'lock_version' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => ClassStatus::class,
            'deadline_extended_until' => 'date',
            'lock_version' => 'integer',
        ];
    }

    /** @return BelongsTo<TransitionRound, $this> */
    public function round(): BelongsTo
    {
        return $this->belongsTo(TransitionRound::class, 'transition_round_id');
    }

    /** @return BelongsTo<SendingSchool, $this> */
    public function school(): BelongsTo
    {
        return $this->belongsTo(SendingSchool::class, 'sending_school_id');
    }

    /**
     * Klassenlehrpersonen (Stellenteilung möglich) über transition_class_teachers. Nur zum Lesen; Zuordnungen legt
     * man über das Modell TransitionClassTeacher an (UUID und Organisation je Zeile).
     *
     * @return BelongsToMany<TransitionTeacher, $this>
     */
    public function teachers(): BelongsToMany
    {
        return $this->belongsToMany(TransitionTeacher::class, 'transition_class_teachers');
    }

    /** @return HasMany<TransitionStudent, $this> */
    public function students(): HasMany
    {
        return $this->hasMany(TransitionStudent::class);
    }
}
