<?php

namespace App\Models;

use App\Standards\StandardPackages;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Eingespielte Eildatei von EduKSX (#969), höchstens eine. Lesen und Schreiben nur über {@see StandardPackages}, das die
 * Signatur jedes Mal prüft. Gilt wie die Einstellungen für die ganze Installation.
 *
 * @property string $id
 * @property int $version
 * @property string $key_id
 * @property string $manifest
 * @property string $signature
 * @property Carbon $created_at
 */
class StandardPackage extends Model
{
    use HasUuids;

    /** @var list<string> */
    protected $fillable = ['version', 'key_id', 'manifest', 'signature'];

    /** @return HasMany<StandardPackageItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(StandardPackageItem::class);
    }

    protected function casts(): array
    {
        return ['version' => 'integer'];
    }
}
