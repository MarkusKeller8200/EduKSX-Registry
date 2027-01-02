<?php

namespace App\Jobs;

use App\Jobs\Middleware\InOrganization;
use App\Mail\ParentAccessMail;
use App\Mail\ParentAppointmentMail;
use App\Mail\ParentBookingMail;
use App\Mail\ParentClassMail;
use App\Mail\ParentConfirmMail;
use App\Mail\ParentInvitationMail;
use App\Mail\ParentOneTimeCodeMail;
use App\Mail\ParentTalkDateMail;
use App\Models\EmailDispatch;
use App\Models\ParentAccess;
use App\Support\MailRouting;
use App\Support\Organization;
use App\Transition\ClassAssignment\ClassAnnouncement;
use App\Transition\Parents\Access\LoginWithoutLetter;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\Access\ParentAccessToken;
use App\Transition\Parents\Access\ParentOneTimeCode;
use App\Transition\Parents\ContactProtection;
use App\Transition\Parents\Info\ClassParentInfos;
use App\Transition\Parents\Invitations\ParentInvitations;
use App\Transition\Parents\Slots\AppointmentConfirmations;
use App\Transition\Parents\Slots\AppointmentSight;
use App\Transition\Parents\Slots\ConversationSlots;
use App\Transition\Process\ConversationAppointments;
use App\Transition\Process\TalkDateMails;
use EduKSX\Core\Access\GuestAccess;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Versand einer Mail des Elternzugangs (#224, Auflage 740). Der Auftrag ist verschlüsselt (er trägt das Token des
 * Links); er enthält keine Adresse. Beim Ausführen liest er die Adresse frisch bei der Person und prüft erneut:
 * Schalter an, Zugang besteht, kein Widerruf, kein Vermerk «kein Elternzugang», Kind eintretend, Einschulung offen,
 * Token noch das aktuelle (sonst ist eine neuere Mail unterwegs) und Adresse unverändert (Bestätigung: gleicher HMAC
 * wie beim Auslösen; Zugangslink: Adresse bestätigt). Sonst wird nichts gesendet; Versandprotokoll «failed» mit Grund
 * `skipped_<grund>`, Sicherheitsprotokoll nur mit IDs.
 *
 * Einladung (#226 E3, `parent_invitation`): wie der Zugangslink (gleiches Token, Adresse bestätigt), Termin frisch aus
 * der Planung (nur Datum und Zeit, kein Ort); `variant` «changed» für «Der Termin hat sich geändert».
 * Terminbestätigung (#292 L6, `parent_appointment`): ohne Token und Link, nur an eine bestätigte Adresse, mit ICS; nur
 * solange der Termin dem bestätigten entspricht (sonst «stale»).
 * Buchung (#227 E4, `parent_booking`): ohne Token und Link, nur an eine bestätigte Adresse; `variant` «booked» (Termin
 * frisch aus der Planung, fehlt er inzwischen, wird nichts gesendet) bzw. «cancelled».
 * Einmalcode (#322, RO21 b, `parent_one_time_code`): `token` ist nur die Referenz des Codes im Core, nie ein Code. Er entsteht erst beim
 * Senden ({@see GuestAccess::draw()}), solange er der aktuelle und nicht abgelaufen ist (sonst «stale»); ein Wiederholungslauf erzeugt einen
 * neuen (Auflage 4). Nur mit nutzbarem Zugang und bestätigter Adresse.
 * Klassenzuteilung (#739, `parent_class`): wie der Zugangslink, nur solange sie im Elternzugang sichtbar und für dieses Kind nicht
 * zurückgehalten ist (sonst «stale»).
 * Datum des Standortgesprächs (#744, `parent_talk_date`): ohne Token und Link, nur an eine bestätigte Adresse und nicht bei gesperrtem
 * Zugang; `variant` = Datum, nur solange es noch das geplante und mitteilbar ist (sonst «stale»).
 */
final class SendParentMail implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public const EMAIL_CONFIRM = 'parent_email_confirm';

    public const ACCESS_LINK = 'parent_access_link';

    public const INVITATION = 'parent_invitation';

    public const BOOKING = 'parent_booking';

    /** Terminbestätigung mit Kalenderdatei (#292 L6) */
    public const APPOINTMENT = 'parent_appointment';

    /** Einmalcode je Anmeldung (#322, RO21 b) */
    public const ONE_TIME_CODE = 'parent_one_time_code';

    /** Klassenzuteilung im Elternzugang (#739) */
    public const CLASS_ANNOUNCEMENT = 'parent_class';

    /** Datum des Standortgesprächs (#744) */
    public const TALK_DATE = 'parent_talk_date';

    /** Varianten der Buchungsmail */
    public const BOOKED = 'booked';

    public const CANCELLED = 'cancelled';

    public int $tries = 5;

    /** Absage (#1074): Diese Person hatte gebucht oder ihn vereinbart. Der Termin ist beim Versand schon gelöscht. Nicht im Konstruktor, damit bereits eingereihte Aufträge gelten. */
    public bool $own = false;

    public function __construct(
        public readonly string $dispatchId,
        public readonly string $organizationId,
        public readonly string $accessId,
        public readonly string $type,
        #[\SensitiveParameter]
        public readonly string $token,
        public readonly string $variant = '',
        bool $own = false,
    ) {
        $this->own = $own;
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [new InOrganization($this->organizationId)];
    }

    public function handle(): void
    {
        $dispatch = EmailDispatch::query()->inOrganization($this->organizationId)->find($this->dispatchId);
        // Einmalcode nach dem Versand wiederholt: Ein neuer Code entwertete den zugestellten
        if ($dispatch === null || ($this->type === self::ONE_TIME_CODE && $dispatch->status === 'sent')) {
            return;
        }
        /** @var ParentAccess|null $access */
        $access = ParentAccess::query()->inOrganization($this->organizationId)->with(['guardian', 'student.round', 'student.conversationAppointment'])
            ->find($this->accessId);
        $reason = $this->skipReason($access);
        if ($reason !== null || $access === null) {
            $this->skip($dispatch, $reason ?? 'access');

            return;
        }
        $email = trim((string) $access->guardian->email);
        $code = '';
        if ($this->type === self::ONE_TIME_CODE) {
            $code = GuestAccess::draw($this->token);
            if ($code === null) {
                $this->skip($dispatch, 'stale');

                return;
            }
        }
        // ohne Brief (#745): Hinweis auf den Code auf Anforderung, kein eigener Text der Klassenlehrperson
        $withoutLetter = LoginWithoutLetter::applies($access);
        $validUntil = $access->link_expires_at?->copy()->setTimezone('Europe/Zurich')->format('d.m.Y') ?? '';
        // ein Termin, von dem diese Person nichts erfahren soll (#1074): wie ohne freie Termine
        $hidden = AppointmentSight::hidden($access->student, $access->guardian);
        $mail = match ($this->type) {
            self::EMAIL_CONFIRM => new ParentConfirmMail($access->guardian->first_name, url('/eltern/adresse').'#t='.$this->token, (int) config('registry.parents.confirm_hours', 72)),
            self::BOOKING => new ParentBookingMail($access->guardian->first_name, ParentInvitations::appointmentText($access->student, $access->guardian, false), $this->variant === self::CANCELLED, ConversationAppointments::changeHours(),
                $this->variant === self::CANCELLED ? null : AppointmentConfirmations::ics($access, withPlace: false, neutral: $withoutLetter), $withoutLetter,
                self::waiverLifted($access)),
            self::INVITATION => ! $access->guardian->parental()
                // nur der Link: Termin und Wahl des Termins sind für Erziehungsberechtigte (#877)
                ? new ParentAccessMail($access->guardian->first_name, url('/eltern').'#t='.$this->token, $validUntil, $withoutLetter)
                : new ParentInvitationMail($access->guardian->first_name, url('/eltern').'#t='.$this->token, $validUntil, ParentInvitations::appointmentText($access->student, $access->guardian, false), $this->variant === ParentInvitations::CHANGED && ! $hidden,
                    // ohne Termin: «online wählen» nur, wenn freie Fenster freigegeben sind (sonst neutral)
                    ! $hidden && ! LoginWithoutLetter::bookingLocked($access) && ConversationSlots::freeCount($access->student->transition_class_id, $this->organizationId) > 0,
                    // Betreff und Einleitung der KLP (#291 L5) frisch beim Senden; Hinweis auf die Zuteilung nur mit Freigabe (#294)
                    $withoutLetter ? ['subject' => null, 'intro' => null] : ClassParentInfos::texts($access->student->transition_class_id),
                    ! $withoutLetter && ClassParentInfos::provisionalReleasedFor($access->student), $withoutLetter),
            self::APPOINTMENT => new ParentAppointmentMail($access->guardian->first_name, (string) ParentInvitations::appointmentText($access->student, $access->guardian, true),
                (string) AppointmentConfirmations::ics($access, neutral: $withoutLetter), $withoutLetter),
            self::ONE_TIME_CODE => new ParentOneTimeCodeMail($access->guardian->first_name, ParentOneTimeCode::format($code), ParentOneTimeCode::minutes(), $withoutLetter),
            // ohne Brief nennt die Mail weder Klasse noch Zuteilung (#1046, RO21 c)
            self::CLASS_ANNOUNCEMENT => $withoutLetter ? new ParentAccessMail($access->guardian->first_name, url('/eltern').'#t='.$this->token, $validUntil, true) : new ParentClassMail($access->guardian->first_name, url('/eltern').'#t='.$this->token, $validUntil),
            self::TALK_DATE => new ParentTalkDateMail($access->guardian->first_name, TalkDateMails::label($this->variant)),
            default => new ParentAccessMail($access->guardian->first_name, url('/eltern').'#t='.$this->token, $validUntil, $withoutLetter),
        };
        // Signatur der Schulverwaltung Primar der Gemeinde des Kindes (#315)
        $mail->signedBy(ContactProtection::applies($access->student) ? null : $access->student->sending_municipality_id);
        $sent = Mail::to($email)->send($mail);
        // Die Mail ist draussen: Ein Fehler beim Festhalten darf sie nicht nochmals senden
        rescue(fn () => $dispatch->forceFill([
            'status' => 'sent',
            'mailer' => MailRouting::currentMailer($mail),
            'sent_at' => now(),
            'smtp_message_id' => $sent !== null ? Str::limit($sent->getMessageId(), 250, '') : null,
            'error_code' => null,
        ])->save());
    }

    public function failed(?Throwable $exception): void
    {
        EmailDispatch::query()->inOrganization($this->organizationId)->whereKey($this->dispatchId)
            ->update(['status' => 'failed', 'error_code' => $exception !== null ? Str::limit(class_basename($exception), 60, '') : 'unknown']);
        if ($this->type === self::CLASS_ANNOUNCEMENT) {
            Organization::run($this->organizationId, fn () => ClassAnnouncement::notSent($this->accessId, $this->token));
        }
        if ($this->type === self::TALK_DATE) {
            Organization::run($this->organizationId, fn () => TalkDateMails::parentNotSent($this->accessId, $this->variant));
        }
    }

    /** Hinweis auf einen aufgehobenen Verzicht; bei geschützten Kontaktangaben erfährt davon nur die Klassenlehrperson (#1074) */
    private static function waiverLifted(ParentAccess $access): bool
    {
        $appointment = $access->student->conversationAppointment;

        return $appointment !== null && $appointment->waiver_lifted && ! AppointmentSight::limited($appointment, $access->student);
    }

    /** Grund, warum nicht (mehr) gesendet werden darf; null = senden. */
    private function skipReason(?ParentAccess $access): ?string
    {
        if (! ParentAccessService::enabled()) {
            return 'disabled';
        }
        if ($access === null) {
            return 'access';
        }
        if ($access->revoked_at !== null || $access->no_access_at !== null || ! ParentAccessService::studentOpen($access->student)) {
            return 'revoked';
        }
        // Vermerk «keine Zustellung» (#327, Auflage 1236): keine Mail an diese Person, auch nicht bereits eingereihte
        if (! ParentAccessService::validEmail($access->guardian->email) || $access->guardian->blocked()) {
            return 'address';
        }
        // nur informationsberechtigt (#877): keine Mail zum Termin, auch nicht eine schon eingereihte
        if (in_array($this->type, [self::APPOINTMENT, self::BOOKING, self::TALK_DATE], true) && ! $access->guardian->parental()) {
            return 'address';
        }
        if ($this->type === self::APPOINTMENT) {
            // nur der Termin, für den die Bestätigung ausgelöst wurde; geändert oder gelöscht = nichts senden
            $current = AppointmentSight::of($access->student, $access->guardian);
            if ($current === null || $access->appointment_mail_key === null || ! hash_equals($access->appointment_mail_key, AppointmentConfirmations::key($current))) {
                return 'stale';
            }

            return ParentAccessService::confirmed($access, $access->guardian) ? null : 'address';
        }
        if ($this->type === self::TALK_DATE) {
            if ($access->locked_at !== null || LoginWithoutLetter::applies($access) || TalkDateMails::date($access->student) !== $this->variant || $access->talk_mail_for?->toDateString() !== $this->variant
                || $access->student->form === null || ! AppointmentSight::seesTalk($access->student->form, $access->guardian, $access->student)) {
                return 'stale';
            }

            return ParentAccessService::confirmed($access, $access->guardian) ? null : 'address';
        }
        if ($this->type === self::BOOKING) {
            // nie bei einer Sperre (RO21 c), auch wenn sie erst nach dem Einreihen kam
            if ($access->locked_at !== null || ($this->variant !== self::CANCELLED && AppointmentSight::of($access->student, $access->guardian) === null)) {
                return 'stale';
            }
            // Schutz nach der Absage gesetzt: nur an die Person, die gebucht hatte (#1074)
            if ($this->variant === self::CANCELLED && ! $this->own && ContactProtection::applies($access->student)) {
                return 'stale';
            }

            return ParentAccessService::confirmed($access, $access->guardian) ? null : 'address';
        }
        if ($this->type === self::ONE_TIME_CODE) {
            if (! ParentAccessService::confirmed($access, $access->guardian)) {
                return 'address';
            }

            // ob der Code noch der aktuelle ist, entscheidet der Core beim Erzeugen
            return $access->locked_at !== null ? 'stale' : (ParentAccessService::usable($access) ? null : 'revoked');
        }
        $hash = ParentAccessToken::hash($this->token);
        if ($this->type === self::EMAIL_CONFIRM) {
            if ($access->confirm_token_hash === null || ! hash_equals($access->confirm_token_hash, $hash) || $access->confirm_expires_at?->isPast() === true) {
                return 'stale';
            }

            return $access->email_hash !== null && hash_equals($access->email_hash, ParentAccessService::emailHash((string) $access->guardian->email))
                ? null : 'address';
        }
        if (in_array($this->type, [self::ACCESS_LINK, self::INVITATION, self::CLASS_ANNOUNCEMENT], true)) {
            if ($access->link_token_hash === null || ! hash_equals($access->link_token_hash, $hash)) {
                return 'stale';
            }
            if (LoginWithoutLetter::blocked($access, $access->guardian)) {
                return 'revoked';
            }
            if ($this->type === self::CLASS_ANNOUNCEMENT
                && (! ClassAnnouncement::open($access->student->round) || ClassAnnouncement::forParents($access->student) === null)) {
                return 'stale';
            }

            return ParentAccessService::confirmed($access, $access->guardian) ? null : 'address';
        }

        return 'type';
    }

    private function skip(EmailDispatch $dispatch, string $reason): void
    {
        $dispatch->forceFill(['status' => 'failed', 'error_code' => 'skipped_'.$reason])->save();
        if ($this->type === self::CLASS_ANNOUNCEMENT) {
            ClassAnnouncement::notSent($this->accessId, $this->token);
        }
        if ($this->type === self::TALK_DATE) {
            TalkDateMails::parentNotSent($this->accessId, $this->variant);
        }
        SecurityLog::record('parent_access.mail_skipped', $this->organizationId, [
            'parent_access_id' => $this->accessId,
            'type' => $this->type,
            'reason' => $reason,
        ]);
    }
}
