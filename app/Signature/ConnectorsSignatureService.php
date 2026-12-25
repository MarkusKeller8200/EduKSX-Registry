<?php

namespace App\Signature;

use App\Support\ConnectorsResponse;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Treiber «connectors»: Deepsign-API in EduKSX-Connectors (`apis/deepsign`, Vertrag 2.0, Pfade
 * englisch unter /api/v1, Felder wie bisher): POST /api/v1/documents (multipart datei + auftrag),
 * GET …/documents/{id}, GET …/documents/{id}/signed (X-Sha256), POST …/documents/{id}/withdraw,
 * DELETE …/documents/{id}; Schlüssel im Kopf X-API-Key; schreibende Aufrufe mit
 * ?probelauf=true, solange registry.signature.dry_run gilt (Vorgabe ausserhalb Produktion).
 *
 * Positionen: FormPdf rechnet in Millimetern ab der linken oberen Ecke; Deepsign erwartet nach Annahme PDF-Punkte
 * (1/72 Zoll) mit demselben Nullpunkt – Umrechnung mm × 72 / 25,4. ZU PRÜFEN am Testkonto (Connectors Z3).
 *
 * Keine Rohantworten, Adressen oder Inhalte in Ausnahmen oder Protokollen (Auflage 165): Fehler werden auf feste
 * Codes abgebildet (SignatureException), die HTTP-Ausnahmen von Laravel (mit Antworttext) werden nicht verwendet.
 */
final class ConnectorsSignatureService implements SignatureService
{
    private const ID_PATTERN = '/^[A-Za-z0-9-]{1,64}$/';

    private const POINTS_PER_MM = 72 / 25.4;

    private const STATUS = [
        'entwurf' => 'draft', 'zur_unterschrift' => 'in_progress', 'unterschrieben' => 'signed',
        'zurueckgezogen' => 'withdrawn', 'abgelehnt' => 'rejected',
    ];

    private const SIGNEE_STATUS = [
        'wartet' => 'waiting', 'eingeladen' => 'invited', 'in_bearbeitung' => 'in_progress',
        'unterschrieben' => 'signed', 'abgelehnt' => 'rejected',
    ];

    public function __construct(
        private readonly string $baseUrl,
        private readonly string $apiKey,
        private readonly bool $dryRun,
        private readonly int $timeout = 60,
    ) {}

    public function provider(): string
    {
        return 'connectors';
    }

    public function create(SignatureDocument $document): CreatedDocument
    {
        $order = [
            'titel' => $document->title,
            'referenz' => $document->reference,
            'modus' => 'advanced',
            'rechtsraum' => 'zertes',
            'starten' => true,
            'unterzeichnende' => array_map(fn (SigneeInput $s): array => [
                'email' => $s->email,
                'reihenfolge' => $s->order,
                'position' => [
                    'seite' => $s->position->page,
                    'x' => self::points($s->position->x),
                    'y' => self::points($s->position->y),
                    'breite' => self::points($s->position->width),
                    'hoehe' => self::points($s->position->height),
                ],
            ], $document->signees),
        ];
        if ($document->webhookUrl !== null) {
            $order['webhook_url'] = $document->webhookUrl;
        }
        $response = $this->call(fn (PendingRequest $http): Response => $http
            ->attach('datei', $document->pdf, 'dokument.pdf', ['Content-Type' => 'application/pdf'])
            ->post($this->write('/api/v1/documents'), ['auftrag' => (string) json_encode($order, JSON_UNESCAPED_UNICODE)]));
        if ($response->status() === 200 && $response->json('probelauf') === true) {
            throw new SignatureException('dry_run');
        }
        if ($response->status() !== 201) {
            throw $response->status() === 409 ? new SignatureException('incomplete') : SignatureException::fromStatus($response->status());
        }
        $id = $response->json('dokument_id');
        if (! is_string($id) || preg_match(self::ID_PATTERN, $id) !== 1 || $response->json('vollstaendig') !== true) {
            throw new SignatureException('invalid_response');
        }
        $refs = array_fill(0, count($document->signees), null);
        foreach ((array) $response->json('unterzeichnende', []) as $signee) {
            $nr = is_array($signee) ? (int) ($signee['nr'] ?? 0) : 0;
            $ref = is_array($signee) ? ($signee['signee_id'] ?? null) : null;
            if ($nr >= 1 && $nr <= count($refs) && is_string($ref) && preg_match(self::ID_PATTERN, $ref) === 1) {
                $refs[$nr - 1] = $ref;
            }
        }

        return new CreatedDocument($id, array_values($refs));
    }

    public function status(string $documentId): RemoteStatus
    {
        $response = $this->call(fn (PendingRequest $http): Response => $http->get('/api/v1/documents/'.self::id($documentId)));
        if ($response->status() !== 200) {
            throw SignatureException::fromStatus($response->status());
        }
        $status = self::STATUS[(string) $response->json('status')] ?? null;
        if ($status === null) {
            throw new SignatureException('invalid_response');
        }
        $signees = [];
        foreach ((array) $response->json('unterzeichnende', []) as $signee) {
            $ref = is_array($signee) ? ($signee['signee_id'] ?? null) : null;
            if (is_string($ref) && preg_match(self::ID_PATTERN, $ref) === 1) {
                $signees[$ref] = self::SIGNEE_STATUS[(string) ($signee['status'] ?? '')] ?? 'invited';
            }
        }

        return new RemoteStatus($status, $signees);
    }

    public function download(string $documentId): string
    {
        $response = $this->call(fn (PendingRequest $http): Response => $http->accept('application/pdf')->get('/api/v1/documents/'.self::id($documentId).'/signed'));
        if ($response->status() !== 200) {
            throw SignatureException::fromStatus($response->status());
        }
        $bytes = $response->body();
        $expected = strtolower(trim((string) $response->header('X-Sha256')));
        if (! str_starts_with($bytes, '%PDF-') || $expected === '' || ! hash_equals($expected, hash('sha256', $bytes))) {
            throw new SignatureException('hash_mismatch');
        }

        return $bytes;
    }

    public function withdraw(string $documentId): void
    {
        $response = $this->call(fn (PendingRequest $http): Response => $http->post($this->write('/api/v1/documents/'.self::id($documentId).'/withdraw')));
        if ($response->status() !== 200) {
            throw SignatureException::fromStatus($response->status());
        }
    }

    public function delete(string $documentId): void
    {
        $response = $this->call(fn (PendingRequest $http): Response => $http->delete($this->write('/api/v1/documents/'.self::id($documentId))));
        if ($response->status() === 404) {
            return;
        }
        if ($response->status() !== 200) {
            throw SignatureException::fromStatus($response->status());
        }
        // gelöscht nur mit ausdrücklicher Bestätigung, nie im Probelauf (Auflage 1561)
        if ($response->json('probelauf') === true) {
            throw new SignatureException('dry_run');
        }
        if ($response->json('geloescht') !== true) {
            throw new SignatureException('invalid_response');
        }
    }

    /** @param  callable(PendingRequest): Response  $request */
    private function call(callable $request): Response
    {
        if ($this->baseUrl === '' || $this->apiKey === '') {
            throw new SignatureException('not_configured');
        }
        try {
            $response = $request(Http::baseUrl($this->baseUrl)
                ->withHeaders(['X-API-Key' => $this->apiKey])
                ->acceptJson()
                ->connectTimeout(10)
                ->timeout($this->timeout));
        } catch (ConnectionException) {
            throw new SignatureException('unreachable');
        }
        // Pfad fehlt beim Connector: nie als «nicht gefunden» (= gelöscht) werten
        if (ConnectorsResponse::routeMissing($response)) {
            throw new SignatureException('provider_error');
        }

        return $response;
    }

    private function write(string $path): string
    {
        return $this->dryRun ? $path.'?probelauf=true' : $path;
    }

    private static function id(string $documentId): string
    {
        if (preg_match(self::ID_PATTERN, $documentId) !== 1) {
            throw new SignatureException('invalid_request');
        }

        return $documentId;
    }

    private static function points(float $millimetres): float
    {
        return round($millimetres * self::POINTS_PER_MM, 1);
    }
}
