<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Vorschlag einer Leitung, einer Lehrperson ihrer Gemeinde den Zugang über EduKSX-Ident zu geben (#510 Paket 6, UT6). Nur Verweise, ohne
 * Änderungshistorie (Auflage 1541); endet mit dem Entscheid, sonst nach 14 Tagen.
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
 * @property Carbon|null $proposed_again_at schon entschieden, von der Leitung erneut vorgeschlagen
 * @property string $transition_scope_class_id
 * @property string $transition_class_id
 * @property string $transition_teacher_id
 * @property string $transition_lead_binding_id
 * @property Carbon $created_at
 * @property-read TransitionClass $transitionClass
 * @property-read TransitionTeacher $teacher
 * @property-read TransitionClaim|null $claim
 * @property-read TransitionLeadBinding $lead
 */
class TransitionAssignmentProposal extends Model
{
    use BelongsToOrganization, HasUuids;

    public const NEW = 'new';

    public const PURSUED = 'pursued';

    public const HANDED_OVER = 'handed_over';

    /** @var list<string> */
    protected $guarded = ['*'];

    /** @var array<string, mixed> */
    protected $attributes = ['codes_sent' => 0, 'anchored' => false];

    /** @return BelongsTo<TransitionClass, $this> */
    public function transitionClass(): BelongsTo
    {
        return $this->belongsTo(TransitionClass::class, 'transition_class_id');
    }

    /** @return BelongsTo<TransitionClaim, $this> */
    public function claim(): BelongsTo
    {
        return $this->belongsTo(TransitionClaim::class, 'transition_claim_id');
    }

    /** @return BelongsTo<TransitionTeacher, $this> */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(TransitionTeacher::class, 'transition_teacher_id');
    }

    /** @return BelongsTo<TransitionLeadBinding, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(TransitionLeadBinding::class, 'transition_lead_binding_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['codes_sent' => 'integer', 'anchored' => 'boolean', 'mail_sent_at' => 'datetime', 'proposed_again_at' => 'datetime', 'verified_at' => 'datetime', 'handover_ends_at' => 'datetime', 'expires_at' => 'datetime'];
    }
}
