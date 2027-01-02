<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Signature\Attendance;
use App\Signature\OnsiteSignatures;
use App\Signature\SignedOriginals;
use App\Transition\Access\GuestAccesses;
use App\Transition\Delivery\DeliveryFields;
use App\Transition\GuardianAuthority;
use App\Transition\Handover\HandoverConsent;
use App\Transition\Parents\AddressRelease;
use App\Transition\Parents\ContactProtection;
use App\Transition\Parents\ImageConsent;
use App\Transition\Parents\Pending\PendingSubmissions;
use App\Transition\Parents\Slots\AppointmentSight;
use App\Transition\RelationshipType;
use Database\Factories\TransitionGuardianFactory;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Erziehungsberechtigte Person eines Kindes (höchstens zwei, Position 1 oder 2; K2, read_personal). E-Mail und Mobile
 * verschlüsselt. Übertrittsdaten bis Connect (U5).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_student_id
 * @property string|null $import_run_id
 * @property int $position
 * @property RelationshipType $relationship_type
 * @property GuardianAuthority $authority erziehungsberechtigt, nur informationsberechtigt oder keines von beiden (#877)
 * @property string $last_name
 * @property string|null $first_name
 * @property string|null $email
 * @property string|null $mobile_phone
 * @property array<string, string>|null $details weitere Angaben der Gemeindeliste (#159 Teil B)
 * @property string|null $platform_id
 * @property Carbon|null $no_delivery_at Vermerk «keine Zustellung» (#327, U70, Auflage 1235), ohne Grund
 * @property Carbon|null $address_released_at Haken der Schulverwaltung Primar: darf die Adresse des Kindes sehen (#874)
 * @property bool|null $image_recording Antwort im Elternzugang: Aufnahmen erlaubt (#878); null = nicht beantwortet
 * @property bool|null $image_sharing Antwort im Elternzugang: Aufnahmen in der Klasse weitergeben (#878)
 * @property Carbon|null $image_answered_at
 * @property bool|null $handover_consent Einwilligung beim Übertritt (#1081), siehe HandoverConsent
 * @property Carbon|null $handover_answered_at
 * @property string|null $handover_text Fassung des Einwilligungstexts
 * @property list<string>|null $delivery_fields von der Primarverwaltung selbst erfasste Felder (RS9, Auflage 1421), nur Namen
 * @property list<string>|null $delivery_withheld von anderer Seite geleerte Felder (#905, Auflage 2401), nur Namen
 * @property int $lock_version
 * @property-read TransitionStudent $student
 */
class TransitionGuardian extends Model
{
    /** @use HasFactory<TransitionGuardianFactory> */
    use BelongsToOrganization, HasFactory, HasUuids, OptimisticLocking, RecordsDataChanges;

    public const MAX = 2;

    /** @var list<string> */
    protected $fillable = ['transition_student_id', 'import_run_id', 'position', 'relationship_type', 'authority', 'last_name', 'first_name', 'email', 'mobile_phone', 'details'];

    /** @var list<string> Zusatzangaben der Gemeindeliste nie in Ausgaben des Modells (#159 Teil B) */
    protected $hidden = ['details'];

    /** @var array<string, mixed> */
    protected $attributes = ['lock_version' => 0, 'authority' => 'parental'];

    protected static function booted(): void
    {
        static::saving(DeliveryFields::track(...));
        // der Haken gilt nur für diese Person (#874, Auflage 2229)
        static::updating(function (self $guardian): void {
            if ($guardian->isDirty(['last_name', 'first_name', 'email']) && ! $guardian->isDirty('address_released_at')) {
                $guardian->address_released_at = null;
            }
            if ($guardian->isDirty(['last_name', 'first_name'])) {
                ImageConsent::personChanged($guardian);
            }
        });
        // Die Freigabe von Name und E-Mail-Adresse gilt nur für diese Person und Adresse (#841, Auflage 2216)
        static::created(function (self $guardian): void {
            DeliveryFields::trackGuardian($guardian, false);
            if (! $guardian->parental()) {
                $guardian->logAuthority();
            }
            // muss sie unterschreiben, gilt ein fertiges Blatt nicht mehr (#833)
            SignedOriginals::settleAfterCommit($guardian->transition_student_id);
        });
        // vor der Kaskade auf den Elternzugang (#440)
        static::deleting(function (self $guardian): void {
            HandoverConsent::personDeleted($guardian);
            // vor dem Zugang: «kein Elternzugang» geht mit ihm verloren (#1031, Auflage 2699)
            ContactProtection::imposed($guardian->transition_student_id);
            GuestAccesses::forgetMany(ParentAccess::query()->where('transition_guardian_id', $guardian->id)->get());
        });
        static::deleted(fn (self $guardian) => DeliveryFields::trackGuardian($guardian, true));
        static::updated(function (self $guardian): void {
            if ($guardian->wasChanged('position')) {
                DeliveryFields::trackGuardian($guardian, false);
            }
            if ($guardian->wasChanged('authority')) {
                $guardian->logAuthority();
            }
            if ($guardian->wasChanged('no_delivery_at') && $guardian->no_delivery_at !== null) {
                ContactProtection::imposed($guardian->transition_student_id);
            }
            if ($guardian->wasChanged('address_released_at') && $guardian->address_released_at === null && $guardian->wasChanged(['last_name', 'first_name', 'email'])) {
                AddressRelease::log($guardian->transition_student_id, $guardian->id, false);
            }
            if ($guardian->wasChanged(['last_name', 'first_name'])) {
                HandoverConsent::personChanged($guardian);
            }
            // unbestätigte Eingaben galten der bisherigen Person und Berechtigung (#1046)
            if ($guardian->wasChanged(['last_name', 'first_name', 'authority'])) {
                PendingSubmissions::forgetGuardian($guardian->id);
                AppointmentSight::forgetPerson($guardian->id);
            }
            // «keine Zustellung» wirkt wie der Schutz: Der Haken fällt bei allen Personen des Kindes weg
            if ($guardian->wasChanged('no_delivery_at')) {
                AddressRelease::forget($guardian->transition_student_id);
            }
            if ($guardian->wasChanged(['last_name', 'first_name', 'email'])) {
                ParentAccess::query()->where('transition_guardian_id', $guardian->id)->whereNotNull('contact_shared_at')->update(['contact_shared_at' => null]);
            }
            // vor Attendance: Fehlt danach eine Unterschrift, gilt auch die Anwesenheit nicht mehr als festgehalten
            $before = $guardian->getPrevious() + $guardian->getAttributes();
            if ($guardian->wasChanged(['last_name', 'first_name'])
                // mit dem Namen auch die Beziehung geändert: eine andere Person, auch wenn die Namen ähnlich sind
                && ($guardian->wasChanged('relationship_type') || OnsiteSignatures::otherPerson((string) $before['first_name'], (string) $before['last_name'], (string) $guardian->first_name, $guardian->last_name))) {
                OnsiteSignatures::forgetGuardian($guardian->transition_student_id, $guardian->position);
            }
            if ($guardian->wasChanged(['last_name', 'first_name', 'authority'])) {
                Attendance::forget($guardian->transition_student_id);
                SignedOriginals::settleAfterCommit($guardian->transition_student_id);
            }
        });
        // Anwesenheit am Gespräch gilt nur für die damals erfassten Personen, gleich auf welchem Weg sie ändern (#831, Auflage 2247)
        static::deleted(function (self $guardian): void {
            OnsiteSignatures::forgetGuardian($guardian->transition_student_id, $guardian->position);
            Attendance::forget($guardian->transition_student_id);
            SignedOriginals::settleAfterCommit($guardian->transition_student_id);
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'relationship_type' => RelationshipType::class,
            'authority' => GuardianAuthority::class,
            'email' => 'encrypted',
            'mobile_phone' => 'encrypted',
            // weitere Angaben der Gemeindeliste (#159 Teil B): Adresse, Telefone, sorge-/korrespondenzberechtigt
            'details' => 'encrypted:array',
            'delivery_fields' => 'array',
            'delivery_withheld' => 'array',
            'lock_version' => 'integer',
            'no_delivery_at' => 'datetime',
            'address_released_at' => 'datetime',
            'image_recording' => 'boolean',
            'image_sharing' => 'boolean',
            'image_answered_at' => 'datetime',
            'handover_consent' => 'boolean',
            'handover_answered_at' => 'datetime',
        ];
    }

    /**
     * Erhält Mitteilungen der Registry (#327, Auflage 1236): mit E-Mail und ohne Vermerk «keine Zustellung». Gilt für
     * alle Versandwege an Eltern (Deepsign, Elternzugang, Zuteilungsentscheid, Zweitgespräch).
     */
    public function receivesMail(): bool
    {
        return ! $this->blocked() && trim((string) $this->email) !== '';
    }

    /** Jede Änderung der Berechtigung, von welcher Seite auch immer: Stufe und IDs, ohne Namen (#877, Auflage 2238) */
    private function logAuthority(): void
    {
        $details = ['student_id' => $this->transition_student_id, 'guardian_id' => $this->id, 'authority' => $this->authority->value];
        $organization = $this->organization_id;
        DB::afterCommit(fn () => SecurityLog::record('guardian.authority', $organization, $details));
    }

    /** Erziehungsberechtigt: unterschreibt, meldet, wählt den Termin (#877) */
    public function parental(): bool
    {
        return $this->authority === GuardianAuthority::Parental;
    }

    /** Erhält nichts: «keine Zustellung» vermerkt oder weder erziehungs- noch informationsberechtigt */
    public function blocked(): bool
    {
        return $this->blockedReason() !== null;
    }

    public function blockedReason(): ?string
    {
        return match (true) {
            $this->no_delivery_at !== null => 'Für diese Person ist «keine Zustellung» vermerkt.',
            $this->authority === GuardianAuthority::None => 'Diese Person ist weder erziehungs- noch informationsberechtigt.',
            default => null,
        };
    }

    /** @return BelongsTo<TransitionStudent, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(TransitionStudent::class, 'transition_student_id');
    }
}
