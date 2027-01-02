<?php

namespace App\Models;

use App\Access\AccountLog;
use App\Access\AccountRights;
use App\Access\AuditHoldArea;
use App\Access\EmergencyAccounts;
use App\Access\Ident\IdentAbsence;
use App\Access\Ident\IdentHeld;
use App\Access\Ident\IdentLinks;
use App\Access\Ident\IdentReturn;
use App\Access\Ident\IdentRoles;
use App\Access\RegistryAccounts;
use App\Models\Concerns\BelongsToOrganization;
use App\Testing\TestMode;
use App\Transition\Access\TransitionAccesses;
use App\Transition\Delivery\DeliveryReviews;
use Database\Factories\UserFactory;
use EduKSX\Core\Accounts\AccountManagement;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Federation\IdentityLinks;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Lokales Konto der Verwaltung Sek (Entscheid U6): Login mit Passwort und TOTP-Pflicht, angelegt per Befehl
 * registry:konto-anlegen. Eine Rolle je Konto (reader, editor, admin, school_head, special_needs, secretariat); geprüft wird immer das Recht (Gate).
 * Dazu Konten der Schulverwaltung einer Primarschulgemeinde (primary_office, #111): nur über die Einladung der Sek
 * angelegt, an genau eine Gemeinde gebunden (sending_municipality_id), nie per Rollenwechsel oder Antrag (Auflage 253).
 * Seit #159 zusätzlich primary_office_admin (Personen der eigenen Gemeinde erfassen) und ein Profil (primaryProfile).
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
 * @property string|null $confirmed_email letzte bestätigte Adresse, solange die neue nicht bestätigt ist (#593)
 * @property Carbon|null $email_changed_at letzte Änderung der Adresse eines benutzten Kontos (#593)
 * @property Carbon|null $password_set_by_other_at Passwort zuletzt über einen Link per Mail oder von einer anderen Person gesetzt (#532)
 * @property string|null $lock_cause Grund einer Sperre der Schule, Schlüssel aus RegistryAccounts::CAUSES oder RegistryAccounts::UNRECORDED (#532)
 * @property Carbon|null $ident_locked_at Sperre aus EduKSX-Ident, auch neben einer der Schule (#532)
 * @property string|null $locked_by_id wer ein geschütztes Konto nach einem Sicherheitsvorfall gesperrt hat (#532)
 * @property int|null $two_factor_last_step
 * @property Carbon|null $last_login_on
 * @property Carbon|null $transition_linked_on erster Zugang einer abgebenden Klassenlehrperson oder Leitung über EduKSX-Ident (#510); null = nie
 * @property Carbon|null $disabled_at
 * @property Carbon|null $email_unconfirmed_since Bestätigung der E-Mail-Adresse steht aus: direkt angelegt oder Adresse geändert (#593)
 * @property string|null $created_by_id
 * @property string|null $sending_municipality_id
 * @property Carbon|null $role_changed_at
 * @property Carbon|null $subject_access_at Zusatzrolle «Auskunft» seit (#23, Auflage 949)
 * @property Carbon|null $protected_until
 * @property string|null $ident_held von EduKSX-Ident gemeldet und zurückgehalten: lock, delete (#436)
 * @property Carbon|null $ident_held_at
 * @property Carbon|null $deletion_requested_at Antrag auf Löschung, den eine zweite Person bestätigt (#436)
 * @property string|null $deletion_requested_by_id
 * @property string|null $deletion_reference
 * @property bool $deletion_learner offener Antrag auf Löschung ohne Wartezeit, Konto einer lernenden Person (#488)
 * @property Carbon|null $protected_at zuletzt eine geschützte Rolle verloren (#436, Auflage 1340)
 * @property bool $is_test_persona
 * @property Carbon|null $created_at
 * @property int|null $emergency_no
 * @property Carbon|null $ident_only_at bei der ersten Anmeldung über Ident entstanden, ohne eigenes Passwort (#432 C2)
 * @property Carbon|null $ident_ended_at letzte Meldung aus Ident zum Ende der Zugehörigkeit, solange das Konto deswegen gesperrt ist (#432, 1462)
 * @property Carbon|null $ident_rested_at Beginn des Ruhens nach dem Bestandsabgleich, wenn daraus die Sperre folgte (#432, GR11)
 * @property Carbon|null $ident_login_due_on letzter Tag für die Anmeldung mit passender Funktion, nachdem der Bestandsabgleich das Konto geöffnet hat (#432, 1469)
 * @property Carbon|null $primary_access_ends_on angekündigtes Ende eines Zugangs der Schulverwaltung Primar (1630)
 * @property 'pause'|'delete'|null $primary_access_end was am angekündigten Tag geschieht
 * @property Carbon|null $primary_access_paused_at Zugang der Schulgemeinde ausgesetzt; die nächste Einladung ersetzt das Konto (#616)
 * @property Carbon|null $ident_hold_only_on seither nur Anmeldungen mit einer Funktion für den Halt (#508)
 * @property int|null $ident_reopened_count Öffnungen von Hand in Folge, seit der Bestandsabgleich das Konto geöffnet hat; leer = seither angemeldet oder nie geöffnet (#481, 1472)
 * @property bool $ident_last_reopening das eine Öffnen trotz 12 Monaten ohne Anmeldung ist gebraucht (#481, 1472)
 * @property bool $ident_reviewed_reopening auch das Öffnen nach Prüfung ist gebraucht (#484)
 * @property string|null $ident_kept_reason Grund aus AccountErasure::KEEP_REASONS (#488)
 * @property Carbon|null $ident_kept_at nach einer Löschmeldung aus Ident behalten und seither gesperrt (#484)
 * @property int $ident_login_paused_days Tage, um die ein Ausfall der Anmeldung über Ident die laufende Frist verlängert hat (#484)
 * @property Carbon|null $ident_login_paused_on letzter gezählter Tag eines laufenden Ausfalls (#484)
 * @property Carbon|null $reopening_requested_at Antrag auf das Öffnen nach Prüfung (#484)
 * @property string|null $reopening_requested_by_id
 * @property 'link_missing'|'locked_by_school'|null $reopening_reason
 * @property 'role_ended'|'unused'|'not_returned'|'replaced'|null $lock_reason weshalb die Registry das Konto selbst gesperrt hat (#432 C2)
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use BelongsToOrganization, HasFactory, HasUuids, RecordsDataChanges;

    public const ROLES = ['reader', 'editor', 'admin', 'school_head', 'special_needs', 'secretariat', 'primary_office', 'primary_office_admin'];

    /** Rolle der Schulverwaltung einer Primarschulgemeinde (#111): nur über die Einladung, an eine Gemeinde gebunden. */
    public const PRIMARY_OFFICE = 'primary_office';

    /**
     * Schulverwaltung Primarschule mit Admin (#159 Teil A): wie PRIMARY_OFFICE, dazu Personen der eigenen Gemeinde
     * erfassen (primary_staff.manage). Vergibt und entzieht nur die Schulverwaltung Sek (Auflage 432).
     */
    public const PRIMARY_OFFICE_ADMIN = 'primary_office_admin';

    /** Beide Rollen der Primar-Verwaltung: an eine Gemeinde gebunden, nie per Rollenwechsel oder Antrag (Auflage 253). */
    public const PRIMARY_OFFICE_ROLES = [self::PRIMARY_OFFICE, self::PRIMARY_OFFICE_ADMIN];

    /**
     * Super-Testperson «Test Alle Rollen» (Testmodus, nur dev; KONZEPT-ADMIN AD23, Auflagen 410–419): vereinigt die Rechte
     * aller Rollen der Verwaltung Sek (STAFF_ROLES), nicht die der Primar-Verwaltung. Nicht in ROLES und STAFF_ROLES:
     * nie vergebbar, nie beantragbar; die Datenbank erlaubt sie nur bei einer Testperson. Rechte nur im eingeschalteten
     * Testmodus, sonst keine (roleNames).
     */
    public const TEST_ALL = 'test_all';

    /**
     * Abgebende Klassenlehrperson mit einem Zugang über EduKSX-Ident (#510 Paket 6g, KONZEPT-IDENT UT12): gehört nicht zur Schule, steht in
     * keiner Liste und keiner Auswahl und hat ohne Token und Bindung kein Recht. Nicht in ROLES: nie vergebbar.
     */
    public const TRANSITION_TEACHER = 'transition_teacher';

    /** Rollen der Verwaltung Sek, die die Administration anlegen bzw. per Wechsel oder Antrag vergeben kann. */
    public const STAFF_ROLES = ['reader', 'editor', 'admin', 'school_head', 'special_needs', 'secretariat'];

    /** Rollen mit Zugriff auf K3/K4: Vergabe nur Vier-Augen oder per Befehl mit Auftragsreferenz (U32, Auflage 84). */
    public const SENSITIVE_ROLES = ['school_head', 'special_needs', 'secretariat'];

    /**
     * Rollen mit erweiterten Rechten (sensible Rollen und Administration): in der Oberfläche nur über den
     * Vier-Augen-Antrag, nie direkt beim Anlegen oder Rollenwechsel (#43, Auflagen 84, 85).
     */
    public const ESCALATING_ROLES = ['admin', 'school_head', 'special_needs', 'secretariat'];

    /**
     * Zusatzrolle «Auskunft» (#23, Entscheid U60, Auflage 949): Recht subject_access.export, nicht Teil von admin. Je
     * Person zugewiesen (users.subject_access_at; Vier-Augen-Antrag in der Benutzerverwaltung, #261, Befehl
     * registry:auskunft-rolle nur als Notweg), nur zusammen mit einer Rolle der Verwaltung Sek einschliesslich
     * Administration (SUBJECT_ACCESS_BASE_ROLES, Entscheid 13.12.2026); nie für Testpersonen und nie für «Alle Rollen».
     * Nicht in ROLES: keine Hauptrolle.
     */
    public const SUBJECT_ACCESS = 'subject_access';

    /**
     * Hauptrollen, zu denen die Zusatzrolle «Auskunft» vergeben werden kann (#261, Auflage 949): alle Rollen der
     * Verwaltung Sek einschliesslich Administration (Auflage 925 aufgehoben durch Entscheid Projektverantwortliche:r
     * 13.12.2026); nicht die Primar-Verwaltung und nicht «Alle Rollen».
     */
    public const SUBJECT_ACCESS_BASE_ROLES = self::STAFF_ROLES;

    /** Ziele eines Vier-Augen-Antrags (#261): Rollen mit erweiterten Rechten und die Zusatzrolle «Auskunft». */
    public const REQUESTABLE_ROLES = [...self::ESCALATING_ROLES, self::SUBJECT_ACCESS];

    /** Bezeichnungen für die Oberfläche. */
    public const ROLE_LABELS = [
        'reader' => 'Lesen',
        'editor' => 'Bearbeiten',
        'admin' => 'Administration',
        'school_head' => 'Schulleitung Sek',
        'special_needs' => 'Sonderpädagogik',
        'secretariat' => 'Sekretariat / Fachabteilung Lernende',
        'primary_office' => 'Schulverwaltung Primarschule',
        'primary_office_admin' => 'Schulverwaltung Primarschule – Admin',
        'test_all' => 'Alle Rollen Sek (nur Test)',
        'subject_access' => 'Auskunft',
        EmergencyAccounts::ROLE => 'Notfallkonto',
        self::TRANSITION_TEACHER => 'Abgebende Klassenlehrperson',
    ];

    /** Ergebnis der Prüfung «Testmodus an» für die Rolle test_all, je Objekt (roleNames). */
    private ?bool $testAllAllowed = null;

    /** Merker: Zusatzrolle «Auskunft» beim Speichern entzogen (role_changed, deactivated), protokolliert nach saved */
    private ?string $subjectAccessRevokedVia = null;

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
            'ident_locked_at' => 'datetime',
            'last_login_on' => 'date',
            'transition_linked_on' => 'date',
            'disabled_at' => 'datetime',
            'email_unconfirmed_since' => 'datetime',
            'email_changed_at' => 'datetime',
            'password_set_by_other_at' => 'datetime',
            'role_changed_at' => 'datetime',
            'subject_access_at' => 'datetime',
            'protected_until' => 'datetime',
            'ident_held_at' => 'datetime',
            'deletion_requested_at' => 'datetime',
            'protected_at' => 'datetime',
            'is_test_persona' => 'boolean',
            'emergency_no' => 'integer',
            'ident_only_at' => 'datetime',
            'ident_rested_at' => 'datetime',
            'ident_ended_at' => 'datetime',
            'ident_login_due_on' => 'date',
            'ident_hold_only_on' => 'date',
            'primary_access_ends_on' => 'date',
            'primary_access_paused_at' => 'datetime',
            'ident_reopened_count' => 'integer',
            'ident_last_reopening' => 'boolean',
            'ident_reviewed_reopening' => 'boolean',
            'ident_kept_at' => 'datetime',
            'deletion_learner' => 'boolean',
            'ident_login_paused_days' => 'integer',
            'ident_login_paused_on' => 'date',
            'reopening_requested_at' => 'datetime',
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

    /** Adresse noch nicht bestätigt (#593): direkt mit Startpasswort angelegt, oder nach der ersten Anmeldung geändert. Das Konto ist nicht aktiv. */
    public function isUnconfirmed(): bool
    {
        return $this->email_unconfirmed_since !== null;
    }

    /** Adresse für Mitteilungen: nie eine mit ausstehender Bestätigung (#593, Auflage 1647); null = keine Mitteilung. Eingeladene Konten haben keine. */
    public function noticeEmail(): ?string
    {
        return $this->isUnconfirmed() ? $this->confirmed_email : $this->email;
    }

    /** Aktiv, die Adresse ist bestätigt, und der Zugang ruht nicht nach dem Bestandsabgleich mit EduKSX-Ident (#431). Für jede Anmeldung und jede Anfrage. */
    public function mayEnter(): bool
    {
        return $this->mayConfirm() && ! $this->isUnconfirmed();
    }

    /** Darf über einen Link aus einer E-Mail die Adresse bestätigen und ein Passwort setzen: nie gesperrte oder ruhende Konten. */
    public function mayConfirm(): bool
    {
        return $this->isActive() && ! IdentAbsence::pauses($this);
    }

    /**
     * Aktiv und nicht in der Frist nach dem Öffnen durch den Bestandsabgleich ({@see IdentReturn::wake()}): Bis zur Anmeldung
     * mit passender Funktion wählt niemand das Konto als Empfänger:in oder zuständige Person, wie bei einem gesperrten (GR11).
     */
    public function isInUse(): bool
    {
        return $this->isActive() && ! $this->isTransitionTeacher() && ! $this->isUnconfirmed() && (($this->ident_login_due_on === null && $this->ident_hold_only_on === null) || ! IdentRoles::leads());
    }

    /**
     * Konten abgebender Klassenlehrpersonen aus EduKSX-Ident (#510)
     *
     * @param  Builder<User>  $query
     */
    public function scopeTransitionTeachers(Builder $query): void
    {
        $query->where('role', self::TRANSITION_TEACHER);
    }

    /** @param Builder<User> $query wie {@see isInUse()} */
    public function scopeInUse(Builder $query): void
    {
        $query->where($this->qualifyColumn('role'), '!=', self::TRANSITION_TEACHER)->whereNull($this->qualifyColumn('disabled_at'))->whereNull($this->qualifyColumn('email_unconfirmed_since'))
            ->when(IdentRoles::leads(), fn (Builder $q) => $q->whereNull($this->qualifyColumn('ident_login_due_on'))->whereNull($this->qualifyColumn('ident_hold_only_on')));
    }

    /** Notfallkonto (#432 R21, {@see EmergencyAccounts}): gehört keiner Person und hat nie Rechte der Schule. */
    public function isEmergency(): bool
    {
        return $this->emergency_no !== null;
    }

    /**
     * Konto aus EduKSX-Ident ohne eigenes Passwort und ohne eigenen zweiten Faktor (#432 C2 N4). Beides setzt erst
     * registry:ident-konto-umstellen; bis dahin gilt es nur in einer Sitzung über Ident.
     */
    public function isIdentOnly(): bool
    {
        return $this->ident_only_at !== null;
    }

    public function isTransitionTeacher(): bool
    {
        return $this->role === self::TRANSITION_TEACHER;
    }

    /** @param Builder<User> $query Konten der Personen, die die Schule führt: ohne Notfallkonten und abgebende Lehrpersonen */
    public function scopePersonal(Builder $query): void
    {
        $query->whereNull($this->qualifyColumn('emergency_no'))->where($this->qualifyColumn('role'), '!=', self::TRANSITION_TEACHER);
    }

    /** Keine Seite öffnet oder ändert ein Notfallkonto (nur auf dem Server) oder das Konto einer abgebenden Lehrperson («Zugänge im Übertritt»). */
    public function resolveRouteBinding($value, $field = null): ?Model
    {
        $user = parent::resolveRouteBinding($value, $field);

        return $user instanceof self && ($user->isEmergency() || $user->isTransitionTeacher()) ? null : $user;
    }

    /** Konto der Primar-Verwaltung (beide Rollen, #159). */
    public function isPrimaryOffice(): bool
    {
        return in_array($this->role, self::PRIMARY_OFFICE_ROLES, true);
    }

    public function isPrimaryOfficeAdmin(): bool
    {
        return AccountRights::isPrimaryAdministrator($this);
    }

    /** @return HasOne<PrimaryOfficeProfile, $this> */
    public function primaryProfile(): HasOne
    {
        return $this->hasOne(PrimaryOfficeProfile::class, 'user_id');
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
     * einer solchen Rolle (protected_until) oder eine Zuweisung mit erweiterten Rechten (#415, #322). Hier ändert
     * die Administration weder E-Mail noch Passwort – nur per Befehl. Den zweiten Faktor setzen zwei Personen zurück ({@see AccountRank}, #532).
     */
    public function isProtectedAccount(): bool
    {
        return $this->hasProtectedRights() || AccountRights::managedInIdent($this);   // Rechte unbekannt (#432 R14)
    }

    /** Wie {@see isProtectedAccount()}, ohne die Verknüpfung mit Ident: Sonst liesse sich diese nie lösen (#442). */
    public function hasProtectedRights(): bool
    {
        return AccountRights::isElevated($this)
            || ($this->protected_until !== null && $this->protected_until->isFuture())
            || AuditHoldArea::protects($this);
    }

    /** Felder, die ein Konto ohne eigenes Passwort nie ändert */
    private const OWN_CREDENTIALS = ['password', 'two_factor_secret', 'two_factor_confirmed_at', 'two_factor_recovery_codes', 'two_factor_last_step'];

    protected static function booted(): void
    {
        // Freigaben geschützter Angaben enden mit jeder Änderung am Zugang und leben nie wieder auf (#1031, Auflage 2728)
        static::updated(function (User $user): void {
            if ($user->wasChanged(['role', 'disabled_at', 'sending_municipality_id', 'email', 'password', 'two_factor_secret', 'two_factor_confirmed_at', 'ident_only_at'])) {
                DeliveryReviews::endAccount($user);
            }
        });
        // Ohne eigenes Passwort (#432 C2, Auflage 1445): Kein Weg setzt eines nebenbei, und kein bestehendes Konto wird dazu
        static::saving(function (User $user): void {
            if ($user->exists && $user->ident_only_at !== null && ($user->getRawOriginal('ident_only_at') === null || $user->isDirty(self::OWN_CREDENTIALS))) {
                throw new LogicException('Dieses Konto meldet sich nur über EduKSX-Ident an. Umstellen: registry:ident-konto-umstellen.');
            }
        });
        // Ein Passwort setzt immer eine andere Person oder ein Link per Mail (#532, ZF5 und PP6): Danach wäre das Postfach der einzige
        // Faktor. Ein Weg, das eigene Passwort angemeldet zu ändern, müsste den Zeitpunkt auslassen
        static::saving(function (User $user): void {
            if ($user->isDirty('password') && ! $user->isIdentOnly() && ! $user->isEmergency()) {
                $user->password_set_by_other_at = now();
            }
            if ($user->exists && $user->isDirty('email') && $user->last_login_on !== null) {
                $user->email_changed_at = now();
            }
        });
        // Nur eine weggefallene Funktion kann der Bestandsabgleich nochmals wecken; bei jeder anderen Sperre endet seine Frist (1469).
        // Sperrt die Schule, bleibt sie stehen: Nimmt sie das zurück, läuft die Frist weiter (1476)
        static::saving(function (User $user): void {
            if ($user->ident_login_due_on !== null && $user->disabled_at !== null && ! in_array($user->lock_reason, [IdentReturn::ROLE_ENDED, null], true)) {
                $user->ident_login_due_on = null;
            }
            // ohne Frist gibt es nichts, was ruht (#484); nach dem letzten Öffnen bleibt die Zahl, weil IdentReopening daran das Fristende prüft
            if ($user->ident_login_due_on === null && ($user->ident_login_paused_on !== null || $user->ident_login_paused_days > 0)) {
                $user->forceFill(['ident_login_paused_days' => $user->ident_last_reopening && ! $user->ident_reviewed_reopening && (! $user->isActive() || $user->ident_hold_only_on !== null) ? $user->ident_login_paused_days : 0, 'ident_login_paused_on' => null]);
            }
        });
        // Wieder offen oder bestätigt: Eine Ankündigung ohne Mail (gesperrt, unbestätigt) gilt nicht mehr, der nächste Lauf kündigt neu an (1630)
        static::saving(function (User $user): void {
            if (($user->isDirty('disabled_at') && $user->disabled_at === null) || ($user->isDirty('email_unconfirmed_since') && $user->email_unconfirmed_since === null)) {
                $user->forceFill(['primary_access_ends_on' => null, 'primary_access_end' => null]);
            }
        });
        // Gesperrt: eine zurückgehaltene Sperre ist erledigt. Entsperrt: ein Antrag auf Löschung fällt weg (#436).
        static::saving(function (User $user): void {
            if ($user->exists && $user->isDirty('role') && in_array($user->getOriginal('role'), self::ESCALATING_ROLES, true)) {
                $user->protected_at = now();
            }
            if (! $user->exists || ! $user->isDirty('disabled_at')) {
                return;
            }
            $user->ident_hold_only_on = null;   // gilt nur, solange das Konto offen ist (#508)
            if ($user->disabled_at === null) {
                $user->forceFill(['lock_reason' => null, 'lock_cause' => null, 'locked_by_id' => null, 'ident_locked_at' => null, 'ident_rested_at' => null, 'ident_ended_at' => null, 'ident_login_due_on' => null, 'deletion_requested_at' => null, 'deletion_requested_by_id' => null, 'deletion_reference' => null, 'deletion_learner' => false,
                    'ident_kept_at' => null, 'ident_kept_reason' => null, 'ident_login_paused_days' => 0, 'ident_login_paused_on' => null, 'reopening_requested_at' => null, 'reopening_requested_by_id' => null, 'reopening_reason' => null]);

                return;
            }
            // Der Core entfernt den Vermerk nach der Sperre; die Frist zur Prüfung zählt ab seinem Beginn (GR11)
            $user->ident_rested_at ??= IdentAbsence::since($user);
            if ($user->ident_held === IdentHeld::LOCK) {
                $user->forceFill(['ident_held' => null, 'ident_held_at' => null]);
            }
        });
        // Wechsel der Hauptrolle oder Deaktivieren entzieht die Zusatzrolle «Auskunft» (Auflage 949): sie gilt für eine
        // Funktion. Protokolliert erst nach erfolgreichem Speichern.
        static::saving(function (User $user): void {
            if (! $user->exists || $user->subject_access_at === null) {
                return;
            }
            $via = match (true) {
                $user->isDirty('role') => 'role_changed',
                $user->isDirty('disabled_at') && $user->disabled_at !== null => 'deactivated',
                default => null,
            };
            if ($via !== null) {
                $user->subject_access_at = null;
                $user->subjectAccessRevokedVia = $via;
            }
        });
        static::deleting(fn (User $user) => TransitionAccesses::accountDeleting($user->id));
        static::deleted(function (User $user): void {
            IdentityLinks::forgetAccount($user->id);   // Verknüpfung mit Ident (#430)
            AccountManagement::forgetAccount($user->id);   // Vorgänge zum zweiten Faktor (#532)
        });
        static::saved(function (User $user): void {
            if ($user->wasChanged('disabled_at') && $user->disabled_at !== null) {
                AuditHoldArea::lock($user);
                RegistryAccounts::withdrawResets($user);
                IdentLinks::withdrawRelease($user);
            }
            if (IdentLinks::outdated($user)) {
                IdentLinks::dissolve($user);
            }
            if ($user->subjectAccessRevokedVia !== null) {
                AccountLog::record('subject_access.role_revoked', $user->organization_id, ['user_id' => $user->id, 'via' => $user->subjectAccessRevokedVia]);
                $user->subjectAccessRevokedVia = null;
            }
        });
    }

    /**
     * Zusatzrolle «Auskunft» wirksam: zugewiesen, Hauptrolle aus SUBJECT_ACCESS_BASE_ROLES (Verwaltung Sek, auch
     * Administration; nie Primar-Verwaltung oder «Alle Rollen», auch wenn subject_access_at gesetzt ist), keine Testperson.
     */
    public function hasSubjectAccess(): bool
    {
        return $this->subject_access_at !== null && ! $this->is_test_persona && in_array($this->role, self::SUBJECT_ACCESS_BASE_ROLES, true);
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

        if (! in_array($this->role, self::ROLES, true)) {
            return [];
        }

        return $this->hasSubjectAccess() ? [$this->role, self::SUBJECT_ACCESS] : [$this->role];
    }
}
