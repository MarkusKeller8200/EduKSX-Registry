<?php

namespace App\Jobs;

use App\Jobs\Middleware\InOrganization;
use App\Models\SignatureRequest;
use App\Signature\SignatureWorkflow;
use EduKSX\Core\Eloquent\StaleModel;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Signaturauftrag versenden (PDF neu erzeugen, Adressen frisch lesen). Ausdrücklich nach dem Commit (afterCommit).
 * Nur IDs im Auftrag (Auflage 165): keine Adressen, Inhalte oder Tokens in der Warteschlange.
 */
final class SendSignatureRequest implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(
        public readonly string $requestId,
        public readonly string $organizationId,
    ) {}

    /** @return list<object> */
    public function middleware(): array
    {
        return [new InOrganization($this->organizationId)];
    }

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

    /**
     * Unerwarteter Fehler (z. B. PDF oder Absturz nach dem Anlegen beim Dienst): Auftrag freigeben, damit erneut gesendet
     * werden kann; nur fester Code. Ein bereits angelegtes Dokument hat SignatureWorkflow::send zurückgezogen bzw. zum
     * Löschen vermerkt (next_poll_at bleibt dann gesetzt).
     */
    public function failed(?Throwable $exception): void
    {
        SignatureRequest::query()->withoutGlobalScope('organization')
            ->where('organization_id', $this->organizationId)->whereKey($this->requestId)->whereIn('status', ['prepared', 'sending'])
            ->update(['status' => 'failed', 'failure_code' => 'internal_error', 'lock_version' => DB::raw('lock_version + 1'), 'updated_at' => now()]);
    }
}
