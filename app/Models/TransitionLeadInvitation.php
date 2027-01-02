<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Einladung der Leitung einer abgebenden Schulgemeinde an EduKSX-Ident (#510 Paket 6, UT6). Die Adresse ist verschlüsselt und steht nie im
 * Protokoll; endet mit der Übernahme, sonst nach 14 Tagen.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $state
 * @property string|null $transition_claim_id
 * @property Carbon|null $mail_sent_at letzte Mail mit Code übergeben
 * @property int $codes_sent höchstens drei (UT16)
 * @property string|null $verified_by_id Prüfkennzeichen über den zweiten Kanal abgeglichen
 * @property Carbon|null $verified_at
 * @property string|null $handover_nonce Einmalwert, nur während der Übergabe
 * @property Carbon|null $handover_ends_at
 * @property Carbon $expires_at
 * @property bool $anchored mit der Organisation der Gemeinde übergeben (#1045)
 * @property string $transition_scope_municipality_id
 * @property string $email
 * @property string|null $invited_by_id
 * @property string|null $replaces_user_id bisheriges Konto dieser Person, nur während der Übergabe (Auflage 1545)
 * @property Carbon $created_at
 * @property-read TransitionClaim|null $claim
 * @property-read TransitionScopeMunicipality $municipality
 */
class TransitionLeadInvitation extends Model
{
    use BelongsToOrganization, HasUuids;

    public const PURSUED = 'pursued';

    public const HANDED_OVER = 'handed_over';

    /** @var list<string> */
    protected $guarded = ['*'];

    /** @var list<string> */
    protected $hidden = ['email'];

    /** @var array<string, mixed> */
    protected $attributes = ['codes_sent' => 0, 'anchored' => false];

    /** @return BelongsTo<TransitionClaim, $this> */
    public function claim(): BelongsTo
    {
        return $this->belongsTo(TransitionClaim::class, 'transition_claim_id');
    }

    /** @return BelongsTo<TransitionScopeMunicipality, $this> */
    public function municipality(): BelongsTo
    {
        return $this->belongsTo(TransitionScopeMunicipality::class, 'transition_scope_municipality_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['codes_sent' => 'integer', 'anchored' => 'boolean', 'mail_sent_at' => 'datetime', 'verified_at' => 'datetime', 'handover_ends_at' => 'datetime', 'expires_at' => 'datetime', 'email' => 'encrypted'];
    }
}
