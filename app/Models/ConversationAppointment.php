<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\ConversationAppointmentFactory;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Termin des Zuteilungsgesprächs (ZE1) mit Eltern und Kind (#198, Paket Z3): geplant durch die Klassenlehrperson der
 * eigenen Klasse (App\Transition\Process\ConversationAppointments). Nur Datum, Zeit und Ort. Getrennt von der
 * ZE2-Planung SecondTalkPlan (Auflage 604). Gelöscht mit dem Kind bzw. sofort bei «nicht eintretend» (Auflage 603).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_student_id
 * @property Carbon $scheduled_at
 * @property string|null $place
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read TransitionStudent $student
 * @property-read ConversationSlotBooking|null $booking Buchung eines Gesprächsfensters durch die Eltern (#227)
 */
class ConversationAppointment extends Model
{
    /** @use HasFactory<ConversationAppointmentFactory> */
    use BelongsToOrganization, HasFactory, HasUuids, OptimisticLocking, RecordsDataChanges;

    /** @var list<string> */
    protected $fillable = ['transition_student_id', 'scheduled_at', 'place'];

    /** @var array<string, mixed> */
    protected $attributes = ['lock_version' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'lock_version' => 'integer',
        ];
    }

    /** @return BelongsTo<TransitionStudent, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(TransitionStudent::class, 'transition_student_id');
    }

    /** @return HasOne<ConversationSlotBooking, $this> */
    public function booking(): HasOne
    {
        return $this->hasOne(ConversationSlotBooking::class, 'conversation_appointment_id');
    }
}
