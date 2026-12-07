<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use EduKSX\Core\Data\RecordsDataChanges;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Unterzeichnende Person eines Auftrags (#16), ohne E-Mail und Mobilnummer: Rolle, Verweis auf Lehrperson bzw.
 * erziehungsberechtigte Person, Unterschriftsfeld (Schlüssel aus FormPdf) und Stand bei Deepsign.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $signature_request_id
 * @property string $role teacher|guardian|secondary_teacher|school_head
 * @property string|null $transition_teacher_id
 * @property string|null $transition_guardian_id
 * @property int $signing_order
 * @property string $signature_field
 * @property string|null $provider_signee_ref
 * @property Carbon|null $signed_at
 * @property Carbon|null $declined_at
 * @property-read TransitionTeacher|null $teacher
 * @property-read TransitionGuardian|null $guardian
 */
class SignatureSignee extends Model
{
    use BelongsToOrganization, HasUuids, RecordsDataChanges;

    public const ROLES = ['teacher', 'guardian', 'secondary_teacher', 'school_head'];

    /** @var list<string> */
    protected $fillable = ['signature_request_id', 'role', 'transition_teacher_id', 'transition_guardian_id', 'signing_order', 'signature_field'];

    /** @var array<string, mixed> */
    protected $attributes = ['signing_order' => 1];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'signing_order' => 'integer',
            'signed_at' => 'datetime',
            'declined_at' => 'datetime',
        ];
    }

    public static function roleLabel(string $role): string
    {
        return match ($role) {
            'teacher' => 'Klassenlehrperson',
            'guardian' => 'Erziehungsberechtigte Person',
            'secondary_teacher' => 'Lehrperson Sekundarschule',
            'school_head' => 'Schulleitung Primarschule',
            default => $role,
        };
    }

    /** @return BelongsTo<SignatureRequest, $this> */
    public function request(): BelongsTo
    {
        return $this->belongsTo(SignatureRequest::class, 'signature_request_id');
    }

    /** @return BelongsTo<TransitionTeacher, $this> */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(TransitionTeacher::class, 'transition_teacher_id');
    }

    /** @return BelongsTo<TransitionGuardian, $this> */
    public function guardian(): BelongsTo
    {
        return $this->belongsTo(TransitionGuardian::class, 'transition_guardian_id');
    }
}
