<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Code, den EduKSX-Ident kennen kann (#510 Paket 6, IA13), gespeichert vor dem Aufruf. Ohne Vorschlag und ohne Einladung ist er dort zu
 * löschen; mit `assignment_id` ist eine Zuweisung zu beenden. Der Code selbst steht nie in der Datenbank.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_scope_id
 * @property string $claim_id
 * @property string|null $assignment_id
 * @property bool $end_assignment nach dem Löschen auch beenden, was daraus entstand (Austritt, #1045)
 * @property int $attempts
 * @property Carbon|null $next_attempt_at
 * @property-read TransitionScope|null $scope
 */
class TransitionClaim extends Model
{
    use BelongsToOrganization, HasUuids;

    /** @var list<string> */
    protected $guarded = ['*'];

    /** @var array<string, mixed> */
    protected $attributes = ['attempts' => 0, 'end_assignment' => false];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['attempts' => 'integer', 'end_assignment' => 'boolean', 'next_attempt_at' => 'datetime'];
    }

    /** @return BelongsTo<TransitionScope, $this> */
    public function scope(): BelongsTo
    {
        return $this->belongsTo(TransitionScope::class, 'transition_scope_id');
    }
}
