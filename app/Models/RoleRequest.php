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
 * Antrag auf eine Rolle mit erweiterten Rechten (admin, school_head, special_needs, secretariat; User::ESCALATING_ROLES) nach dem
 * Vier-Augen-Prinzip (#43, KONZEPT-ADMIN AD6, U32, Auflagen 84, 85): Antrag mit Auftragsreferenz, Bestätigung durch
 * eine andere berechtigte Person, Verfall nach 7 Tagen, Löschung 1 Jahr nach Entscheid.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $target_user_id
 * @property string $requested_role
 * @property string $previous_role
 * @property string $mandate_reference
 * @property string|null $requested_by_id
 * @property string $status pending, approved, rejected, expired
 * @property string|null $decided_by_id
 * @property Carbon|null $decided_at
 * @property Carbon $expires_at
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $target
 * @property-read User|null $requester
 */
class RoleRequest extends Model
{
    use BelongsToOrganization, HasUuids, OptimisticLocking, RecordsDataChanges;

    public const VALID_DAYS = 7;

    /** Auftragsreferenz: Geschäfts- oder Beschlussnummer, keine Namen (Auflage 84). */
    public const REFERENCE_PATTERN = '/^[A-Za-z0-9.\/\- ]{1,50}$/';

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'pending', 'lock_version' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'decided_at' => 'datetime',
            'expires_at' => 'datetime',
            'lock_version' => 'integer',
        ];
    }

    /** Offen und noch nicht verfallen. */
    public function isOpen(): bool
    {
        return $this->status === 'pending' && $this->expires_at->isFuture();
    }

    /** @return BelongsTo<User, $this> */
    public function target(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_id');
    }
}
