<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Eine Zahl der Statistik je Schuljahr, die nach der Löschung der Kinder bleibt (#615, App\Statistics\StatisticsArchive).
 * Wird einmal geschrieben und nie geändert.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_round_id
 * @property string $metric
 * @property string|null $value_key Abteilung bzw. «Fach.Stufe»
 * @property string|null $municipality_name
 * @property string|null $school_name
 * @property string|null $class_name ohne Namen der Klassenlehrperson
 * @property int $students_count
 * @property 'shown'|'small'|'secondary'|null $published_as wie die laufende Statistik die Zahl zuletzt zeigte (#616), nur Abteilung und Stufe
 * @property Carbon|null $created_at
 */
class TransitionStatistic extends Model
{
    use BelongsToOrganization, HasUuids;

    /** @var list<string> */
    protected $fillable = ['transition_round_id', 'metric', 'value_key', 'municipality_name', 'school_name', 'class_name', 'students_count', 'published_as'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['students_count' => 'integer'];
    }
}
