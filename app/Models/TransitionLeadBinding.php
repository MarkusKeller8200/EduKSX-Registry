<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Zugang der Leitung einer abgebenden Schulgemeinde über EduKSX-Ident, nur in einem Übertritt (#510 Paket 6, UT6).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $assignment_id Kennung der Zuweisung in EduKSX-Ident
 * @property string|null $user_id ab der ersten Anmeldung
 * @property Carbon $created_at
 * @property Carbon $ends_on
 * @property bool $anchored mit der Organisation der Gemeinde übergeben (#1045)
 * @property Carbon|null $renewal_reminded_at
 * @property Carbon|null $held_at nach dem Zurückspielen einer Sicherung, bis zur einzelnen Bestätigung
 * @property string $transition_scope_municipality_id
 * @property-read TransitionScopeMunicipality|null $municipality
 * @property-read User|null $user
 */
class TransitionLeadBinding extends Model
{
    use BelongsToOrganization, HasUuids;

    /** @var list<string> */
    protected $guarded = ['*'];

    /** @var array<string, mixed> */
    protected $attributes = ['anchored' => false];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['ends_on' => 'date', 'anchored' => 'boolean', 'renewal_reminded_at' => 'datetime', 'held_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<TransitionScopeMunicipality, $this> */
    public function municipality(): BelongsTo
    {
        return $this->belongsTo(TransitionScopeMunicipality::class, 'transition_scope_municipality_id');
    }
}
