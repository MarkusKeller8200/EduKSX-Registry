<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Transition\Access\TransitionAccesses;
use Database\Factories\TransitionClassTeacherFactory;
use EduKSX\Core\Data\RecordsDataChanges;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Zuordnung Klassenlehrperson ↔ Klasse (mehrere Klassenlehrpersonen je Klasse, Delta Sek-Formular).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_class_id
 * @property string $transition_teacher_id
 */
class TransitionClassTeacher extends Model
{
    /** @use HasFactory<TransitionClassTeacherFactory> */
    use BelongsToOrganization, HasFactory, HasUuids, RecordsDataChanges;

    /** @var list<string> */
    protected $fillable = ['transition_class_id', 'transition_teacher_id'];

    protected static function booted(): void
    {
        static::deleting(fn (TransitionClassTeacher $row) => TransitionAccesses::detached($row->transition_class_id, $row->transition_teacher_id));
    }

    /** @return BelongsTo<TransitionClass, $this> */
    public function transitionClass(): BelongsTo
    {
        return $this->belongsTo(TransitionClass::class, 'transition_class_id');
    }

    /** @return BelongsTo<TransitionTeacher, $this> */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(TransitionTeacher::class, 'transition_teacher_id');
    }
}
