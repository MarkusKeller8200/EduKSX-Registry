<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Transition\ClassAssignment\HouseForecast;
use App\Transition\NameKey;
use Database\Factories\SecondaryClassFactory;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Geplante 1.-Sek-Klasse einer Einschulung (#31, K1, Entscheid F1). Abteilung optional (F6), angezeigt nur mit
 * placement_decisions.read_sensitive (Auflage 524). Die Bezeichnung soll keine Abteilung enthalten (Auflage 526).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_round_id
 * @property string $secondary_school_house_id
 * @property string $name
 * @property string $name_key
 * @property string|null $division A, B oder C
 * @property string|null $teacher_name vorgesehene Klassenlehrperson (#705), verschlüsselt
 * @property int|null $capacity Plätze (#710), ohne Angabe die geplante Klassengrösse der Abteilung
 * @property int $sort_order
 * @property string|null $platform_id
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read SecondarySchoolHouse $house
 * @property-read TransitionRound $round
 */
class SecondaryClass extends Model
{
    /** @use HasFactory<SecondaryClassFactory> */
    use BelongsToOrganization, HasFactory, HasUuids, OptimisticLocking, RecordsDataChanges;

    public const MAX_NAME = 40;

    public const MAX_TEACHER_NAME = 100;

    public const MAX_CAPACITY = 40;

    /** @var list<string> */
    protected $fillable = ['transition_round_id', 'secondary_school_house_id', 'name', 'division', 'teacher_name', 'capacity', 'sort_order'];

    /** @var array<string, mixed> */
    protected $attributes = ['sort_order' => 0, 'lock_version' => 0];

    protected static function booted(): void
    {
        static::saving(function (SecondaryClass $class): void {
            $class->name = trim($class->name);
            $class->name_key = mb_substr(NameKey::normalize($class->name), 0, self::MAX_NAME);
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'teacher_name' => 'encrypted',
            'capacity' => 'integer',
            'sort_order' => 'integer',
            'lock_version' => 'integer',
        ];
    }

    /**
     * Plätze (#710): eigener Wert, sonst die geplante Klassengrösse der Abteilung bzw. gemischter Klassen (#709); null, wenn
     * beides fehlt.
     *
     * @param  array<string, int>|null  $plannedSizes  transition_rounds.planned_class_sizes
     */
    public function seats(?array $plannedSizes): ?int
    {
        return $this->capacity ?? $plannedSizes[$this->division ?? HouseForecast::MIXED] ?? null;
    }

    /** @param  Builder<SecondaryClass>  $query */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('name')->orderBy('id');
    }

    /** @return BelongsTo<SecondarySchoolHouse, $this> */
    public function house(): BelongsTo
    {
        return $this->belongsTo(SecondarySchoolHouse::class, 'secondary_school_house_id');
    }

    /** @return BelongsTo<TransitionRound, $this> */
    public function round(): BelongsTo
    {
        return $this->belongsTo(TransitionRound::class, 'transition_round_id');
    }

    /** @return HasMany<SecondaryClassAssignment, $this> */
    public function assignments(): HasMany
    {
        return $this->hasMany(SecondaryClassAssignment::class);
    }
}
