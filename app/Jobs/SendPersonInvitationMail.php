<?php

namespace App\Jobs;

use App\Jobs\Middleware\InOrganization;
use App\Mail\ParentPersonCodeMail;
use App\Mail\ParentPersonInvitationMail;
use App\Models\EmailDispatch;
use App\Models\ParentPersonInvitation;
use App\Support\MailRouting;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\Access\ParentAccessToken;
use App\Transition\Parents\Access\ParentOneTimeCode;
use App\Transition\Parents\ContactProtection;
use App\Transition\Parents\Second\PersonInvitations;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * E-Mails zur Einladung einer zweiten erziehungsberechtigten Person (#846, Auflage 2218): der Link an die eingeladene Person oder der Code
 * an die einladende. Der Auftrag ist verschlüsselt und trägt höchstens den Link, nie Code, Namen oder Adresse; er liest sie beim Senden
 * und prüft, ob die Einladung noch gilt.
 */
final class SendPersonInvitationMail implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public const INVITE = 'parent_person_invite';

    public const CODE = 'parent_person_code';

    public int $tries = 5;

    public function __construct(
        public readonly string $dispatchId,
        public readonly string $organizationId,
        public readonly string $invitationId,
        public readonly string $type,
        #[\SensitiveParameter]
        public readonly string $token,
    ) {}

    /** @return list<object> */
    public function middleware(): array
    {
        return [new InOrganization($this->organizationId)];
    }

    public function handle(): void
    {
        $dispatch = EmailDispatch::query()->inOrganization($this->organizationId)->find($this->dispatchId);
        if ($dispatch === null) {
            return;
        }
        $invitation = ParentPersonInvitation::query()->inOrganization($this->organizationId)->with(['access.guardian', 'access.student.round', 'student'])->find($this->invitationId);
        $invite = $this->type === self::INVITE;
        if ($invitation === null || ! PersonInvitations::usable($invitation)
            || ($invite && ! hash_equals((string) $invitation->token_hash, ParentAccessToken::hash($this->token)))
            || (! $invite && ! ParentAccessService::confirmed($invitation->access, $invitation->access->guardian))) {
            $dispatch->forceFill(['status' => 'failed', 'error_code' => 'skipped_stale'])->save();

            return;
        }
        $validUntil = $invitation->expires_at->copy()->setTimezone('Europe/Zurich')->format('d.m.Y');
        $guardian = $invitation->access->guardian;
        $mail = $invite
            ? new ParentPersonInvitationMail(url('/eltern/einladung').'#t='.$this->token, $validUntil)
            : new ParentPersonCodeMail($guardian->first_name, ParentOneTimeCode::format((string) $invitation->code), $validUntil);
        $mail->signedBy(ContactProtection::applies($invitation->student) ? null : $invitation->student->sending_municipality_id);
        $sent = Mail::to($invite ? (string) ($invitation->person['email'] ?? '') : trim((string) $guardian->email))->send($mail);
        $dispatch->forceFill([
            'status' => 'sent',
            'mailer' => MailRouting::currentMailer($mail),
            'sent_at' => now(),
            'smtp_message_id' => $sent !== null ? Str::limit($sent->getMessageId(), 250, '') : null,
            'error_code' => null,
        ])->save();
    }

    public function failed(?Throwable $exception): void
    {
        EmailDispatch::query()->inOrganization($this->organizationId)->whereKey($this->dispatchId)
            ->update(['status' => 'failed', 'error_code' => $exception !== null ? Str::limit(class_basename($exception), 60, '') : 'unknown']);
    }
}
