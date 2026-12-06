<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\UserFactory;
use EduKSX\Core\Data\RecordsDataChanges;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Carbon;

/**
 * Lokales Konto der Verwaltung Sek (Entscheid U6): Login mit Passwort und TOTP-Pflicht, angelegt per Befehl
 * registry:konto-anlegen. Eine Rolle je Konto (reader, editor, admin, school_head, special_needs, secretariat); geprüft wird immer das Recht (Gate).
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
 * @property Carbon|null $role_changed_at
 * @property Carbon|null $protected_until
 * @property bool $is_test_persona
 * @property Carbon|null $created_at
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use BelongsToOrganization, HasFactory, HasUuids, RecordsDataChanges;

    public const ROLES = ['reader', 'editor', 'admin', 'school_head', 'special_needs', 'secretariat'];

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
    ];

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
        return in_array($this->role, self::ESCALATING_ROLES, true)
            || ($this->protected_until !== null && $this->protected_until->isFuture());
    }

    /** @return list<string> Rollen für Abilities::registerGates */
    public function roleNames(): array
    {
        return in_array($this->role, self::ROLES, true) ? [$this->role] : [];
    }
}
