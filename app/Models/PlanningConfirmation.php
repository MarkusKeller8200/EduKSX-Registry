<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use EduKSX\Core\Data\RecordsDataChanges;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Bestätigung eines Punktes der Planung (#571): wer, wann und Prüfwert über die bestätigten Angaben.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_round_id
 * @property string $point
 * @property string|null $confirmed_by_id
 * @property Carbon $confirmed_at
 * @property string $fingerprint
 */
class PlanningConfirmation extends Model
{
    use BelongsToOrganization, HasUuids, RecordsDataChanges;

    protected $table = 'transition_planning_confirmations';

    /** @var list<string> */
    protected $fillable = ['transition_round_id', 'point', 'confirmed_by_id', 'confirmed_at', 'fingerprint'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['confirmed_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by_id');
    }
}
