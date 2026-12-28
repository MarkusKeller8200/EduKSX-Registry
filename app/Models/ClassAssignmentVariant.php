<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Variante der Klasseneinteilung (#757): ein Entwurf ohne Wirkung, bis ihn eine Person übernimmt. Ohne Historie; schreiben nur über
 * App\Transition\ClassAssignment\ClassAssignmentVariants.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_round_id
 * @property string $label A bis E
 * @property string $origin current, empty oder suggestion
 * @property string|null $created_by_id
 * @property int $lock_version steigt mit jeder Änderung eines Platzes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read TransitionRound $round
 */
class ClassAssignmentVariant extends Model
{
    use BelongsToOrganization, HasUuids, OptimisticLocking;

    public const LABELS = ['A', 'B', 'C', 'D', 'E'];

    public const FROM_CURRENT = 'current';

    public const FROM_EMPTY = 'empty';

    public const FROM_SUGGESTION = 'suggestion';

    public const ORIGINS = [self::FROM_CURRENT, self::FROM_EMPTY, self::FROM_SUGGESTION];

    /** @var list<string> */
    protected $fillable = [];

    /** @var array<string, mixed> */
    protected $attributes = ['lock_version' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['lock_version' => 'integer'];
    }

    /** @return BelongsTo<TransitionRound, $this> */
    public function round(): BelongsTo
    {
        return $this->belongsTo(TransitionRound::class, 'transition_round_id');
    }

    /** @return HasMany<ClassAssignmentVariantPlace, $this> */
    public function places(): HasMany
    {
        return $this->hasMany(ClassAssignmentVariantPlace::class);
    }
}
