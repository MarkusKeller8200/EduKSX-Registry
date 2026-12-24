<?php

namespace App\Jobs;

use App\Jobs\Middleware\InOrganization;
use App\Models\EmailDispatch;
use App\Models\TransitionRound;
use App\Support\MailRouting;
use Illuminate\Contracts\Mail\Mailable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Versand der Mails an Klassenlehrpersonen über die Warteschlange. Der Auftrag ist verschlüsselt (Link bzw. Code
 * stehen sonst im Klartext in der Tabelle jobs); das Versandprotokoll hält nur Art, Empfänger, Stand und Versandweg
 * fest (Mailer nach dem Übernehmen der Verbindungen von eduksx/core, #107; nie Host oder Zugangsdaten).
 */
final class SendTransitionMail implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(
        public readonly string $dispatchId,
        public readonly string $organizationId,
        public readonly Mailable $mailable,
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
        // Auftrag aus einer zurückgespielten Sicherung: verwerfen, nicht aufschieben (Auflage 1534)
        if (TransitionRound::query()->inOrganization($this->organizationId)->find($dispatch->transition_round_id)?->isHeld()) {
            $dispatch->forceFill(['status' => 'failed', 'error_code' => 'round_held'])->save();

            return;
        }
        $sent = Mail::to($dispatch->recipient_email)->send($this->mailable);
        $dispatch->forceFill([
            'status' => 'sent',
            'mailer' => MailRouting::currentMailer($this->mailable),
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
