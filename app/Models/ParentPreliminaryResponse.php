<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Vorinformation einer erziehungsberechtigten Person vor dem Gespräch (#228, Paket E5, Auflage 743): «einverstanden»
 * oder «im Gespräch besprechen». Keine Rechtswirkung, nie in Druck, Export, PDF oder Escola; gelöscht mit dem erfassten
 * ZE1 (App\Transition\Parents\Preinfo\ParentPreinformation).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_round_id
 * @property string $transition_student_id
 * @property string $parent_access_id
 * @property string $response agreed, discuss
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read TransitionStudent $student
 * @property-read ParentAccess $access
 */
class ParentPreliminaryResponse extends Model
{
    use BelongsToOrganization, HasUuids, OptimisticLocking, RecordsDataChanges;

    public const AGREED = 'agreed';

    public const DISCUSS = 'discuss';

    /** @var list<string> Alle Änderungen nur über den Dienst (forceFill) */
    protected $fillable = [];

    /** @var list<string> Antwort nie in Ausgaben des Modells */
    protected $hidden = ['response'];

    /** @var array<string, mixed> */
    protected $attributes = ['lock_version' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'response' => 'encrypted',
            'lock_version' => 'integer',
        ];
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
