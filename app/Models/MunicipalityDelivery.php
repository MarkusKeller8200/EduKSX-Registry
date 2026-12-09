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
 * Lieferauftrag an die Schulverwaltung einer Primarschulgemeinde für eine Einschulung (#111, Schritte 2 und 3 des
 * Assistenten #110): Frist, eingeladene Person, letzte Erinnerung, letzte Lieferung. Ohne Personendaten ausser
 * Konto-IDs (Auflage 256); gelöscht mit der Einschulung.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_round_id
 * @property string $sending_municipality_id
 * @property Carbon $due_on
 * @property Carbon $invited_at
 * @property string|null $invited_by_id
 * @property string|null $invited_user_id
 * @property Carbon|null $last_reminded_at
 * @property Carbon|null $delivered_at
 * @property string|null $delivered_by_id
 * @property string|null $import_run_id
 * @property Carbon|null $completed_at Lieferung abgeschlossen (#159 Teil B); ein neuer Import setzt zurück
 * @property string|null $completed_by_id
 * @property int $lock_version
 * @property-read TransitionRound $round
 * @property-read SendingMunicipality $municipality
 * @property-read User|null $invitedUser
 */
class MunicipalityDelivery extends Model
{
    use BelongsToOrganization, HasUuids, OptimisticLocking, RecordsDataChanges;

    /** @var list<string> */
    protected $fillable = ['transition_round_id', 'sending_municipality_id', 'due_on', 'invited_at', 'invited_by_id', 'invited_user_id'];

    /** @var array<string, mixed> */
    protected $attributes = ['lock_version' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'due_on' => 'date',
            'invited_at' => 'datetime',
            'last_reminded_at' => 'datetime',
            'delivered_at' => 'datetime',
            'completed_at' => 'datetime',
            'lock_version' => 'integer',
        ];
    }

    /** @return BelongsTo<TransitionRound, $this> */
    public function round(): BelongsTo
    {
        return $this->belongsTo(TransitionRound::class, 'transition_round_id');
    }

    /** @return BelongsTo<SendingMunicipality, $this> */
    public function municipality(): BelongsTo
    {
        return $this->belongsTo(SendingMunicipality::class, 'sending_municipality_id');
    }

    /** @return BelongsTo<User, $this> */
    public function invitedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_user_id');
    }

    public function isOverdue(): bool
    {
        return $this->delivered_at === null && $this->due_on->copy()->endOfDay()->isPast();
    }
}
