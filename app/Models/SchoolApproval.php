<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use EduKSX\Core\Data\RecordsDataChanges;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Bestätigung der Schule oder der Schulpflege (#780). Schreiben nur über `App\Approvals\SchoolApprovals`.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $subject
 * @property string|null $scope Wege der digitalen Unterschrift
 * @property string $approved_by Funktion, nie ein Name
 * @property Carbon $approved_on
 * @property string $reference Geschäftsnummer oder Protokoll
 * @property string|null $text_hash SHA-256 des bestätigten Wortlauts
 * @property string|null $recorded_by_id
 * @property Carbon|null $withdrawn_at
 * @property string|null $withdrawn_by_id
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $recordedBy
 */
class SchoolApproval extends Model
{
    use BelongsToOrganization, HasUuids, RecordsDataChanges;

    /** @var list<string> Alle Änderungen nur über den Dienst (forceFill) */
    protected $fillable = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['approved_on' => 'date', 'withdrawn_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_id');
    }
}
