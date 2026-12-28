<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\BoardHearingFactory;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Anhörung vor der Schulpflege (#203, Paket Z8, Entscheid U45): Gesprächstermin mit den Eltern je Kind mit Stufe 3
 * (an die Schulpflege überwiesen), dazu Schulleitung der Primarschule und (freiwillig) Lehrperson Sek als Eingeladene. Nur über
 * App\Transition\Process\BoardHearings (Rechte placement_decisions.board_write und read_sensitive, Auflage 639).
 * Adressen verschlüsselt. Gelöscht mit dem Kind bzw. sofort bei «nicht eintretend».
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_student_id
 * @property Carbon $scheduled_at
 * @property string|null $place
 * @property string $school_head_name
 * @property string $school_head_email verschlüsselt
 * @property string|null $secondary_teacher_name
 * @property string|null $secondary_teacher_email verschlüsselt
 * @property Carbon|null $notified_at letzte Einladung
 * @property int|null $notified_version lock_version bei der letzten Einladung
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read TransitionStudent $student
 */
class BoardHearing extends Model
{
    /** @use HasFactory<BoardHearingFactory> */
    use BelongsToOrganization, HasFactory, HasUuids, OptimisticLocking, RecordsDataChanges;

    /** @var list<string> */
    protected $fillable = ['transition_student_id', 'scheduled_at', 'place', 'school_head_name', 'school_head_email', 'secondary_teacher_name', 'secondary_teacher_email'];

    /** @var array<string, mixed> */
    protected $attributes = ['lock_version' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'school_head_email' => 'encrypted',
            'secondary_teacher_email' => 'encrypted',
            'notified_at' => 'datetime',
            'notified_version' => 'integer',
            'lock_version' => 'integer',
        ];
    }

    /** Termin, Ort oder Eingeladene seit der letzten Einladung geändert. */
    public function changedSinceNotice(): bool
    {
        return $this->notified_version !== null && $this->notified_version !== $this->lock_version;
    }

    /** @return BelongsTo<TransitionStudent, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(TransitionStudent::class, 'transition_student_id');
    }
}
