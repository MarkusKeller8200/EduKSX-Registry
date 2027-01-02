<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Angaben der Schule zum Betriebsvertrag (#1061, AD122), höchstens ein Datensatz je Organisation. Felder und Regeln in
 * `App\Documents\OperatingContractFields`; Personen in `OperatingContractPerson`.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $providers wer die technischen Dienstleister beauftragt: `school` oder `company`
 * @property array<string, string>|null $details verschlüsselt
 * @property Carbon|null $ends_on Ende des Vertrags; 30 Tage danach löscht der Lösch-Job die Personen
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class OperatingContract extends Model
{
    use BelongsToOrganization, HasUuids, OptimisticLocking, RecordsDataChanges;

    /** Die Schule schliesst die Verträge mit den technischen Dienstleistern selbst ab. */
    public const SCHOOL = 'school';

    /** Die Firma zieht sie als Unterauftragnehmer bei. */
    public const COMPANY = 'company';

    /** @var list<string> */
    protected $fillable = ['providers', 'details', 'ends_on'];

    /** @var list<string> */
    protected $hidden = ['details'];

    /** @var array<string, mixed> */
    protected $attributes = ['providers' => self::SCHOOL, 'lock_version' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['details' => 'encrypted:array', 'ends_on' => 'date', 'lock_version' => 'integer'];
    }
}
