<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Transition\Parents\Slots\AppointmentSight;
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
 * eigenen Klasse (App\Transition\Process\ConversationAppointments). Nur Datum, Zeit, Dauer und Ort. Getrennt von der
 * ZE2-Planung SecondTalkPlan (Auflage 604). Gelöscht mit dem Kind bzw. sofort bei «nicht eintretend» (Auflage 603).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_student_id
 * @property Carbon $scheduled_at
 * @property string|null $place
 * @property int|null $duration_minutes Dauer (#676); ohne Angabe siehe {@see minutes()}
 * @property bool $waiver_lifted eine Buchung der Eltern hat einen geltenden Verzicht des Kindes aufgehoben (#1046)
 * @property string|null $booked_by_guardian_id Person, die online gebucht hat (#1074), auch nach einer Verschiebung durch die Klassenlehrperson
 * @property string|null $agreed_with_guardian_id Person, mit der ihn die Klassenlehrperson vereinbart hat (#1074)
 * @property bool $restricted nur für diese Person bestimmt, siehe {@see AppointmentSight}
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read TransitionStudent $student
 * @property-read ConversationSlotBooking|null $booking belegtes Gesprächsfenster (#227, #684)
 */
class ConversationAppointment extends Model
{
    /** @use HasFactory<ConversationAppointmentFactory> */
    use BelongsToOrganization, HasFactory, HasUuids, OptimisticLocking, RecordsDataChanges;

    /** Dauer ohne Angabe und ohne gebuchtes Fenster */
    public const DEFAULT_MINUTES = 30;

    /** @var list<string> */
    protected $fillable = ['transition_student_id', 'scheduled_at', 'duration_minutes', 'place'];

    /** @var array<string, mixed> */
    protected $attributes = ['lock_version' => 0, 'waiver_lifted' => false, 'restricted' => false];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'duration_minutes' => 'integer',
            'waiver_lifted' => 'boolean',
            'restricted' => 'boolean',
            'lock_version' => 'integer',
        ];
    }

    /** Person, für die der Termin bei geschützten Kontaktangaben bestimmt ist (#1074); null = unbekannt */
    public function knownTo(): ?string
    {
        return $this->booked_by_guardian_id ?? $this->agreed_with_guardian_id;
    }

    /** Dauer in Minuten: eigene Angabe, sonst die des gebuchten Fensters, sonst die Vorgabe. */
    public function minutes(): int
    {
        return $this->duration_minutes ?? $this->booking?->slot->duration_minutes ?? self::DEFAULT_MINUTES;
    }

    /** Von den Eltern online gebucht (#227), also nicht von der Klassenlehrperson festgelegt (#684) */
    public function bookedOnline(): bool
    {
        return $this->booking !== null && ! $this->booking->by_teacher;
    }

    /** @return BelongsTo<TransitionStudent, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(TransitionStudent::class, 'transition_student_id');
    }

    /** @return BelongsTo<TransitionGuardian, $this> */
    public function bookedBy(): BelongsTo
    {
        return $this->belongsTo(TransitionGuardian::class, 'booked_by_guardian_id');
    }

    /** @return BelongsTo<TransitionGuardian, $this> */
    public function agreedWith(): BelongsTo
    {
        return $this->belongsTo(TransitionGuardian::class, 'agreed_with_guardian_id');
    }

    /** @return HasOne<ConversationSlotBooking, $this> */
    public function booking(): HasOne
    {
        return $this->hasOne(ConversationSlotBooking::class, 'conversation_appointment_id');
    }
}
