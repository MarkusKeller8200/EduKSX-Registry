<?php

namespace App\Jobs;

use App\Jobs\Middleware\InOrganization;
use App\Models\SignatureRequest;
use App\Signature\SignatureWorkflow;
use EduKSX\Core\Eloquent\StaleModel;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Dokument beim Signaturdienst löschen; Wartezeit bei Fehlern regelt der Ablauf (next_poll_at).
 * Nur IDs im Auftrag (Auflage 165): keine Adressen, Inhalte oder Tokens in der Warteschlange.
 */
final class DeleteRemoteDocument implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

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
            $workflow->deleteRemote($request);
        } catch (StaleModel) {
            // gleichzeitig geändert (Webhook und Abgleich): der nächste Abgleich übernimmt
        }
    }
}
