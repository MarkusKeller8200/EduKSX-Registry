<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use EduKSX\Core\Data\RecordsDataChanges;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Vermerk «Eltern wünschen Mail» (#205, Paket Z6, Entscheid D6, Auflage 625): die Klassenlehrperson hält im Gespräch
 * fest, dass die Eltern den Zuteilungsentscheid (ze1 bzw. ze2) per E-Mail wünschen – wann und von wem; dazu, wann
 * zuletzt gesendet wurde. Kein Passwort, keine Adresse, kein Inhalt (App\Transition\Process\ParentDecisionMail).
 * Gelöscht mit dem Kind bzw. sofort bei «nicht eintretend».
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_student_id
 * @property string $document
 * @property Carbon $requested_at
 * @property string|null $transition_teacher_id
 * @property Carbon|null $last_sent_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read TransitionStudent $student
 * @property-read TransitionTeacher|null $teacher
 */
class ParentMailRequest extends Model
{
    use BelongsToOrganization, HasUuids, RecordsDataChanges;

    /** @var list<string> */
    protected $fillable = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'requested_at' => 'datetime',
            'last_sent_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<TransitionStudent, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(TransitionStudent::class, 'transition_student_id');
    }

    /** @return BelongsTo<TransitionTeacher, $this> */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(TransitionTeacher::class, 'transition_teacher_id');
    }
}
