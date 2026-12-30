<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Eintrag einer Eildatei (#969), unverändert wie signiert.
 *
 * @property string $id
 * @property string $standard_package_id
 * @property string $item_key
 * @property string $content
 */
class StandardPackageItem extends Model
{
    use HasUuids;

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['item_key', 'content'];
}
