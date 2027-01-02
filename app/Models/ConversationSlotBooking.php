<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use EduKSX\Core\Data\RecordsDataChanges;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Buchung eines Gesprächsfensters durch die Eltern (#227, Paket E4) oder die Klassenlehrperson (#684): verbindet das Fenster mit dem Termin des Kindes
 * (conversation_appointments). UNIQUE je Fenster und je Termin; gelöscht mit dem Termin (Fenster wieder frei).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $conversation_slot_id
 * @property string $conversation_appointment_id
 * @property bool $by_teacher von der Klassenlehrperson belegt; die Eltern ändern den Termin dann nicht online
 * @property bool $waiver_lifted diese Buchung der Eltern hat einen geltenden Verzicht des Kindes aufgehoben (#1046)
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read ConversationSlot $slot
 * @property-read ConversationAppointment $appointment
 */
class ConversationSlotBooking extends Model
{
    use BelongsToOrganization, HasUuids, RecordsDataChanges;

    /** @var list<string> */
    protected $fillable = [];

    /** @var array<string, mixed> */
    protected $attributes = ['by_teacher' => false, 'waiver_lifted' => false];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['by_teacher' => 'boolean', 'waiver_lifted' => 'boolean'];
    }

    /** @return BelongsTo<ConversationSlot, $this> */
    public function slot(): BelongsTo
    {
        return $this->belongsTo(ConversationSlot::class, 'conversation_slot_id');
    }

    /** @return BelongsTo<ConversationAppointment, $this> */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(ConversationAppointment::class, 'conversation_appointment_id');
    }
}
