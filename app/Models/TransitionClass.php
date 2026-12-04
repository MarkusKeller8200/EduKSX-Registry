<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Transition\ClassStatus;
use Database\Factories\TransitionClassFactory;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * 6. Klasse einer abgebenden Schule in einer Runde (Übertrittsdaten, U5).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_round_id
 * @property string $sending_school_id
 * @property string|null $responsible_teacher_id
 * @property string $name
 * @property ClassStatus $status
 * @property string|null $platform_id
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read SendingSchool $school
 * @property-read TransitionTeacher|null $teacher
 */
class TransitionClass extends Model
{
    /** @use HasFactory<TransitionClassFactory> */
    use BelongsToOrganization, HasFactory, HasUuids, OptimisticLocking, RecordsDataChanges;

    /** @var list<string> */
    protected $fillable = ['transition_round_id', 'sending_school_id', 'responsible_teacher_id', 'name', 'status'];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'pending', 'lock_version' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => ClassStatus::class,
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

    /** @return BelongsTo<TransitionTeacher, $this> */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(TransitionTeacher::class, 'responsible_teacher_id');
    }

    /** @return HasMany<TransitionStudent, $this> */
    public function students(): HasMany
    {
        return $this->hasMany(TransitionStudent::class);
    }
}
