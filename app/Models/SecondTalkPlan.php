<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\SecondTalkPlanFactory;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Planung des zweiten Übertrittsgesprächs (#114, Schritt 9): Lehrperson der Sekundarschule, Termin und Ort je Kind mit
 * ZE1 «nicht einverstanden». Nur über App\Transition\Process\SecondTalkPlanning (Recht second_talks.write und
 * placement_decisions.read_sensitive, Auflage 261). Adresse verschlüsselt. Gelöscht mit dem Kind bzw. sofort bei
 * «nicht eintretend» (Auflage 267).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_student_id
 * @property string $secondary_teacher_name
 * @property string $secondary_teacher_email verschlüsselt
 * @property Carbon|null $scheduled_at
 * @property string|null $place
 * @property Carbon|null $notified_at letzte Mitteilung
 * @property int|null $notified_version lock_version bei der letzten Mitteilung
 * @property bool $scheduled_by_teacher Termin von der Klassenlehrperson eingetragen (#215)
 * @property Carbon|null $secondary_notified_at letzte tatsächlich versendete Mitteilung an die Lehrperson der Sek (#215)
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read TransitionStudent $student
 */
class SecondTalkPlan extends Model
{
    /** @use HasFactory<SecondTalkPlanFactory> */
    use BelongsToOrganization, HasFactory, HasUuids, OptimisticLocking, RecordsDataChanges;

    /** @var list<string> */
    protected $fillable = ['transition_student_id', 'secondary_teacher_name', 'secondary_teacher_email', 'scheduled_at', 'place'];

    /** @var array<string, mixed> */
    protected $attributes = ['lock_version' => 0, 'scheduled_by_teacher' => false];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'secondary_teacher_email' => 'encrypted',
            'scheduled_at' => 'datetime',
            'notified_at' => 'datetime',
            'notified_version' => 'integer',
            'scheduled_by_teacher' => 'boolean',
            'secondary_notified_at' => 'datetime',
            'lock_version' => 'integer',
        ];
    }

    /** Termin, Ort oder Lehrperson seit der letzten Mitteilung geändert. */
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
