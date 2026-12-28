<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Transition\Process\WishKind;
use Database\Factories\PlacementWishFactory;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Zuteilungswunsch der Eltern (#115, Schritt 10; mit Auswahl #204, Z9, U46): Art (App\Transition\Process\WishKind) mit
 * Sek-Schulhaus, Kind derselben Einschulung oder Name einer Sek-Lehrperson; bisherige Wünsche mit Freitext (content).
 * Eingegangen am, Ergebnis (WishOutcome) mit Grund. Freitext, Lehrperson und Grund verschlüsselt (Auflage 265).
 * Erfassen durch die Verwaltung Sek (placement_wishes.write, source «school») oder die Klassenlehrperson im Gespräch
 * (source «class_teacher», nur eigene Klasse, Auflage 641), durch die Eltern im Elternzugang (source «parent») oder aus einer
 * E-Mail (source «email», #746). «Nicht mit Kind» nur mit placement_decisions.read_sensitive
 * (Auflage 642). Gelöscht mit dem Kind, mit dem genannten Kind und sofort bei «nicht eintretend» beider (Auflagen 267,
 * 644).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_student_id
 * @property string $transition_round_id
 * @property string $kind
 * @property string|null $content verschlüsselt; nur bisherige Freitext-Wünsche
 * @property string|null $secondary_school_house_id
 * @property string|null $target_student_id Kind derselben Einschulung (mit / nicht mit)
 * @property string|null $teacher_name verschlüsselt, Name der Sek-Lehrperson
 * @property string|null $named_person verschlüsselt; Name des Kindes aus dem Elternzugang bis zur Zuordnung (#746)
 * @property string|null $reason_code App\Transition\Process\WishReason
 * @property string|null $reason_note verschlüsselt; kurzer Hinweis der Eltern zum Grund (#746), Anzeige nur mit read_sensitive
 * @property string $source school | class_teacher | parent | email
 * @property string|null $submitted_by_guardian_id Person, die das Gesuch im Elternzugang gestellt hat
 * @property Carbon|null $received_on
 * @property string $outcome
 * @property string|null $outcome_reason verschlüsselt
 * @property string|null $created_by_id
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read TransitionStudent $student
 * @property-read TransitionStudent|null $target
 * @property-read SecondarySchoolHouse|null $house
 */
class PlacementWish extends Model
{
    /** @use HasFactory<PlacementWishFactory> */
    use BelongsToOrganization, HasFactory, HasUuids, OptimisticLocking, RecordsDataChanges;

    /** Höchstlänge von Wunsch und Grund (Auflage 265) */
    public const MAX_LENGTH = 500;

    /** Höchstlänge des Namens der Lehrperson (#204, Entscheid D5) */
    public const MAX_TEACHER_NAME = 100;

    /** Höchstlänge des Hinweises der Eltern zum Grund (#746) */
    public const MAX_NOTE = 300;

    public const SOURCE_SCHOOL = 'school';

    public const SOURCE_CLASS_TEACHER = 'class_teacher';

    public const SOURCE_PARENT = 'parent';

    public const SOURCE_EMAIL = 'email';

    public const SOURCES = [
        self::SOURCE_SCHOOL => 'Verwaltung',
        self::SOURCE_CLASS_TEACHER => 'Klassenlehrperson',
        self::SOURCE_PARENT => 'Elternzugang',
        self::SOURCE_EMAIL => 'E-Mail an die Verwaltung',
    ];

    /** @var list<string> */
    protected $fillable = ['transition_student_id', 'kind', 'content', 'received_on'];

    /** @var array<string, mixed> */
    protected $attributes = ['outcome' => 'open', 'lock_version' => 0, 'source' => self::SOURCE_SCHOOL];

    protected static function booted(): void
    {
        // Einschulung aus dem Kind (zusammengesetzte Fremdschlüssel: Wunschziel aus derselben Einschulung)
        static::saving(function (PlacementWish $wish): void {
            if ($wish->getAttribute('transition_round_id') === null || $wish->isDirty('transition_student_id')) {
                $wish->transition_round_id = (string) TransitionStudent::query()->whereKey($wish->transition_student_id)->value('transition_round_id');
            }
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'content' => 'encrypted',
            'teacher_name' => 'encrypted',
            'named_person' => 'encrypted',
            'reason_note' => 'encrypted',
            'received_on' => 'date',
            'outcome_reason' => 'encrypted',
            'lock_version' => 'integer',
        ];
    }

    /** @return BelongsTo<TransitionStudent, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(TransitionStudent::class, 'transition_student_id');
    }

    /** @return BelongsTo<TransitionStudent, $this> */
    public function target(): BelongsTo
    {
        return $this->belongsTo(TransitionStudent::class, 'target_student_id');
    }

    /** @return BelongsTo<SecondarySchoolHouse, $this> */
    public function house(): BelongsTo
    {
        return $this->belongsTo(SecondarySchoolHouse::class, 'secondary_school_house_id');
    }

    /** Kind nur als Name der Eltern, noch nicht zugeordnet (#746). */
    public function isUnassigned(): bool
    {
        return $this->named_person !== null;
    }

    /** Negativer Wunsch («nicht mit Kind», Auflage 642). */
    public function isNegative(): bool
    {
        return WishKind::tryFrom($this->kind)?->isNegative() ?? false;
    }

    /**
     * Ohne placement_decisions.read_sensitive keine negativen Wünsche (Auflage 642).
     *
     * @param  Builder<PlacementWish>  $query
     */
    public function scopeVisibleTo(Builder $query, bool $sensitive): void
    {
        if (! $sensitive) {
            $query->where('placement_wishes.kind', '<>', WishKind::NotWithStudent->value);
        }
    }
}
