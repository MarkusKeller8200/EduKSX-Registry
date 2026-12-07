<?php

namespace App\Models;

use App\Casts\SpecialNeedsEncrypted;
use App\Models\Concerns\BelongsToOrganization;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Sonderpädagogische Massnahme in der Schullaufbahn (#83, Konzept registry §1: gehört in registry, verschlüsselt):
 * Art (App\Transition\MeasureType), Beschreibung, Zeitraum. Alle Werte mit dem eigenen Schlüssel
 * REGISTRY_SPECIAL_NEEDS_KEY verschlüsselt, auch die Daten (keine Klartext-Flags). Lesen nur mit career_measures.read
 * (school_head, special_needs; nie admin, U15) und Leseprotokoll (App\Career\MeasureReadLog). Nicht in Outbox, Export,
 * Suche oder Statistik. Historie nur «changed» (Datenklasse S, Auflage 215).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $learner_id
 * @property string $measure_type
 * @property string|null $detail
 * @property string $starts_on Y-m-d (verschlüsselt)
 * @property string|null $ends_on Y-m-d (verschlüsselt)
 * @property string|null $recorded_by_id
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class CareerMeasure extends Model
{
    use BelongsToOrganization, HasUuids, OptimisticLocking, RecordsDataChanges;

    /** @var list<string> */
    protected $fillable = ['learner_id', 'measure_type', 'detail', 'starts_on', 'ends_on', 'recorded_by_id'];

    /** @var array<string, mixed> */
    protected $attributes = ['lock_version' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'measure_type' => SpecialNeedsEncrypted::class,
            'detail' => SpecialNeedsEncrypted::class,
            'starts_on' => SpecialNeedsEncrypted::class,
            'ends_on' => SpecialNeedsEncrypted::class,
            'lock_version' => 'integer',
        ];
    }

    /** @return BelongsTo<Learner, $this> */
    public function learner(): BelongsTo
    {
        return $this->belongsTo(Learner::class);
    }
}
