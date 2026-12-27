<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Kalenderabo des Terminplans (#667), höchstens eines je Konto; geschrieben von App\Transition\Calendar\ScheduleSubscriptions.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $user_id
 * @property string $token_hash
 * @property Carbon $last_seen_on letzter Tag, an dem die Person mit Leserecht angemeldet war
 * @property Carbon $created_at
 * @property-read User|null $user
 */
class CalendarSubscription extends Model
{
    use BelongsToOrganization, HasUuids;

    /** @var list<string> */
    protected $fillable = ['user_id', 'token_hash', 'last_seen_on'];

    /** @var list<string> */
    protected $hidden = ['token_hash'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['last_seen_on' => 'date'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
