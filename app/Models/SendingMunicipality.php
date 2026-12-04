<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\SendingMunicipalityFactory;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Abgebende Kreisgemeinde (Primarschulgemeinde). Übertrittsdaten bis Connect produktiv ist (U5); keine Mandantin.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $name
 * @property string|null $platform_id
 * @property array<string, string>|null $import_column_map
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class SendingMunicipality extends Model
{
    /** @use HasFactory<SendingMunicipalityFactory> */
    use BelongsToOrganization, HasFactory, HasUuids, OptimisticLocking, RecordsDataChanges;

    /** @var list<string> */
    protected $fillable = ['name', 'platform_id', 'import_column_map'];

    /** @var array<string, mixed> */
    protected $attributes = ['lock_version' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'import_column_map' => 'array',
            'lock_version' => 'integer',
        ];
    }

    /** @return HasMany<SendingSchool, $this> */
    public function schools(): HasMany
    {
        return $this->hasMany(SendingSchool::class);
    }

    /** @return HasMany<ImportRun, $this> */
    public function importRuns(): HasMany
    {
        return $this->hasMany(ImportRun::class);
    }
}
