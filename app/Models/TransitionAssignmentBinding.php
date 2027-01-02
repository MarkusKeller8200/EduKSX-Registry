<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Zugang einer Lehrperson zu ihrer Klasse über EduKSX-Ident, nur in einem Übertritt (#510 Paket 6, UT9). Nie neben einem Link; lebt nach dem
 * Ende nie wieder auf (Auflage 1539).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $assignment_id Kennung der Zuweisung in EduKSX-Ident
 * @property string|null $user_id ab der ersten Anmeldung
 * @property Carbon $created_at
 * @property Carbon $ends_on
 * @property bool $anchored mit der Organisation der Gemeinde übergeben (#1045)
 * @property Carbon|null $renewal_reminded_at
 * @property Carbon|null $held_at nach dem Zurückspielen einer Sicherung, bis zur einzelnen Bestätigung
 * @property string $transition_scope_class_id
 * @property string $transition_class_id
 * @property string $transition_teacher_id
 * @property-read TransitionScopeClass|null $scopeClass
 * @property-read TransitionClass $transitionClass
 * @property-read TransitionTeacher $teacher
 */
class TransitionAssignmentBinding extends Model
{
    use BelongsToOrganization, HasUuids;

    /** @var list<string> */
    protected $guarded = ['*'];

    /** @var array<string, mixed> */
    protected $attributes = ['anchored' => false];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['ends_on' => 'date', 'anchored' => 'boolean', 'renewal_reminded_at' => 'datetime', 'held_at' => 'datetime'];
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

    /** @return BelongsTo<TransitionScopeClass, $this> */
    public function scopeClass(): BelongsTo
    {
        return $this->belongsTo(TransitionScopeClass::class, 'transition_scope_class_id');
    }
}
