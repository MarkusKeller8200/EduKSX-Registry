<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Eingabe einer Person ohne Brief, die erst nach der Bestätigung durch die Schule gilt (#1046, RO21 c). Ohne Historie: Was gilt,
 * steht erst nach der Bestätigung in der eigentlichen Tabelle. Nur über App\Transition\Parents\Pending\PendingSubmissions.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_round_id
 * @property string $transition_student_id
 * @property string $parent_access_id
 * @property string $kind
 * @property string $subject Art des Gesuchs, Bereich der Angaben oder leer
 * @property array<string, mixed> $payload
 * @property Carbon $received_at
 * @property-read TransitionStudent $student
 * @property-read ParentAccess $access
 */
class ParentPendingSubmission extends Model
{
    use BelongsToOrganization, HasUuids;

    public const WISH = 'wish';

    public const WISH_WITHDRAWAL = 'wish_withdrawal';

    public const RESPONSE = 'response';

    public const WAIVER = 'waiver';

    public const WAIVER_WITHDRAWAL = 'waiver_withdrawal';

    public const DETAILS_CONFIRMED = 'details_confirmed';

    public const IMAGES_YES = 'images_yes';

    public const SHARE = 'share';

    /** @var list<string> */
    protected $fillable = [];

    /** @var list<string> Inhalt nie in Ausgaben des Modells */
    protected $hidden = ['payload'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['payload' => 'encrypted:array', 'received_at' => 'datetime'];
    }

    /** @return BelongsTo<TransitionStudent, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(TransitionStudent::class, 'transition_student_id');
    }

    /** @return BelongsTo<ParentAccess, $this> */
    public function access(): BelongsTo
    {
        return $this->belongsTo(ParentAccess::class, 'parent_access_id');
    }
}
