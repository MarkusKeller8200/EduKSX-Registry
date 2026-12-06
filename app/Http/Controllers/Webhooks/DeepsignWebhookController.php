<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Jobs\PollSignatureRequest;
use App\Models\SignatureRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Webhook von Deepsign (#16, U23, Auflage 151): POST /webhooks/deepsign/{token}, ohne Sitzung und CSRF.
 * - Körper höchstens 64 KB, vor jeder Prüfung (413).
 * - Token im Pfad: gespeichert ist nur der SHA-256-Hash; HMAC-SHA256 über den Rohtext mit DEEPSIGN_WEBHOOK_SECRET
 *   (Kopf X-DeepSign-Signature-256, Hex, Präfix «sha256=» toleriert, Connectors Z5), zeitkonstant verglichen.
 * - Der Inhalt wird nie gespeichert, ausgewertet oder protokolliert: ein gültiger Aufruf stösst nur das Nachlesen an
 *   (PollSignatureRequest). Unbekanntes Token, falsche Signatur, beendeter Auftrag oder Wiederholung → 204 ohne Folgen.
 */
class DeepsignWebhookController extends Controller
{
    public function __invoke(Request $request, string $token): Response
    {
        $max = (int) config('registry.signature.webhook_max_bytes', 65536);
        if ((int) $request->headers->get('Content-Length', '0') > $max) {
            return response('', 413);
        }
        $body = $request->getContent();
        if (strlen($body) > $max) {
            return response('', 413);
        }
        $secret = (string) config('registry.signature.webhook_secret', '');
        if ($secret === '' || preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
            return response('', 204);
        }
        $signature = strtolower(trim((string) $request->headers->get('X-DeepSign-Signature-256', '')));
        if (str_starts_with($signature, 'sha256=')) {
            $signature = substr($signature, 7);
        }
        if (! hash_equals(hash_hmac('sha256', $body, $secret), $signature)) {
            return response('', 204);
        }
        $signatureRequest = SignatureRequest::query()->withoutGlobalScope('organization')
            ->where('webhook_token_hash', hash('sha256', $token))
            ->whereIn('status', ['sent', 'partially_signed', 'completed'])
            ->first(['id', 'organization_id']);
        if ($signatureRequest !== null) {
            PollSignatureRequest::dispatch($signatureRequest->id, $signatureRequest->organization_id);
        }

        return response('', 204);
    }
}
