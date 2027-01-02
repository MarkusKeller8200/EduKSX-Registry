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
 * Meldung der Eltern zu einem Feld der Personalien (#225, Paket E2, Auflage 741): nie eine Änderung der Personalien,
 * erst das Sekretariat übernimmt oder verwirft (App\Transition\Parents\Reports\ParentReports). Wert verschlüsselt und
 * beim Entscheid geleert; gelöscht 30 Tage nach dem Entscheid, mit dem Kind, bei «nicht eintretend» und beim Abschluss.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_round_id
 * @property string $transition_student_id
 * @property string|null $transition_guardian_id
 * @property string|null $parent_access_id
 * @property string $target student, guardian, second_guardian
 * @property string $field
 * @property string|null $new_value
 * @property bool $without_letter ohne Brief gesendet (#1046)
 * @property string $status open, accepted, rejected
 * @property Carbon|null $decided_at
 * @property string|null $decided_by_id
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read TransitionStudent $student
 * @property-read TransitionGuardian|null $guardian
 */
class ParentReportItem extends Model
{
    use BelongsToOrganization, HasUuids, OptimisticLocking, RecordsDataChanges;

    public const OPEN = 'open';

    public const ACCEPTED = 'accepted';

    public const REJECTED = 'rejected';

    /** @var list<string> Alle Änderungen nur über den Dienst (forceFill) */
    protected $fillable = [];

    /** @var list<string> Wert nie in Ausgaben des Modells */
    protected $hidden = ['new_value'];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => self::OPEN, 'lock_version' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'new_value' => 'encrypted',
            'decided_at' => 'datetime',
            'without_letter' => 'boolean',
            'lock_version' => 'integer',
        ];
    }

    /** @return BelongsTo<TransitionStudent, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(TransitionStudent::class, 'transition_student_id');
    }

    /** @return BelongsTo<TransitionGuardian, $this> */
    public function guardian(): BelongsTo
    {
        return $this->belongsTo(TransitionGuardian::class, 'transition_guardian_id');
    }
}
