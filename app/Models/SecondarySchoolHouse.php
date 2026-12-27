<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Transition\NameKey;
use Database\Factories\SecondarySchoolHouseFactory;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Schulhaus der Sekundarschule (#31, K1, Entscheid F1): dauerhaft je Schule, bis connect Schulhäuser liefert (befristete
 * Ausnahme zu KONZEPT-REGISTRY R6). Mit Klassen nicht löschbar, nur archivieren.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $name
 * @property string $name_key normalisierter Name (App\Transition\NameKey), eindeutig je Organisation
 * @property int $sort_order
 * @property string|null $color Schlüssel aus COLORS (#709), ohne Angabe die erste Farbe
 * @property Carbon|null $archived_at
 * @property string|null $platform_id
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class SecondarySchoolHouse extends Model
{
    /** @use HasFactory<SecondarySchoolHouseFactory> */
    use BelongsToOrganization, HasFactory, HasUuids, OptimisticLocking, RecordsDataChanges;

    public const MAX_NAME = 120;

    /** Farben der Schulhäuser (#709); Bezeichnung und Tokens in resources/js/lib/house-colors.ts */
    public const COLORS = ['teal', 'violet', 'amber', 'blue', 'rose'];

    /** @var list<string> */
    protected $fillable = ['name', 'sort_order'];

    /** @var array<string, mixed> */
    protected $attributes = ['sort_order' => 0, 'lock_version' => 0];

    protected static function booted(): void
    {
        static::creating(function (SecondarySchoolHouse $house): void {
            $house->color ??= self::nextColor();
        });
        static::saving(function (SecondarySchoolHouse $house): void {
            $house->name = trim($house->name);
            $house->name_key = mb_substr(NameKey::normalize($house->name), 0, self::MAX_NAME);
        });
    }

    /** Am wenigsten verwendete Farbe; bei Gleichstand die erste der Auswahl. */
    private static function nextColor(): string
    {
        $used = array_count_values(array_filter(self::query()->pluck('color')->all(), 'is_string'));
        $colors = self::COLORS;
        usort($colors, fn (string $a, string $b): int => ($used[$a] ?? 0) <=> ($used[$b] ?? 0));

        return $colors[0];
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'archived_at' => 'datetime',
            'lock_version' => 'integer',
        ];
    }

    /** @param  Builder<SecondarySchoolHouse>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull($query->qualifyColumn('archived_at'));
    }

    /** @param  Builder<SecondarySchoolHouse>  $query */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('name')->orderBy('id');
    }

    /** @return HasMany<SecondarySchoolHouseHead, $this> Schulleitungen (#221) */
    public function heads(): HasMany
    {
        return $this->hasMany(SecondarySchoolHouseHead::class);
    }

    /** @return HasMany<SecondaryClass, $this> */
    public function classes(): HasMany
    {
        return $this->hasMany(SecondaryClass::class);
    }
}
