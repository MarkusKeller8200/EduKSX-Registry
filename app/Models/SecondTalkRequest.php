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
 * Anfrage der Klassenlehrperson für ein Zweitgespräch (#229, Kontrollpunkte 22 und 23, Auflagen 715–722): eine je Kind
 * mit ZE1 «nicht einverstanden», mit freiwilliger kurzer Nachricht (verschlüsselt). Nur über App\Transition\Process\SecondTalkRequests.
 * Gelöscht mit dem Kind bzw. sofort bei «nicht eintretend».
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_round_id
 * @property string $transition_student_id
 * @property string|null $message verschlüsselt; null = automatische Anfrage ohne Nachricht (#703)
 * @property Carbon $requested_at
 * @property Carbon|null $notified_at Mitteilung an Schulleitung bzw. Verwaltung in die Warteschlange gestellt
 * @property Carbon|null $done_at «erledigt»
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read TransitionStudent $student
 */
class SecondTalkRequest extends Model
{
    use BelongsToOrganization, HasUuids, OptimisticLocking, RecordsDataChanges;

    /** @var list<string> */
    protected $fillable = [];

    /** @var array<string, mixed> */
    protected $attributes = ['lock_version' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'message' => 'encrypted',
            'requested_at' => 'datetime',
            'notified_at' => 'datetime',
            'done_at' => 'datetime',
            'lock_version' => 'integer',
        ];
    }

    /** @return BelongsTo<TransitionStudent, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(TransitionStudent::class, 'transition_student_id');
    }
}
