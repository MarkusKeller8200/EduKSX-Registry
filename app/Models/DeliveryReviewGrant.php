<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Freigabe geschützter Angaben im gelieferten Stand für ein Konto der Primarschulgemeinde und eine Lieferung (#1031, DB-Standard RS12).
 * Nur über App\Transition\Delivery\DeliveryReviews. Ohne Historie: Jeder Schritt steht im Sicherheitsprotokoll.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $user_id
 * @property string $municipality_delivery_id
 * @property list<string> $groups
 * @property string $mandate_reference
 * @property string|null $main_assignment_id Funktion im Rollenmodell, von der die Freigabe ausgeht
 * @property string|null $base_assignment_id Grundzuweisung im Rollenmodell, nur für diese Freigabe
 * @property string|null $assignment_id Zusatzrolle im Rollenmodell (Core E133)
 * @property string|null $requested_by_id
 * @property 'pending'|'approved'|'rejected'|'expired'|'ended' $status
 * @property string|null $decided_by_id
 * @property Carbon|null $decided_at
 * @property Carbon $expires_at Frist zum Bestätigen
 * @property Carbon|null $ended_at
 * @property string|null $end_reason
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $target
 * @property-read User|null $requester
 * @property-read MunicipalityDelivery $delivery
 */
class DeliveryReviewGrant extends Model
{
    use BelongsToOrganization, HasUuids, OptimisticLocking;

    /** @var list<string> */
    protected $fillable = [];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'pending', 'lock_version' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['decided_at' => 'datetime', 'expires_at' => 'datetime', 'ended_at' => 'datetime', 'lock_version' => 'integer'];
    }

    /** @return Attribute<list<string>, list<string>> */
    protected function groups(): Attribute
    {
        return Attribute::make(get: fn (string $value): array => explode(',', $value), set: fn (array $value): string => implode(',', $value));
    }

    public function isOpen(): bool
    {
        return $this->status === 'pending' && $this->expires_at->isFuture();
    }

    /** @return BelongsTo<User, $this> */
    public function target(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_id');
    }

    /** @return BelongsTo<MunicipalityDelivery, $this> */
    public function delivery(): BelongsTo
    {
        return $this->belongsTo(MunicipalityDelivery::class, 'municipality_delivery_id');
    }
}
