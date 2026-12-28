<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Zufällige Kennung einer abgebenden Gemeinde in genau einem Übertritt (KONZEPT-IDENT UT2, #510): Jahre lassen sich nicht verknüpfen.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_scope_id
 * @property string $sending_municipality_id
 * @property Carbon|null $proposed_at erster Vorschlag aus dieser Gemeinde
 * @property string $reference
 * @property-read SendingMunicipality $municipality
 */
class TransitionScopeMunicipality extends Model
{
    use BelongsToOrganization, HasUuids;

    /** @var list<string> */
    protected $guarded = ['*'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['proposed_at' => 'datetime'];
    }

    /** @return BelongsTo<SendingMunicipality, $this> */
    public function municipality(): BelongsTo
    {
        return $this->belongsTo(SendingMunicipality::class, 'sending_municipality_id');
    }
}
