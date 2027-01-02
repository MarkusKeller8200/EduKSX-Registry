<?php

namespace App\Models;

use App\Casts\SpecialNeedsEncrypted;
use App\Models\Concerns\BelongsToOrganization;
use App\Transition\SpecialNeeds\SpecialNeedsVersions;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Fassung der Beilage «Fördermassnahmen» einer abgebenden Lehrperson (#1044, K4) oder Angaben von vor der Umstellung.
 * Die Sicht der Schule entsteht daraus ({@see SpecialNeedsVersions}).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_student_id
 * @property string $origin {@see TEACHER} oder {@see UNKNOWN}
 * @property string|null $transition_class_id Klasse bei der Erfassung
 * @property string|null $transition_teacher_id
 * @property string $content JSON (verschlüsselt), lesen mit {@see values()}
 * @property Carbon|null $completed_at
 * @property int $lock_version
 * @property-read TransitionTeacher|null $teacher
 */
class TransitionSpecialNeeds extends Model
{
    use BelongsToOrganization, HasUuids, OptimisticLocking, RecordsDataChanges;

    public const TEACHER = 'sending_teacher';

    /** vor der Umstellung erfasst, Herkunft nicht mehr feststellbar */
    public const UNKNOWN = 'unknown';

    protected $table = 'transition_special_needs';

    /** @var list<string> */
    protected $fillable = ['transition_student_id', 'origin', 'transition_class_id', 'transition_teacher_id', 'content', 'completed_at'];

    /** @var array<string, mixed> */
    protected $attributes = ['lock_version' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['content' => SpecialNeedsEncrypted::class, 'completed_at' => 'datetime', 'lock_version' => 'integer'];
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        return (array) json_decode($this->content, true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return list<array<string, string|null>> */
    public function measures(): array
    {
        return array_values((array) ($this->values()['measures'] ?? []));
    }

    /** @return BelongsTo<TransitionTeacher, $this> */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(TransitionTeacher::class, 'transition_teacher_id');
    }

    /** @return BelongsTo<TransitionStudent, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(TransitionStudent::class, 'transition_student_id');
    }
}
