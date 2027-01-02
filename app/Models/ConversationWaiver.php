<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Transition\Parents\Slots\AppointmentSight;
use EduKSX\Core\Data\RecordsDataChanges;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Verzicht der Eltern auf einen Gesprächstermin (#294, Paket L8, Auflage 1132): Zeitpunkt und Person
 * (#1074, nur für Anzeige und Klärung bei geschützten Kontaktangaben), kein Grund. Nur über App\Transition\Parents\Slots\ConversationWaivers.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_round_id
 * @property string $transition_student_id
 * @property string|null $transition_guardian_id
 * @property bool $restricted nur für diese Person bestimmt, siehe {@see AppointmentSight}
 * @property Carbon $waived_at
 * @property Carbon|null $lifted_at von der Buchung der anderen Person überholt; die Klassenlehrperson klärt ihn
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ConversationWaiver extends Model
{
    use BelongsToOrganization, HasUuids, RecordsDataChanges;

    /** @var list<string> */
    protected $fillable = [];

    /** @var array<string, mixed> */
    protected $attributes = ['restricted' => false];

    /** @return BelongsTo<TransitionGuardian, $this> */
    public function guardian(): BelongsTo
    {
        return $this->belongsTo(TransitionGuardian::class, 'transition_guardian_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['waived_at' => 'datetime', 'lifted_at' => 'datetime', 'restricted' => 'boolean'];
    }
}
