<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Provisorische Zuteilung der Klassenlehrperson vor dem Gespräch (#288, Paket L2, Auflagen 1100–1105): Abteilung und
 * Stufen je Niveaufach als Vorschlag. Keine Rechtswirkung, nie bei der Verwaltung, in Export, Statistik, PDF oder
 * Escola; gelöscht mit dem gespeicherten ZE1 (App\Transition\Provisional\ProvisionalPlacements).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_round_id
 * @property string $transition_student_id
 * @property string|null $division
 * @property array<string, string>|null $levels
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read TransitionStudent $student
 */
class ProvisionalPlacement extends Model
{
    use BelongsToOrganization, HasUuids, OptimisticLocking, RecordsDataChanges;

    /** @var list<string> Alle Änderungen nur über den Dienst (forceFill) */
    protected $fillable = [];

    /** @var list<string> Vorschlag nie in Ausgaben des Modells */
    protected $hidden = ['division', 'levels'];

    /** @var array<string, mixed> */
    protected $attributes = ['lock_version' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'division' => 'encrypted',
            'levels' => 'encrypted:array',
            'lock_version' => 'integer',
        ];
    }

    /** @return BelongsTo<TransitionStudent, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(TransitionStudent::class, 'transition_student_id');
    }
}
