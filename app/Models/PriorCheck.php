<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Support\Organization;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Vorabkontrolle der Schule (#1070, AD123), ein Datensatz je Organisation: Angaben für das Dokument (`App\Documents\PriorCheckFields`) und
 * der Tag, an dem die Vorbereitung begann (`App\Approvals\RealDataGate`). Keine Namen vorgesehen.
 *
 * @property string $id
 * @property string $organization_id
 * @property array<string, string>|null $details verschlüsselt; null = noch nichts gespeichert
 * @property Carbon $preparation_started_on
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class PriorCheck extends Model
{
    use BelongsToOrganization, HasUuids, OptimisticLocking, RecordsDataChanges;

    /** @var list<string> */
    protected $fillable = ['details'];

    /** @var list<string> */
    protected $hidden = ['details'];

    /** @var array<string, mixed> */
    protected $attributes = ['lock_version' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['details' => 'encrypted:array', 'preparation_started_on' => 'date', 'lock_version' => 'integer'];
    }

    /** Der Datensatz der Schule; der erste Aufruf legt ihn an und startet damit die Vorbereitung. */
    public static function current(): self
    {
        $found = self::query()->first();
        if ($found !== null) {
            return $found;
        }
        // zwei gleichzeitige Aufrufe: der zweite Eintrag fällt weg
        self::query()->insertOrIgnore([
            'id' => (new self)->newUniqueId(), 'organization_id' => Organization::id(), 'preparation_started_on' => now('Europe/Zurich')->toDateString(),
            'lock_version' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return self::query()->firstOrFail();
    }
}
