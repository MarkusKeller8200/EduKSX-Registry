<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Transition\RoundStatus;
use Database\Factories\TransitionRoundFactory;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Einschulung je Schuljahr, z. B. «Einschulung SJ 27/28» (Story B1). Alle Übertrittsdaten hängen an der Einschulung und werden mit ihr gelöscht.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $name
 * @property int $school_year_start
 * @property Carbon $submission_due_on
 * @property Carbon|null $second_submission_due_on
 * @property Carbon $links_valid_until_on
 * @property Carbon|null $placement_requests_due_on
 * @property RoundStatus $status
 * @property Carbon|null $closed_at
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
class TransitionRound extends Model
{
    /** @use HasFactory<TransitionRoundFactory> */
    use BelongsToOrganization, HasFactory, HasUuids, OptimisticLocking, RecordsDataChanges, SoftDeletes;

    /** @var list<string> */
    protected $fillable = ['name', 'school_year_start', 'submission_due_on', 'second_submission_due_on', 'links_valid_until_on', 'placement_requests_due_on', 'status'];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'draft', 'lock_version' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'school_year_start' => 'integer',
            'submission_due_on' => 'date',
            'second_submission_due_on' => 'date',
            'links_valid_until_on' => 'date',
            'placement_requests_due_on' => 'date',
            'status' => RoundStatus::class,
            'closed_at' => 'datetime',
            'lock_version' => 'integer',
        ];
    }

    /** Bezeichnung, wenn keine eingegeben wird, z. B. «Einschulung SJ 27/28» für Beginn 2027. */
    public static function defaultName(int $schoolYearStart): string
    {
        return sprintf('Einschulung SJ %02d/%02d', $schoolYearStart % 100, ($schoolYearStart + 1) % 100);
    }

    /** Schuljahr in der Schreibweise der Schule, z. B. «2027/28». */
    public function schoolYearLabel(): string
    {
        return $this->school_year_start.'/'.str_pad((string) (($this->school_year_start + 1) % 100), 2, '0', STR_PAD_LEFT);
    }

    /** @return HasMany<TransitionClass, $this> */
    public function classes(): HasMany
    {
        return $this->hasMany(TransitionClass::class);
    }

    /** @return HasMany<TransitionTeacher, $this> */
    public function teachers(): HasMany
    {
        return $this->hasMany(TransitionTeacher::class);
    }

    /** @return HasMany<TransitionStudent, $this> */
    public function students(): HasMany
    {
        return $this->hasMany(TransitionStudent::class);
    }

    /** @return HasMany<ImportRun, $this> */
    public function importRuns(): HasMany
    {
        return $this->hasMany(ImportRun::class);
    }
}
