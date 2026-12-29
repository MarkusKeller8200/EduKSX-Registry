<?php

namespace App\Models;

use App\Casts\SpecialDetailsEncrypted;
use App\Models\Concerns\BelongsToOrganization;
use App\Transition\Bista;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Weitere Angaben zum Kind aus der Gemeindeliste (#159 Teil B, Übernahme in Escola), 1:1 zum Kind. Blöcke mit fester
 * Schlüsselliste (ImportFields::stored()): personal und schooling mit dem App-Schlüssel, special (K5) und isr mit dem
 * eigenen Schlüssel REGISTRY_SPECIAL_DETAILS_KEY. gender (male/female/diverse) und isr (yes/no) einzeln für die BISTA-Prüfung.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_student_id
 * @property string|null $gender
 * @property string|null $isr
 * @property array<string, string>|null $personal
 * @property array<string, string>|null $schooling
 * @property array<string, string>|null $special
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read TransitionStudent $student
 */
class TransitionStudentDetail extends Model
{
    use BelongsToOrganization, HasUuids, OptimisticLocking, RecordsDataChanges;

    /** @var list<string> */
    protected $fillable = ['transition_student_id', 'gender', 'isr', 'personal', 'schooling', 'special'];

    /** @var list<string> besondere Angaben nie in Ausgaben des Modells */
    protected $hidden = ['isr', 'special'];

    /** @var array<string, mixed> */
    protected $attributes = ['lock_version' => 0];

    protected static function booted(): void
    {
        // BISTA-Ampel des Kindes (Geschlecht, ISR) bei jedem Schreiben neu (#159 Teil B, Variante A)
        static::saved(fn (TransitionStudentDetail $detail) => Bista::refresh($detail->transition_student_id));
        static::deleted(fn (TransitionStudentDetail $detail) => Bista::refresh($detail->transition_student_id));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'gender' => 'encrypted',
            'isr' => SpecialDetailsEncrypted::class,
            'personal' => 'encrypted:array',
            'schooling' => 'encrypted:array',
            'special' => SpecialDetailsEncrypted::class.':array',
            'lock_version' => 'integer',
        ];
    }

    /** @return BelongsTo<TransitionStudent, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(TransitionStudent::class, 'transition_student_id');
    }
}
