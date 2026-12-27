<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Kalenderabo einer Klassenlehrperson (#677), höchstens eines je Zugang; geschrieben von App\Transition\Calendar\TeacherSubscriptions.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $access_link_id
 * @property string $token_hash
 * @property Carbon $created_at
 * @property-read AccessLink|null $accessLink
 */
class TeacherCalendarSubscription extends Model
{
    use BelongsToOrganization, HasUuids;

    /** @var list<string> */
    protected $fillable = ['access_link_id', 'token_hash'];

    /** @var list<string> */
    protected $hidden = ['token_hash'];

    /** @return BelongsTo<AccessLink, $this> */
    public function accessLink(): BelongsTo
    {
        return $this->belongsTo(AccessLink::class);
    }
}
