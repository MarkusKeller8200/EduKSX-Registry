<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use EduKSX\Core\Data\RecordsDataChanges;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Einladung einer zweiten erziehungsberechtigten Person (#846, U122): Eingaben der einladenden Person, Link und Code nur, solange die
 * Einladung offen ist. Alle Änderungen über App\Transition\Parents\Second\PersonInvitations.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_round_id
 * @property string $transition_student_id
 * @property string $parent_access_id wer eingeladen hat
 * @property string $status open, submitted, withdrawn, expired
 * @property array{first_name: string, last_name: string, email: string}|null $person
 * @property string|null $token_hash
 * @property string|null $code
 * @property int $failed_attempts
 * @property int $code_mails wie oft der Code per E-Mail an die einladende Person ging
 * @property Carbon $expires_at
 * @property Carbon|null $closed_at
 * @property Carbon|null $created_at
 * @property-read ParentAccess $access
 * @property-read TransitionStudent $student
 */
class ParentPersonInvitation extends Model
{
    use BelongsToOrganization, HasUuids, RecordsDataChanges;

    public const OPEN = 'open';

    public const SUBMITTED = 'submitted';

    public const WITHDRAWN = 'withdrawn';

    public const EXPIRED = 'expired';

    /** @var list<string> Alle Änderungen nur über den Dienst (forceFill) */
    protected $fillable = [];

    /** @var list<string> nie in Ausgaben des Modells */
    protected $hidden = ['person', 'token_hash', 'code'];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => self::OPEN, 'failed_attempts' => 0, 'code_mails' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'person' => 'encrypted:array',
            'code' => 'encrypted',
            'failed_attempts' => 'integer',
            'code_mails' => 'integer',
            'expires_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<ParentAccess, $this> */
    public function access(): BelongsTo
    {
        return $this->belongsTo(ParentAccess::class, 'parent_access_id');
    }

    /** @return BelongsTo<TransitionStudent, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(TransitionStudent::class, 'transition_student_id');
    }
}
