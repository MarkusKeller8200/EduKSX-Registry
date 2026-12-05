<?php

namespace App\Models;

use App\Casts\SpecialNeedsEncrypted;
use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\TransitionMeasureFactory;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Sonderpädagogische Massnahme (Rückseite, K4, U14): alle Werte mit eigenem Schlüssel verschlüsselt. Werte prüfen die
 * Enums MeasureType und Recommendation. Lesen nur mit read_special_needs und Leseprotokoll; Löschung spätestens
 * 31.10. des ersten Sek-Jahres (Vorschlag).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_student_id
 * @property string $measure_type
 * @property string|null $detail
 * @property string|null $started_in
 * @property string|null $provider_name
 * @property string|null $recommendation
 * @property int $lock_version
 */
class TransitionMeasure extends Model
{
    /** @use HasFactory<TransitionMeasureFactory> */
    use BelongsToOrganization, HasFactory, HasUuids, OptimisticLocking, RecordsDataChanges;

    /** @var list<string> */
    protected $fillable = ['transition_student_id', 'measure_type', 'detail', 'started_in', 'provider_name', 'recommendation'];

    /** @var array<string, mixed> */
    protected $attributes = ['lock_version' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'measure_type' => SpecialNeedsEncrypted::class,
            'detail' => SpecialNeedsEncrypted::class,
            'started_in' => SpecialNeedsEncrypted::class,
            'provider_name' => SpecialNeedsEncrypted::class,
            'recommendation' => SpecialNeedsEncrypted::class,
            'lock_version' => 'integer',
        ];
    }

    /** @return BelongsTo<TransitionStudent, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(TransitionStudent::class, 'transition_student_id');
    }
}
