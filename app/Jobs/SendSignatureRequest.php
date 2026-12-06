<?php

namespace App\Jobs;

use App\Models\SignatureRequest;
use App\Signature\SignatureWorkflow;
use EduKSX\Core\Eloquent\StaleModel;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Signaturauftrag versenden (PDF neu erzeugen, Adressen frisch lesen). Ausdrücklich nach dem Commit (afterCommit).
 * Nur IDs im Auftrag (Auflage 138): keine Adressen, Inhalte oder Tokens in der Warteschlange.
 */
final class SendSignatureRequest implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(
        public readonly string $requestId,
        public readonly string $organizationId,
    ) {}

    public function handle(SignatureWorkflow $workflow): void
    {
        $request = SignatureRequest::query()->withoutGlobalScope('organization')
            ->where('organization_id', $this->organizationId)->find($this->requestId);
        if ($request === null) {
            return;
        }
        try {
            $workflow->send($request);
        } catch (StaleModel) {
            // gleichzeitig geändert (Webhook und Abgleich): der nächste Abgleich übernimmt
        }
    }

    /** Unerwarteter Fehler (z. B. PDF): Auftrag freigeben, damit erneut gesendet werden kann; nur fester Code. */
    public function failed(?Throwable $exception): void
    {
        SignatureRequest::query()->withoutGlobalScope('organization')
            ->where('organization_id', $this->organizationId)->whereKey($this->requestId)->where('status', 'prepared')
            ->update(['status' => 'failed', 'failure_code' => 'internal_error', 'next_poll_at' => null]);
    }
}
