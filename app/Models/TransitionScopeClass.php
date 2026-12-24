<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Zufällige Kennung einer Klasse in genau einem Übertritt (KONZEPT-IDENT UT2, #510), nie jene der regulären Klasse.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_scope_id
 * @property string $transition_class_id
 * @property string $sending_municipality_id Gemeinde beim Vergeben der Kennung
 * @property string $reference
 */
class TransitionScopeClass extends Model
{
    use BelongsToOrganization, HasUuids;

    /** @var list<string> */
    protected $guarded = ['*'];
}
