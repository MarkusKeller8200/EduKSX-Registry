<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Testing\TestMode;
use Database\Factories\UserFactory;
use EduKSX\Core\Data\RecordsDataChanges;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Carbon;

/**
 * Lokales Konto der Verwaltung Sek (Entscheid U6): Login mit Passwort und TOTP-Pflicht, angelegt per Befehl
 * registry:konto-anlegen. Eine Rolle je Konto (reader, editor, admin, school_head, special_needs, secretariat); geprüft wird immer das Recht (Gate).
 * Dazu Konten der Schulverwaltung einer Primarschulgemeinde (primary_office, #111): nur über die Einladung der Sek
 * angelegt, an genau eine Gemeinde gebunden (sending_municipality_id), nie per Rollenwechsel oder Antrag (Auflage 253).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $name
 * @property string $email
 * @property string $password
 * @property string $role
 * @property string|null $two_factor_secret
 * @property list<string>|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property int|null $two_factor_last_step
 * @property Carbon|null $last_login_on
 * @property Carbon|null $disabled_at
 * @property string|null $created_by_id
 * @property string|null $sending_municipality_id
 * @property Carbon|null $role_changed_at
 * @property Carbon|null $protected_until
 * @property bool $is_test_persona
 * @property Carbon|null $created_at
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use BelongsToOrganization, HasFactory, HasUuids, RecordsDataChanges;

    public const ROLES = ['reader', 'editor', 'admin', 'school_head', 'special_needs', 'secretariat', 'primary_office'];

    /** Rolle der Schulverwaltung einer Primarschulgemeinde (#111): nur über die Einladung, an eine Gemeinde gebunden. */
    public const PRIMARY_OFFICE = 'primary_office';

    /**
     * Super-Testperson «Test Alle Rollen» (Testmodus, nur dev; KONZEPT-ADMIN AD23, Auflagen 410–419): vereinigt die Rechte
     * aller Rollen der Verwaltung Sek (STAFF_ROLES), nicht die der Primar-Verwaltung. Nicht in ROLES und STAFF_ROLES:
     * nie vergebbar, nie beantragbar; die Datenbank erlaubt sie nur bei einer Testperson. Rechte nur im eingeschalteten
     * Testmodus, sonst keine (roleNames).
     */
    public const TEST_ALL = 'test_all';

    /** Rollen der Verwaltung Sek, die die Administration anlegen bzw. per Wechsel oder Antrag vergeben kann. */
    public const STAFF_ROLES = ['reader', 'editor', 'admin', 'school_head', 'special_needs', 'secretariat'];

    /** Rollen mit Zugriff auf K3/K4: Vergabe nur Vier-Augen oder per Befehl mit Auftragsreferenz (U32, Auflage 84). */
    public const SENSITIVE_ROLES = ['school_head', 'special_needs', 'secretariat'];

    /**
     * Rollen mit erweiterten Rechten (sensible Rollen und Administration): in der Oberfläche nur über den
     * Vier-Augen-Antrag, nie direkt beim Anlegen oder Rollenwechsel (#43, Auflagen 84, 85).
     */
    public const ESCALATING_ROLES = ['admin', 'school_head', 'special_needs', 'secretariat'];

    /** Bezeichnungen für die Oberfläche. */
    public const ROLE_LABELS = [
        'reader' => 'Lesen',
        'editor' => 'Bearbeiten',
        'admin' => 'Administration',
        'school_head' => 'Schulleitung Sek',
        'special_needs' => 'Sonderpädagogik',
        'secretariat' => 'Sekretariat / Fachabteilung Lernende',
        'primary_office' => 'Schulverwaltung Primarschule',
        'test_all' => 'Alle Rollen Sek (nur Test)',
    ];

    /** Ergebnis der Prüfung «Testmodus an» für die Rolle test_all, je Objekt (roleNames). */
    private ?bool $testAllAllowed = null;

    /** @var list<string> */
    protected $fillable = ['name', 'email', 'password', 'role'];

    /** @var list<string> */
    protected $hidden = ['password', 'two_factor_secret', 'two_factor_recovery_codes'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_last_step' => 'integer',
            'last_login_on' => 'date',
            'disabled_at' => 'datetime',
            'role_changed_at' => 'datetime',
            'protected_until' => 'datetime',
            'is_test_persona' => 'boolean',
        ];
    }

    public function hasTwoFactor(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }

    public function isActive(): bool
    {
        return $this->disabled_at === null;
    }

    public function isPrimaryOffice(): bool
    {
        return $this->role === self::PRIMARY_OFFICE;
    }

    /** @return BelongsTo<SendingMunicipality, $this> */
    public function municipality(): BelongsTo
    {
        return $this->belongsTo(SendingMunicipality::class, 'sending_municipality_id');
    }

    public function hasSensitiveRole(): bool
    {
        return in_array($this->role, self::SENSITIVE_ROLES, true);
    }

    /**
     * Geschütztes Konto (Auflage 85): sensible Rolle oder Administration, dazu während der Schutzfrist nach dem Entzug
     * einer solchen Rolle (protected_until). Hier ändert die Administration weder E-Mail noch setzt sie Passwort oder
     * zweiten Faktor zurück – nur per Befehl.
     */
    public function isProtectedAccount(): bool
    {
        return in_array($this->role, self::ESCALATING_ROLES, true) || $this->role === self::TEST_ALL
            || ($this->protected_until !== null && $this->protected_until->isFuture());
    }

    /** @return list<string> Rollen für Abilities::registerGates */
    public function roleNames(): array
    {
        if ($this->role === self::TEST_ALL) {
            // Hart gesperrt (Auflage 410): nur Testperson und nur im eingeschalteten Testmodus (dev, Testinstanz)
            // je Objekt (also je Anfrage bzw. Job) einmal geprüft: sonst je Gate-Prüfung eine Abfrage der Markierung
            $this->testAllAllowed ??= TestMode::isPersona($this) && TestMode::enabled();

            return $this->testAllAllowed ? self::STAFF_ROLES : [];
        }

        return in_array($this->role, self::ROLES, true) ? [$this->role] : [];
    }
}
