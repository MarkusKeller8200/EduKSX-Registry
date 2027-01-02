<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Transition\Access\GuestAccesses;
use App\Transition\ClassStatus;
use App\Transition\NameKey;
use App\Transition\RoundStatus;
use App\Transition\TransitionScopes;
use Database\Factories\TransitionClassFactory;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * 6. Klasse einer abgebenden Schule in einer Einschulung (Übertrittsdaten, U5).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_round_id
 * @property string $sending_school_id
 * @property string $sending_municipality_id Gemeinde des Schulhauses (gesetzt beim Speichern)
 * @property string|null $name_key normalisierter Name für den Abgleich (App\Transition\NameKey)
 * @property string $name
 * @property ClassStatus $status
 * @property Carbon|null $deadline_extended_until verlängerte Frist der Klasse (H1, #21)
 * @property string|null $platform_id
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read SendingSchool $school
 * @property-read TransitionRound $round
 * @property-read Collection<int, TransitionStudent> $students
 * @property-read Collection<int, TransitionTeacher> $teachers
 */
class TransitionClass extends Model
{
    /** @use HasFactory<TransitionClassFactory> */
    use BelongsToOrganization, HasFactory, HasUuids, OptimisticLocking, RecordsDataChanges;

    /** @var list<string> */
    protected $fillable = ['transition_round_id', 'sending_school_id', 'name', 'status'];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'pending', 'lock_version' => 0];

    protected static function booted(): void
    {
        static::saving(function (TransitionClass $class): void {
            // nur bei geändertem Namen neu: Altbestand mit Kollision behält «key#id» aus der Migration 040100
            if ($class->isDirty('name') || $class->getAttribute('name_key') === null) {
                $class->name_key = NameKey::normalize($class->name);
            }
            if ($class->isDirty('sending_school_id') || $class->getAttribute('sending_municipality_id') === null) {
                $school = SendingSchool::query()->find($class->sending_school_id);
                if ($school instanceof SendingSchool) {
                    $class->sending_municipality_id = $school->sending_municipality_id;
                }
            }
        });
        // Änderungen an einem offenen Übertritt (KONZEPT-IDENT UT4, #510) im Sicherheitsprotokoll, nur mit IDs
        static::created(function (TransitionClass $class): void {
            $class->recordOpenRound('round.class_added');
            TransitionScopes::sync($class->transition_round_id);
        });
        static::deleting(fn (TransitionClass $class) => GuestAccesses::forgetMany(AccessLink::query()->where('transition_class_id', $class->id)->get()));
        static::deleted(function (TransitionClass $class): void {
            $class->recordOpenRound('round.class_removed');
            TransitionScopes::sync($class->transition_round_id, removed: true);
        });
        static::updated(function (TransitionClass $class): void {
            if ($class->wasChanged('sending_municipality_id')) {
                $class->recordOpenRound('round.class_moved', ['previous_municipality_id' => $class->getOriginal('sending_municipality_id')]);
                TransitionScopes::sync($class->transition_round_id);
            }
        });
        // Klasse löschen: Kinder bleiben und kommen auf «ohne Klasse» (#159 Teil B; Fremdschlüssel ohne Cascade)
        static::deleting(function (TransitionClass $class): void {
            TransitionScopes::classDeleting($class);
            TransitionStudent::query()->where('transition_class_id', $class->id)->get()
                ->each(fn (TransitionStudent $student) => $student->forceFill(['transition_class_id' => null])->save());
        });
    }

    /**
     * Erst nach dem Commit: das Ereignis entsteht nur für eine gespeicherte Änderung.
     *
     * @param  array<string, mixed>  $more
     */
    private function recordOpenRound(string $action, array $more = []): void
    {
        $round = TransitionRound::query()->find($this->transition_round_id);
        if ($round === null || $round->status !== RoundStatus::Open) {
            return;
        }
        $details = ['round_id' => $round->id, 'class_id' => $this->id, 'municipality_id' => $this->sending_municipality_id] + $more;
        DB::afterCommit(fn () => SecurityLog::record($action, $round->organization_id, $details));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => ClassStatus::class,
            'deadline_extended_until' => 'date',
            'lock_version' => 'integer',
        ];
    }

    /** @return BelongsTo<TransitionRound, $this> */
    public function round(): BelongsTo
    {
        return $this->belongsTo(TransitionRound::class, 'transition_round_id');
    }

    /** @return BelongsTo<SendingSchool, $this> */
    public function school(): BelongsTo
    {
        return $this->belongsTo(SendingSchool::class, 'sending_school_id');
    }

    /**
     * Klassenlehrpersonen (Stellenteilung möglich) über transition_class_teachers. Nur zum Lesen; Zuordnungen legt
     * man über das Modell TransitionClassTeacher an (UUID und Organisation je Zeile).
     *
     * @return BelongsToMany<TransitionTeacher, $this>
     */
    public function teachers(): BelongsToMany
    {
        return $this->belongsToMany(TransitionTeacher::class, 'transition_class_teachers');
    }

    /** @return HasMany<TransitionStudent, $this> */
    public function students(): HasMany
    {
        return $this->hasMany(TransitionStudent::class);
    }
}
