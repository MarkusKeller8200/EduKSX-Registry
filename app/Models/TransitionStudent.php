<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Transition\Access\GuestAccesses;
use App\Transition\Bista;
use App\Transition\ClassAssignment\ClassAssignmentService;
use App\Transition\Delivery\DeliveredState;
use App\Transition\Delivery\DeliveryFields;
use App\Transition\ExitOutcome;
use App\Transition\Parents\AddressRelease;
use App\Transition\Parents\ContactProtection;
use App\Transition\Provisional\ProvisionalPlacements;
use Database\Factories\TransitionStudentFactory;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Kind im Übertritt (Übertrittsdaten bis Connect, U5) mit Personalien nach Formular der Sekundarschule (U12, U13): K1 Name,
 * Vorname, Geburtsdatum, Klasse; K2 Nationalität, Erstsprache, Adresse, Telefon (verschlüsselt, read_personal);
 * K3 AHV-Nummer (verschlüsselt, read_ahv_sensitive). Weitere Felder der Gemeindeliste, auch Geschlecht und K5, in details
 * (#159 Teil B).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_round_id
 * @property string|null $transition_class_id leer = «ohne Klasse» (#159 Teil B, Paket I2)
 * @property string $sending_municipality_id Gemeinde direkt am Kind (passt immer zur Klasse)
 * @property int $bista_missing_mask fehlende BISTA-Pflichtfelder als Bitmaske (App\Transition\Bista), 0 = vollständig
 * @property string|null $import_run_id
 * @property string $family_name
 * @property string $given_name
 * @property Carbon $born_on
 * @property string|null $social_security_number
 * @property string|null $social_security_number_note Nachtrag oder Abweichung, die das Sekretariat prüft (SocialSecurityNumberNotes)
 * @property Carbon|null $social_security_number_noted_at
 * @property string|null $nationality_code
 * @property string|null $first_language_code
 * @property string|null $street_address
 * @property string|null $postal_code
 * @property string|null $locality
 * @property string|null $phone
 * @property Carbon|null $personal_data_reviewed_at
 * @property Carbon|null $personal_data_confirmed_at Blatt «Personaldaten» auf Papier unterschrieben (#1081)
 * @property Carbon|null $schooling_reviewed_at «Schule und Unterricht» von der Klassenlehrperson geprüft (#874)
 * @property string|null $external_ref
 * @property string|null $platform_id
 * @property string|null $learner_id Person der Schullaufbahn nach der Übernahme (#81)
 * @property Carbon|null $career_transferred_at
 * @property Carbon|null $handover_informed_at Eltern wissen, was an die neue Schule geht (#1081)
 * @property Carbon|null $handover_refused_at Nein einer gelöschten Person, ohne wer es war
 * @property Carbon|null $handover_erased_at weitere Angaben gelöscht
 * @property Carbon|null $contact_protected_at «Kontaktangaben geschützt» (#841), ohne Grund
 * @property Carbon|null $not_entering_at tritt nicht in die Sekundarschule ein (#67, U31), ohne Grund
 * @property string|null $exit_outcome Resultat nach dem Abschluss (#324, U66), Wert von ExitOutcome
 * @property Carbon|null $exit_outcome_at
 * @property string|null $exit_outcome_by_id
 * @property list<string>|null $delivery_fields von der Primarverwaltung selbst erfasste Felder (RS9, Auflage 1421), nur Namen
 * @property list<string>|null $delivery_withheld von anderer Seite geleerte Felder (#905, Auflage 2401), nur Namen
 * @property int $lock_version
 * @property int|null $escola_student_id
 * @property Carbon|null $escola_link_confirmed_at
 * @property string|null $escola_link_confirmed_by_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read TransitionClass|null $transitionClass
 * @property-read TransitionRound $round
 * @property-read SendingMunicipality $municipality
 * @property-read TransitionForm|null $form
 * @property-read Collection<int, PlacementDecision> $placementDecisions
 * @property-read Collection<int, TransitionGuardian> $guardians
 * @property-read Collection<int, OnsiteSignature> $onsiteSignatures
 * @property-read Collection<int, TransitionMeasure> $measures
 * @property-read Collection<int, SignatureRequest> $signatureRequests
 * @property-read SecondTalkPlan|null $secondTalkPlan
 * @property-read SecondTalkRequest|null $secondTalkRequest
 * @property-read ConversationAppointment|null $conversationAppointment Termin Zuteilungsgespräch ZE1 (#198)
 * @property-read BoardHearing|null $boardHearing Anhörung vor der Schulpflege (#203)
 * @property-read TransitionStudentDetail|null $details
 * @property-read Collection<int, PlacementWish> $placementWishes
 * @property-read SecondaryClassAssignment|null $classAssignment Klasseneinteilung (#31)
 */
class TransitionStudent extends Model
{
    /** Anzeige für Kinder ohne Klasse */
    public const WITHOUT_CLASS = 'ohne Klasse';

    /** @use HasFactory<TransitionStudentFactory> */
    use BelongsToOrganization, HasFactory, HasUuids, OptimisticLocking, RecordsDataChanges;

    /** @var list<string> */
    protected $fillable = [
        'transition_round_id', 'transition_class_id', 'sending_municipality_id', 'import_run_id', 'family_name', 'given_name', 'born_on',
        'social_security_number', 'nationality_code', 'first_language_code', 'street_address', 'postal_code', 'locality',
        'phone', 'external_ref',
    ];

    /** @var list<string> AHV-Nummer nie in Ausgaben (Auflage 39) */
    protected $hidden = ['social_security_number', 'social_security_number_note', 'social_security_number_noted_at'];

    /** @var array<string, mixed> */
    protected $attributes = ['lock_version' => 0, 'bista_missing_mask' => Bista::ALL];

    protected static function booted(): void
    {
        // auf jedem Löschweg, vor der Kaskade auf die Einteilung
        static::deleting(function (TransitionStudent $student): void {
            ClassAssignmentService::keepHouse($student);
            GuestAccesses::forgetMany(ParentAccess::query()->where('transition_student_id', $student->id)->get());
        });
        static::saving(function (TransitionStudent $student): void {
            // Einschulung und Gemeinde aus der Klasse (der Fremdschlüssel verlangt, dass sie zur Klasse passen)
            if ($student->transition_class_id !== null && ($student->isDirty('transition_class_id') || $student->getAttribute('sending_municipality_id') === null)) {
                $class = TransitionClass::query()->find($student->transition_class_id);
                if ($class instanceof TransitionClass) {
                    $student->transition_round_id ??= $class->transition_round_id;
                    $student->sending_municipality_id = $class->sending_municipality_id;
                }
            }
            // BISTA-Ampel bei jedem Schreiben neu (Variante A)
            $student->bista_missing_mask = Bista::forStudent($student);
            DeliveryFields::track($student);
        });
        // Provisorische Zuteilung der früheren KLP (#288): beim Wechsel der Klasse gelöscht, die neue KLP sieht sie nicht
        static::updated(function (TransitionStudent $student): void {
            if ($student->wasChanged('transition_class_id')) {
                ProvisionalPlacements::forgetStudent($student);
            }
            // neue Adresse, neue Gemeinde oder neuer Schutz: Der Haken «Darf die Adresse des Kindes sehen» gilt nicht mehr (#874, Auflage 2229)
            if ($student->wasChanged(['street_address', 'postal_code', 'locality', 'sending_municipality_id', 'contact_protected_at'])) {
                AddressRelease::forget($student->id);
            }
            if ($student->wasChanged('contact_protected_at') && $student->contact_protected_at !== null) {
                ContactProtection::imposed($student->id);
            }
            // neue Gemeinde: auch die Vermerke der Erziehungsberechtigten gelten nicht mehr (RS9)
            if ($student->wasChanged('sending_municipality_id')) {
                DeliveredState::forgetStudent($student);
                TransitionGuardian::query()->where('transition_student_id', $student->id)->toBase()->update(['delivery_fields' => null, 'delivery_withheld' => null]);
            }
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'born_on' => 'date',
            'social_security_number' => 'encrypted',
            'social_security_number_noted_at' => 'datetime',
            'nationality_code' => 'encrypted',
            'first_language_code' => 'encrypted',
            'street_address' => 'encrypted',
            'postal_code' => 'encrypted',
            'locality' => 'encrypted',
            'phone' => 'encrypted',
            'personal_data_reviewed_at' => 'datetime',
            'personal_data_confirmed_at' => 'datetime',
            'schooling_reviewed_at' => 'datetime',
            'lock_version' => 'integer',
            'escola_student_id' => 'integer',
            'escola_link_confirmed_at' => 'datetime',
            'career_transferred_at' => 'datetime',
            'contact_protected_at' => 'datetime',
            'handover_informed_at' => 'datetime',
            'handover_refused_at' => 'datetime',
            'handover_erased_at' => 'datetime',
            'not_entering_at' => 'datetime',
            'exit_outcome_at' => 'datetime',
            'bista_missing_mask' => 'integer',
            'delivery_fields' => 'array',
            'delivery_withheld' => 'array',
        ];
    }

    /**
     * Nur Kinder, die in die Sekundarschule eintreten (#67, U31): ohne Stand «nicht eintretend». Für Erinnerungen, offene
     * Zählungen, Klassenabschluss, Statistik und Übernahme in die Schullaufbahn.
     *
     * @param  Builder<TransitionStudent>  $query
     */
    public function scopeEntering(Builder $query): void
    {
        $query->whereNull($query->qualifyColumn('not_entering_at'));
    }

    /** @param  Builder<TransitionStudent>  $query */
    public function scopeNotEntering(Builder $query): void
    {
        $query->whereNotNull($query->qualifyColumn('not_entering_at'));
    }

    /**
     * Kinder, die eingeteilt werden (#324, U66): eintretend und ohne Resultat «Eintritt Gymnasium, Sportschule oder
     * Privatschule». Für Klasseneinteilung, Zuteilung und Erinnerungen an fehlende Unterschriften.
     *
     * @param  Builder<TransitionStudent>  $query
     */
    public function scopePlaceable(Builder $query): void
    {
        $column = $query->qualifyColumn('exit_outcome');
        $query->whereNull($query->qualifyColumn('not_entering_at'))
            ->where(fn (Builder $q) => $q->whereNull($column)->orWhereNotIn($column, ExitOutcome::leavingValues()));
    }

    /** Resultat nach dem Abschluss (#324), null ohne bzw. bei unbekanntem Wert. */
    public function exitOutcome(): ?ExitOutcome
    {
        return $this->exit_outcome === null ? null : ExitOutcome::tryFrom($this->exit_outcome);
    }

    /** Nicht einzuteilen (#324, U66): «nicht eintretend» oder Eintritt an eine andere Schule. */
    public function isNotPlaced(): bool
    {
        return $this->not_entering_at !== null || ($this->exitOutcome()?->leaves() ?? false);
    }

    public function isNotEntering(): bool
    {
        return $this->not_entering_at !== null;
    }

    /**
     * Kinder ohne Klasse (#159 Teil B): die Primar-Verwaltung teilt sie von Hand zu.
     *
     * @param  Builder<TransitionStudent>  $query
     */
    public function scopeWithoutClass(Builder $query): void
    {
        $query->whereNull($query->qualifyColumn('transition_class_id'));
    }

    /** @return BelongsTo<TransitionClass, $this> leer = «ohne Klasse» */
    public function transitionClass(): BelongsTo
    {
        return $this->belongsTo(TransitionClass::class, 'transition_class_id');
    }

    /** @return BelongsTo<TransitionRound, $this> Einschulung direkt am Kind (auch ohne Klasse) */
    public function round(): BelongsTo
    {
        return $this->belongsTo(TransitionRound::class, 'transition_round_id');
    }

    /** @return BelongsTo<SendingMunicipality, $this> Gemeinde direkt am Kind (auch ohne Klasse) */
    public function municipality(): BelongsTo
    {
        return $this->belongsTo(SendingMunicipality::class, 'sending_municipality_id');
    }

    /** Name der Klasse für Anzeigen; ohne Klasse «ohne Klasse». */
    public function className(): string
    {
        $class = $this->transitionClass;

        return $class === null ? self::WITHOUT_CLASS : $class->name;
    }

    /** Name des Schulhauses für Anzeigen; ohne Klasse leer. */
    public function schoolName(): string
    {
        $class = $this->transitionClass;

        return $class === null ? '' : $class->school->name;
    }

    /** @return HasMany<TransitionGuardian, $this> */
    public function guardians(): HasMany
    {
        return $this->hasMany(TransitionGuardian::class)->chaperone('student')->orderBy('position');
    }

    /** @return HasMany<ParentAccess, $this> */
    public function parentAccesses(): HasMany
    {
        return $this->hasMany(ParentAccess::class);
    }

    /** @return HasOne<SecondaryClassAssignment, $this> Einteilung in Sek-Schulhaus und Sek-Klasse (#31) */
    public function classAssignment(): HasOne
    {
        return $this->hasOne(SecondaryClassAssignment::class);
    }

    /** @return HasOne<TransitionStudentDetail, $this> weitere Angaben der Gemeindeliste (#159 Teil B), nie in $with */
    public function details(): HasOne
    {
        return $this->hasOne(TransitionStudentDetail::class, 'transition_student_id');
    }

    /** @return HasOne<TransitionForm, $this> */
    public function form(): HasOne
    {
        return $this->hasOne(TransitionForm::class);
    }

    /** @return HasMany<TransitionMeasure, $this> */
    public function measures(): HasMany
    {
        return $this->hasMany(TransitionMeasure::class);
    }

    /** @return HasMany<SignatureRequest, $this> */
    public function signatureRequests(): HasMany
    {
        return $this->hasMany(SignatureRequest::class)->orderByDesc('created_at');
    }

    /** @return HasMany<PlacementDecision, $this> */
    public function placementDecisions(): HasMany
    {
        return $this->hasMany(PlacementDecision::class);
    }

    /**
     * Planung des zweiten Übertrittsgesprächs (#114)
     *
     * @return HasOne<SecondTalkPlan, $this>
     */
    public function secondTalkPlan(): HasOne
    {
        return $this->hasOne(SecondTalkPlan::class);
    }

    /** @return HasOne<SecondTalkRequest, $this> Anfrage der Klassenlehrperson für ein Zweitgespräch (#229) */
    public function secondTalkRequest(): HasOne
    {
        return $this->hasOne(SecondTalkRequest::class);
    }

    /**
     * Termin des Zuteilungsgesprächs (ZE1), geplant durch die Klassenlehrperson (#198)
     *
     * @return HasOne<ConversationAppointment, $this>
     */
    public function conversationAppointment(): HasOne
    {
        return $this->hasOne(ConversationAppointment::class);
    }

    /**
     * Unterschriften vor Ort (#201, Z4): Inhalt verschlüsselt, nur über OnsiteSignatures
     *
     * @return HasMany<OnsiteSignature, $this>
     */
    public function onsiteSignatures(): HasMany
    {
        return $this->hasMany(OnsiteSignature::class);
    }

    /**
     * Anhörung vor der Schulpflege (#203, U45)
     *
     * @return HasOne<BoardHearing, $this>
     */
    public function boardHearing(): HasOne
    {
        return $this->hasOne(BoardHearing::class);
    }

    /**
     * Ein- und Umteilungswünsche der Eltern (#115)
     *
     * @return HasMany<PlacementWish, $this>
     */
    public function placementWishes(): HasMany
    {
        return $this->hasMany(PlacementWish::class)->orderBy('created_at')->orderBy('id');
    }
}
