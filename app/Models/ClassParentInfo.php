<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Elterninfo einer Klasse (#291, Paket L5, Auflagen 1110, 1120–1122): Betreff und Einleitung der Einladung (Freitext
 * der KLP, verschlüsselt) und Freigabe der provisorischen Zuteilung für die Eltern (F1). Nur über
 * App\Transition\Parents\Info\ClassParentInfos.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_round_id
 * @property string $transition_class_id
 * @property string|null $subject
 * @property string|null $intro
 * @property Carbon|null $provisional_released_at
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ClassParentInfo extends Model
{
    use BelongsToOrganization, HasUuids, OptimisticLocking, RecordsDataChanges;

    /** @var list<string> Alle Änderungen nur über den Dienst (forceFill) */
    protected $fillable = [];

    /** @var list<string> Freitext nie in Ausgaben des Modells */
    protected $hidden = ['subject', 'intro'];

    /** @var array<string, mixed> */
    protected $attributes = ['lock_version' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'subject' => 'encrypted',
            'intro' => 'encrypted',
            'provisional_released_at' => 'datetime',
            'lock_version' => 'integer',
        ];
    }
}
