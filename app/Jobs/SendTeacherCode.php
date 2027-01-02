<?php

namespace App\Jobs;

use App\Jobs\Middleware\InOrganization;
use App\Mail\OneTimeCodeMail;
use App\Models\AccessLink;
use App\Models\EmailDispatch;
use App\Support\MailRouting;
use App\Transition\Access\InvitationService;
use App\Transition\Access\OneTimeCodes;
use EduKSX\Core\Access\GuestAccess;
use EduKSX\Core\Access\GuestStep;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Einmalcode an die Klassenlehrperson senden (#440): Der Code entsteht erst hier, in der Warteschlange liegt nur seine Referenz im Core.
 * Zugang und Einschulung werden vor dem Erzeugen nochmals geprüft; sonst geht nichts hinaus.
 */
final class SendTeacherCode implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(
        public readonly string $dispatchId,
        public readonly string $organizationId,
        public readonly string $codeId,
        public readonly bool $step,
    ) {}

    /** @return list<object> */
    public function middleware(): array
    {
        return [new InOrganization($this->organizationId)];
    }

    public function handle(): void
    {
        $dispatch = EmailDispatch::query()->inOrganization($this->organizationId)->find($this->dispatchId);
        // Wiederholung nach dem Versand: Ein neuer Code entwertete den zugestellten
        if ($dispatch === null || $dispatch->status === 'sent') {
            return;
        }
        $link = AccessLink::query()->inOrganization($this->organizationId)->find($dispatch->access_link_id);
        $code = $link !== null && InvitationService::open($link)
            ? ($this->step ? GuestStep::draw($this->codeId) : GuestAccess::draw($this->codeId)) : null;
        if ($link === null || $code === null) {
            $dispatch->forceFill(['status' => 'failed', 'error_code' => $link?->transitionClass->round->isHeld() === true ? 'round_held' : 'skipped_stale'])->save();

            return;
        }
        $mail = (new OneTimeCodeMail(OneTimeCodes::format($code), OneTimeCodes::minutes()))->signedBy($link->transitionClass->sending_municipality_id);
        $sent = Mail::to($dispatch->recipient_email)->send($mail);
        // Die Mail ist draussen: Ein Fehler beim Festhalten darf keinen zweiten Code auslösen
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
    }
}
