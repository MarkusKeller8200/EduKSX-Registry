<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Transition\Legal\LegalBases;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Eigene Fassung der Rechtsgrundlagen (#832, U156). Sie gilt erst mit der Freigabe für eine Einschulung; diese hält eine Kopie fest
 * (RoundLegalBasis), darum bleibt die Fassung hier änderbar und löschbar.
 *
 * @phpstan-import-type Content from LegalBases
 *
 * @property string $id
 * @property string $organization_id
 * @property string $label
 * @property Content $content
 * @property Carbon $checked_on Tag der fachlichen Prüfung
 * @property int $lock_version
 * @property string|null $created_by_id
 * @property string|null $updated_by_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class LegalBasis extends Model
{
    use BelongsToOrganization, HasUuids, OptimisticLocking, RecordsDataChanges;

    /** @var list<string> */
    protected $fillable = ['label', 'content', 'checked_on', 'created_by_id', 'updated_by_id'];

    /** @var array<string, mixed> */
    protected $attributes = ['lock_version' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['content' => 'array', 'checked_on' => 'date', 'lock_version' => 'integer'];
    }
}
