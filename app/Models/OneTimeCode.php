<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\OneTimeCodeFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Einmalcode zum Zugang (Konzept §3, Teil B): nur HMAC des Codes, 10 Minuten, höchstens 5 Versuche. Ohne Historie:
 * kurzlebig, Löschung nach 24 Stunden.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $access_link_id
 * @property string $code_hash
 * @property Carbon $expires_at
 * @property int $attempt_count
 * @property Carbon|null $consumed_at
 */
class OneTimeCode extends Model
{
    /** @use HasFactory<OneTimeCodeFactory> */
    use BelongsToOrganization, HasFactory, HasUuids;

    /** @var list<string> */
    protected $fillable = ['access_link_id', 'code_hash', 'expires_at'];

    /** @var array<string, mixed> */
    protected $attributes = ['attempt_count' => 0];

    /** @var list<string> */
    protected $hidden = ['code_hash'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
            'attempt_count' => 'integer',
        ];
    }

    /** @return BelongsTo<AccessLink, $this> */
    public function accessLink(): BelongsTo
    {
        return $this->belongsTo(AccessLink::class);
    }
}
