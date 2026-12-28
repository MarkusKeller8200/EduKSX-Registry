<?php

namespace App\Models;

use App\Career\CareerEventType;
use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\LearnerFactory;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Lernende Person in der Schullaufbahn (#32). Stammdaten führt connect; registry hält nur Name, Vorname und
 * Geburtsdatum zum Erkennen und die Referenz `platform_id` auf die Person in connect.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $family_name
 * @property string $given_name
 * @property Carbon $born_on
 * @property string|null $platform_id
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Learner extends Model
{
    /** @use HasFactory<LearnerFactory> */
    use BelongsToOrganization, HasFactory, HasUuids, OptimisticLocking, RecordsDataChanges;

    /** @var list<string> */
    protected $fillable = ['family_name', 'given_name', 'born_on', 'platform_id'];

    /** @var array<string, mixed> */
    protected $attributes = ['lock_version' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'born_on' => 'date',
            'lock_version' => 'integer',
        ];
    }

    /** @return HasMany<CareerEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(CareerEvent::class);
    }

    /** @return HasMany<CareerClassAssignment, $this> Klassenzuteilungen mit Zeitraum (#31, K8) */
    public function classAssignments(): HasMany
    {
        return $this->hasMany(CareerClassAssignment::class);
    }

    /** @return HasMany<TransitionStudent, $this> verknüpfte Kinder im Übertritt, bis ihre Daten gelöscht sind */
    public function students(): HasMany
    {
        return $this->hasMany(TransitionStudent::class);
    }

    /**
     * Ereignisse in zeitlicher Reihenfolge (Datum, dann Erfassung).
     *
     * @return HasMany<CareerEvent, $this>
     */
    public function timeline(): HasMany
    {
        return $this->events()->orderBy('occurred_on')->orderBy('created_at')->orderBy('id');
    }

    /** Aktiv, solange das letzte Ereignis kein Austritt ist. */
    public static function isActive(?CareerEvent $last): bool
    {
        return $last !== null && $last->event_type !== CareerEventType::Exit;
    }
}
