<?php

namespace App\Jobs;

use App\Jobs\Middleware\InOrganization;
use App\Models\SignatureRequest;
use App\Signature\SignatureWorkflow;
use EduKSX\Core\Eloquent\StaleModel;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Signiertes PDF abholen, Prüfsumme (X-Sha256) prüfen und verschlüsselt ablegen (Auflage 152).
 * Nur IDs im Auftrag (Auflage 165): keine Adressen, Inhalte oder Tokens in der Warteschlange.
 */
final class FetchSignedDocument implements ShouldQueue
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
            $workflow->fetch($request);
        } catch (StaleModel) {
            // gleichzeitig geändert (Webhook und Abgleich): der nächste Abgleich übernimmt
        }
    }
}
