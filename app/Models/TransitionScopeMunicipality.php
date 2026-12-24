<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Zufällige Kennung einer abgebenden Gemeinde in genau einem Übertritt (KONZEPT-IDENT UT2, #510): Jahre lassen sich nicht verknüpfen.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_scope_id
 * @property string $sending_municipality_id
 * @property string $reference
 */
class TransitionScopeMunicipality extends Model
{
    use BelongsToOrganization, HasUuids;

    /** @var list<string> */
    protected $guarded = ['*'];
}
