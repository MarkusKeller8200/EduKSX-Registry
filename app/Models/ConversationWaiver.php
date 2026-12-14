<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use EduKSX\Core\Data\RecordsDataChanges;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Verzicht der Eltern auf einen Gesprächstermin (#294, Paket L8, Auflage 1132): nur der Zeitpunkt, keine Person und
 * kein Grund. Nur über App\Transition\Parents\Slots\ConversationWaivers.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_round_id
 * @property string $transition_student_id
 * @property Carbon $waived_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ConversationWaiver extends Model
{
    use BelongsToOrganization, HasUuids, RecordsDataChanges;

    /** @var list<string> */
    protected $fillable = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['waived_at' => 'datetime'];
    }
}
