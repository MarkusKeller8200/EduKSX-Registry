<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Gesprächsfenster einer Klasse für die Eltern (#227, Paket E4, Auflage 748): Beginn, Dauer, Ort; ohne Bezug zu einem
 * Kind. Gebucht über ConversationSlotBooking (höchstens einmal). Angelegt und freigegeben durch die Klassenlehrperson
 * (App\Transition\Parents\Slots\ConversationSlots).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_class_id
 * @property Carbon $starts_at
 * @property int $duration_minutes
 * @property string|null $place
 * @property Carbon|null $released_at
 * @property string|null $series_id Fenster eines Tages aus einem Vorgang (#680), nur intern
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read TransitionClass $transitionClass
 * @property-read ConversationSlotBooking|null $booking
 */
class ConversationSlot extends Model
{
    use BelongsToOrganization, HasUuids, OptimisticLocking, RecordsDataChanges;

    /** @var list<string> Alle Änderungen nur über den Dienst (forceFill) */
    protected $fillable = [];

    /** @var array<string, mixed> */
    protected $attributes = ['lock_version' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'duration_minutes' => 'integer',
            'released_at' => 'datetime',
            'lock_version' => 'integer',
        ];
    }

    /** @return BelongsTo<TransitionClass, $this> */
    public function transitionClass(): BelongsTo
    {
        return $this->belongsTo(TransitionClass::class, 'transition_class_id');
    }

    /** @return HasOne<ConversationSlotBooking, $this> */
    public function booking(): HasOne
    {
        return $this->hasOne(ConversationSlotBooking::class, 'conversation_slot_id');
    }
}
