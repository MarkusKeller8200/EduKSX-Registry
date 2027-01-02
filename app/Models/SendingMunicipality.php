<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\SendingMunicipalityFactory;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Abgebende Primarschulgemeinde. Übertrittsdaten bis Connect produktiv ist (U5); keine Mandantin.
 * In der Administration «Organisationen» (#44): Funktionsadresse, Vereinbarung (nur ja/nein, Datum, Ablageort),
 * Archivierung und Reihenfolge.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $name
 * @property string|null $platform_id
 * @property string|null $ident_organization_id Organisation in EduKSX-Ident, aus deren Liste gewählt (#1045), nie von Hand
 * @property array<string, string>|null $import_column_map
 * @property string|null $contact_email
 * @property string|null $domain
 * @property string|null $teacher_email_domains Domains der Klassenlehrpersonen (#320), kommagetrennt; leer = Domain der Gemeinde
 * @property string|null $escola_key Kürzel der Escola dieser Gemeinde in EduKSX-Connectors (#896), leer = kein Laden aus Escola
 * @property string|null $contact_phone
 * @property string|null $postal_name Empfängerzeile in Briefen (#581), leer = Name der Gemeinde
 * @property string|null $postal_street Strasse und Nummer oder Postfach
 * @property string|null $postal_locality PLZ und Ort
 * @property string|null $school_head_emails Funktionsadressen der Schulleitungen für die Kopie (#581), kommagetrennt
 * @property string|null $mail_signature Signatur der Schulverwaltung Primar in Mails (#315), leer = Signatur der Sek
 * @property bool $talk_waiver_allowed Eltern dürfen auf das Übertrittsgespräch verzichten (#879), ab Werk nein
 * @property bool $has_agreement
 * @property Carbon|null $agreement_signed_on
 * @property string|null $agreement_location
 * @property Carbon|null $agreement_sent_at zuletzt von Registry an die Gemeinde gesendet (#585)
 * @property Carbon|null $archived_at
 * @property int $sort_order
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class SendingMunicipality extends Model
{
    /** @use HasFactory<SendingMunicipalityFactory> */
    use BelongsToOrganization, HasFactory, HasUuids, OptimisticLocking, RecordsDataChanges;

    /** @var list<string> */
    protected $fillable = ['name', 'platform_id', 'import_column_map'];

    /** @var array<string, mixed> */
    protected $attributes = ['lock_version' => 0, 'has_agreement' => false, 'talk_waiver_allowed' => false, 'sort_order' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'import_column_map' => 'array',
            'lock_version' => 'integer',
            'has_agreement' => 'boolean',
            'talk_waiver_allowed' => 'boolean',
            'agreement_signed_on' => 'date',
            'agreement_sent_at' => 'datetime',
            'archived_at' => 'datetime',
            'sort_order' => 'integer',
        ];
    }

    /** @return HasMany<SendingSchool, $this> */
    public function schools(): HasMany
    {
        return $this->hasMany(SendingSchool::class);
    }

    /** @return HasMany<ImportRun, $this> */
    public function importRuns(): HasMany
    {
        return $this->hasMany(ImportRun::class);
    }

    /**
     * Kinder derselben Schulgemeinde nacheinander anlegen (#630), damit die Prüfung auf Dubletten alle sieht; nur in einer
     * Transaktion, nach Einschulung und Lieferung. «no key update» hält Fremdschlüssel auf die Schulgemeinde nicht auf, sonst
     * könnten sich Import und Einladung gegenseitig sperren. SQLite kennt keine Zeilensperren und lässt sie weg.
     */
    public static function lockForNewStudents(string $id): void
    {
        self::query()->whereKey($id)->lock('for no key update')->first(['id']);
    }
}
