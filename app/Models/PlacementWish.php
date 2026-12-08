<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\PlacementWishFactory;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Ein- oder Umteilungswunsch der Eltern (#115, Schritt 10): Art (App\Transition\Process\WishKind), Wunsch, eingegangen
 * am, Ergebnis (WishOutcome) mit Grund. Wunsch und Grund verschlüsselt (Namen anderer Kinder möglich, Auflage 265).
 * Erfassen mit placement_wishes.write; Ergebnis setzen und Grund lesen nur mit placement_decisions.read_sensitive
 * (Auflage 266). Gelöscht mit dem Kind bzw. sofort bei «nicht eintretend» (Auflage 267).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_student_id
 * @property string $kind
 * @property string $content verschlüsselt
 * @property Carbon|null $received_on
 * @property string $outcome
 * @property string|null $outcome_reason verschlüsselt
 * @property string|null $created_by_id
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read TransitionStudent $student
 */
class PlacementWish extends Model
{
    /** @use HasFactory<PlacementWishFactory> */
    use BelongsToOrganization, HasFactory, HasUuids, OptimisticLocking, RecordsDataChanges;

    /** Höchstlänge von Wunsch und Grund (Auflage 265) */
    public const MAX_LENGTH = 500;

    /** @var list<string> */
    protected $fillable = ['transition_student_id', 'kind', 'content', 'received_on', 'created_by_id'];

    /** @var array<string, mixed> */
    protected $attributes = ['outcome' => 'open', 'lock_version' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'content' => 'encrypted',
            'received_on' => 'date',
            'outcome_reason' => 'encrypted',
            'lock_version' => 'integer',
        ];
    }

    /** @return BelongsTo<TransitionStudent, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(TransitionStudent::class, 'transition_student_id');
    }
}
