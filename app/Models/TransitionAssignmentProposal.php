<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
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
 * @property Carbon|null $proposed_again_at schon entschieden, von der Leitung erneut vorgeschlagen
 * @property string $transition_scope_class_id
 * @property string $transition_class_id
 * @property string $transition_teacher_id
 * @property string $transition_lead_binding_id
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
    protected $attributes = ['codes_sent' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['codes_sent' => 'integer', 'mail_sent_at' => 'datetime', 'proposed_again_at' => 'datetime', 'verified_at' => 'datetime', 'handover_ends_at' => 'datetime', 'expires_at' => 'datetime'];
    }
}
