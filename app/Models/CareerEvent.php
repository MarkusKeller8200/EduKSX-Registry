<?php

namespace App\Models;

use App\Career\CareerEventType;
use App\Career\SchoolLevel;
use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\CareerEventFactory;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Ereignis der Schullaufbahn (#32): Eintritt, Übertritt, Promotion, Repetition, Wechsel, Austritt. Abteilung,
 * Anforderungsstufen (#124) und Bemerkung verschlüsselt (B6); lesen nur mit career_events.read_sensitive und
 * Leseprotokoll (App\Career\CareerReadLog).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $learner_id
 * @property CareerEventType $event_type
 * @property Carbon $occurred_on
 * @property int $school_year_start
 * @property SchoolLevel|null $school_level
 * @property int|null $grade
 * @property string|null $division
 * @property array<string, string>|null $levels Anforderungsstufe je Niveaufach aus der Übernahme (#124)
 * @property string|null $origin_school
 * @property string|null $destination_school
 * @property string|null $note
 * @property string|null $recorded_by_id
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class CareerEvent extends Model
{
    /** @use HasFactory<CareerEventFactory> */
    use BelongsToOrganization, HasFactory, HasUuids, OptimisticLocking, RecordsDataChanges;

    /** @var list<string> */
    protected $fillable = [
        'learner_id', 'event_type', 'occurred_on', 'school_year_start', 'school_level', 'grade', 'division', 'levels',
        'origin_school', 'destination_school', 'note', 'recorded_by_id',
    ];

    /** @var array<string, mixed> */
    protected $attributes = ['lock_version' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'event_type' => CareerEventType::class,
            'occurred_on' => 'date',
            'school_year_start' => 'integer',
            'school_level' => SchoolLevel::class,
            'grade' => 'integer',
            'division' => 'encrypted',
            'levels' => 'encrypted:array',
            'note' => 'encrypted',
            'lock_version' => 'integer',
        ];
    }

    /** @return BelongsTo<Learner, $this> */
    public function learner(): BelongsTo
    {
        return $this->belongsTo(Learner::class);
    }

    /** Stufe und Jahrgang kurz, z. B. «Sek 2»; null beim Austritt. */
    public function placementLabel(): ?string
    {
        return $this->school_level !== null && $this->grade !== null ? $this->school_level->short($this->grade) : null;
    }
}
