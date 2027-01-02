<?php

namespace App\Jobs;

use App\Jobs\Middleware\InOrganization;
use App\Mail\LeadCodeMail;
use App\Mail\MailWaiting;
use App\Mail\TeacherCodeMail;
use App\Models\EmailDispatch;
use App\Models\TransitionAssignmentProposal;
use App\Models\TransitionClaim;
use App\Models\TransitionLeadBinding;
use App\Models\TransitionLeadInvitation;
use App\Models\TransitionRound;
use App\Support\MailRouting;
use App\Transition\Access\TransitionAccesses;
use App\Transition\Access\TransitionCodes;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Mail mit dem Code zum Einlösen bei EduKSX-Ident an eine vorgeschlagene Lehrperson oder an die eingeladene Leitung einer Gemeinde (#510 Pakete
 * 6e und 6h). Der Code steht nur in diesem verschlüsselten Auftrag. Gesendet wird nur,
 * solange der Vorschlag genau diesen Code führt (Auflagen 1516, 1543): Abgelehnt, zurückgezogen, verfallen oder ersetzt heisst verworfen. Ein
 * endgültig gescheiterter Auftrag bleibt nicht in der Liste der gescheiterten liegen, sonst überlebte der Code dort den Vorschlag. Die Adresse
 * einer Leitung steht nur verschlüsselt an der Einladung, im Versandprotokoll gekürzt (Auflage 1545).
 */
final class SendTransitionCode implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    /** Sekunden bis zum nächsten Versuch */
    private const WAIT = [60, 300, 900, 1800];

    public int $tries = 6;

    public function __construct(
        public readonly string $dispatchId,
        public readonly string $organizationId,
        public readonly string $proposalId,
        public readonly string $claimId,
        public readonly TeacherCodeMail|LeadCodeMail $mailable,
    ) {}

    /** @return list<object> */
    public function middleware(): array
    {
        return [new InOrganization($this->organizationId)];
    }

    public function handle(): void
    {
        $dispatch = EmailDispatch::query()->inOrganization($this->organizationId)->find($this->dispatchId);
        if ($dispatch === null || $dispatch->status !== 'queued') {
            return;
        }
        if (! $this->current() || ! TransitionCodes::active()
            || TransitionRound::query()->inOrganization($this->organizationId)->find($dispatch->transition_round_id)?->isAccessible() !== true) {
            $dispatch->forceFill(['status' => 'failed', 'error_code' => 'proposal_ended'])->save();

            return;
        }
        $recipient = $this->mailable instanceof LeadCodeMail ? (string) $this->invitation()->first()?->email : $dispatch->recipient_email;
        try {
            $sent = Mail::to($recipient)->send($this->mailable);
        } catch (MailWaiting $e) {
            throw $e;   // wartet auf die Anmeldung des Versandkontos (#1071)
        } catch (Throwable $e) {
            $wait = self::WAIT[$this->attempts() - 1] ?? null;
            $wait === null || $this->job === null
                ? $dispatch->forceFill(['status' => 'failed', 'error_code' => Str::limit(class_basename($e), 60, '')])->save()
                : $this->release($wait);

            return;
        }
        // Die Mail ist draussen: Ein Fehler beim Festhalten darf sie nicht ein zweites Mal senden
        rescue(fn () => $dispatch->forceFill([
            'status' => 'sent',
            'mailer' => MailRouting::currentMailer($this->mailable),
            'sent_at' => now(),
            'smtp_message_id' => $sent !== null ? Str::limit($sent->getMessageId(), 250, '') : null,
            'error_code' => null,
        ])->save());
        rescue(fn () => ($this->mailable instanceof LeadCodeMail ? $this->invitation() : $this->proposal())->update(['mail_sent_at' => now()]));
    }

    public function failed(?Throwable $exception): void
    {
        EmailDispatch::query()->inOrganization($this->organizationId)->whereKey($this->dispatchId)
            ->update(['status' => 'failed', 'error_code' => $exception !== null ? Str::limit(class_basename($exception), 60, '') : 'unknown']);
    }

    /** Gilt der Vorschlag noch mit genau diesem Code, und ist die Leitung weiter berechtigt? Ein vorgemerkter Code wird gerade gelöscht. */
    private function current(): bool
    {
        $claims = TransitionClaim::query()->inOrganization($this->organizationId)->whereNotNull('next_attempt_at')->select('id');

        return $this->mailable instanceof LeadCodeMail ? $this->invitation()->whereIn('transition_claim_id', $claims)->exists() : $this->proposal()
            ->whereIn('transition_claim_id', $claims)
            ->whereIn('transition_lead_binding_id', TransitionAccesses::usable(TransitionLeadBinding::query()->inOrganization($this->organizationId))->select('id'))
            ->exists();
    }

    /** @return Builder<TransitionAssignmentProposal> */
    private function proposal(): Builder
    {
        return TransitionAssignmentProposal::query()->inOrganization($this->organizationId)->whereKey($this->proposalId)
            ->where('transition_claim_id', $this->claimId)->where('expires_at', '>', now());
    }

    /** @return Builder<TransitionLeadInvitation> */
    private function invitation(): Builder
    {
        return TransitionLeadInvitation::query()->inOrganization($this->organizationId)->whereKey($this->proposalId)
            ->where('transition_claim_id', $this->claimId)->where('expires_at', '>', now());
    }
}
