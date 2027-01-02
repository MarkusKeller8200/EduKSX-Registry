<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Transition\Access\GuestAccesses;
use App\Transition\Delivery\DeliveredState;
use App\Transition\Parents\Access\LoginWithoutLetter;
use App\Transition\Parents\AddressRelease;
use App\Transition\Parents\Pending\PendingSubmissions;
use EduKSX\Core\Data\RecordsDataChanges;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Elternzugang je Kind und erziehungsberechtigte Person (#224, Paket E1, Entscheid U55): nur Hashes und Zeitpunkte, nie
 * Adresse, Link oder Code im Klartext (App\Transition\Parents\Access\ParentAccessService). Gelöscht mit der Person,
 * dem Kind, bei «nicht eintretend» und beim Abschluss der Einschulung (Auflage 744).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_student_id
 * @property string $transition_guardian_id
 * @property string|null $email_hash
 * @property Carbon|null $email_confirmed_at
 * @property string|null $confirm_token_hash
 * @property Carbon|null $confirm_expires_at
 * @property Carbon|null $confirm_sent_at
 * @property string|null $guest_access_id Zugang in eduksx/core (#440): Link, Codes, Fehlversuche, Sitzung
 * @property string|null $link_token_hash derselbe Hash wie im Core, findet den Eintrag zum Link
 * @property Carbon|null $link_expires_at
 * @property Carbon|null $link_sent_at
 * @property Carbon|null $code_issued_at
 * @property Carbon|null $code_expires_at bis wann der Code vom Brief gilt
 * @property Carbon|null $code_issued_by_office_at wann die Verwaltung den geltenden Code gedruckt hat (#916)
 * @property int $failed_attempts
 * @property Carbon|null $locked_at
 * @property Carbon|null $revoked_at
 * @property Carbon|null $last_used_at
 * @property int $session_version
 * @property Carbon|null $no_access_at
 * @property Carbon|null $personal_data_confirmed_at
 * @property array<string, string>|null $confirmed_areas Bereich der Angaben → Zeitpunkt der Prüfung (#841)
 * @property Carbon|null $contact_shared_at Name und E-Mail-Adresse für die andere Person freigegeben (#841)
 * @property Carbon|null $invited_at
 * @property Carbon|null $class_announced_at zuletzt über die Klassenzuteilung benachrichtigt (#739)
 * @property Carbon|null $talk_mail_at Mail mit dem Datum des Standortgesprächs ausgelöst (#744)
 * @property Carbon|null $talk_mail_for Datum, das diese Mail nannte
 * @property Carbon|null $invited_for
 * @property Carbon|null $appointment_mail_at Terminbestätigung mit ICS ausgelöst (#292)
 * @property Carbon|null $appointment_mail_for Termin, für den die Bestätigung ausgelöst wurde
 * @property string|null $appointment_mail_key HMAC über Zeit und Ort des bestätigten Termins
 * @property string $login_mode «letter» (Code vom Brief) oder «mail» (Einmalcode auf Anforderung, #745)
 * @property Carbon|null $login_mode_confirmed_at wann die Klassenlehrperson die Angaben der Person bestätigt hat
 * @property Carbon|null $login_mode_reset_at wann die Verwaltung zuletzt auf Brief zurückgestellt hat
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read TransitionStudent $student
 * @property-read TransitionGuardian $guardian
 */
class ParentAccess extends Model
{
    use BelongsToOrganization, HasUuids, RecordsDataChanges;

    /** @var list<string> Alle Änderungen nur über den Dienst (forceFill) */
    protected $fillable = [];

    /** @var list<string> Hashes nie in Ausgaben des Modells */
    protected $hidden = ['email_hash', 'confirm_token_hash', 'link_token_hash', 'code_hash', 'otp_hash', 'otp_challenge_hash'];

    /** @var array<string, mixed> */
    protected $attributes = ['failed_attempts' => 0, 'session_version' => 0, 'login_mode' => 'letter', 'lock_version' => 0];

    protected static function booted(): void
    {
        // «kein Elternzugang» wirkt wie der Schutz (#874, Auflage 2229)
        static::saved(function (self $access): void {
            if ($access->no_access_at !== null && ($access->wasRecentlyCreated || $access->wasChanged('no_access_at'))) {
                AddressRelease::forget($access->transition_student_id);
                DeliveredState::keepProtection($access->transition_student_id);
            }
            // zurück auf Brief, auch bei neuer Adresse, Widerruf und «kein Elternzugang»: Unbestätigtes gilt nie (#1046)
            if ($access->wasChanged('login_mode') && $access->login_mode !== LoginWithoutLetter::MAIL) {
                PendingSubmissions::forget($access);
            }
        });
        static::deleting(function (self $access): void {
            // zuerst die Zeile der Registry, wie überall: sonst droht in PostgreSQL eine Verklemmung
            self::query()->whereKey($access->id)->lockForUpdate()->value('id');
            GuestAccesses::forget($access->guest_access_id);
        });
    }

    /** Gilt ein Code vom Brief? Er endet spätestens mit dem Zugang im Core. */
    public function hasCode(): bool
    {
        return $this->code_issued_at !== null && $this->code_expires_at !== null && $this->code_expires_at->isFuture();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'email_confirmed_at' => 'datetime',
            'confirm_expires_at' => 'datetime',
            'confirm_sent_at' => 'datetime',
            'link_expires_at' => 'datetime',
            'link_sent_at' => 'datetime',
            'code_issued_at' => 'datetime',
            'code_issued_by_office_at' => 'datetime',
            'code_expires_at' => 'datetime',
            'failed_attempts' => 'integer',
            'locked_at' => 'datetime',
            'revoked_at' => 'datetime',
            'last_used_at' => 'datetime',
            'session_version' => 'integer',
            'no_access_at' => 'datetime',
            'personal_data_confirmed_at' => 'datetime',
            'confirmed_areas' => 'array',
            'contact_shared_at' => 'datetime',
            'invited_at' => 'datetime',
            'invited_for' => 'datetime',
            'class_announced_at' => 'datetime',
            'talk_mail_at' => 'datetime',
            'talk_mail_for' => 'date',
            'appointment_mail_at' => 'datetime',
            'appointment_mail_for' => 'datetime',
            'login_mode_confirmed_at' => 'datetime',
            'login_mode_reset_at' => 'datetime',
            'lock_version' => 'integer',
        ];
    }

    /** @return BelongsTo<TransitionStudent, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(TransitionStudent::class, 'transition_student_id');
    }

    /** @return BelongsTo<TransitionGuardian, $this> */
    public function guardian(): BelongsTo
    {
        return $this->belongsTo(TransitionGuardian::class, 'transition_guardian_id');
    }
}
