<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Letzter Stand der Datenübernahme einer Einschulung je Art (#645): Download einer Datei oder Bestätigung. Nur Zeit und
 * Anzahl, keine Person; geschrieben von App\Transition\Closing\DataTransfers.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_round_id
 * @property string $kind list, cmi, escola, confirmed
 * @property Carbon $recorded_at
 * @property int|null $student_count
 * @property bool|null $with_social_security_number Importdatei mit der AHV-Nummer (#1081)
 */
class TransitionDataTransfer extends Model
{
    use BelongsToOrganization, HasUuids;

    /** @var list<string> */
    protected $fillable = ['transition_round_id', 'kind', 'recorded_at', 'student_count', 'with_social_security_number'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['recorded_at' => 'datetime', 'student_count' => 'integer', 'with_social_security_number' => 'boolean'];
    }
}
