<?php

namespace App\Signature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Treiber «fake» für Tests, CI und Entwicklung ohne Deepsign (Auflagen 149, 166): nichts verlässt die Anwendung. Der
 * Stand liegt im Cache (ohne Personendaten, damit auch Warteschlange und Scheduler ihn sehen); die übergebenen
 * Dokumente nur im Arbeitsspeicher dieser Instanz (für Prüfungen in Tests). Das «signierte» PDF ist ein erfundenes
 * Mini-PDF ohne Inhalt des Formulars.
 */
final class FakeSignatureService implements SignatureService
{
    private const PREFIX = 'signature-fake:';

    /** @var list<SignatureDocument> übergebene Dokumente (nur Tests) */
    public array $created = [];

    /** @var list<string> Aufrufe als «methode:dokument» */
    public array $calls = [];

    /** @var array<string, string> Methode → Fehlercode für den nächsten Aufruf */
    private array $failNext = [];

    public function provider(): string
    {
        return 'fake';
    }

    public function create(SignatureDocument $document): CreatedDocument
    {
        $this->maybeFail('create');
        $this->created[] = $document;
        $id = 'fake-'.Str::lower(Str::random(20));
        $refs = array_map(fn (): string => 'signee-'.Str::lower(Str::random(12)), $document->signees);
        $this->put($id, ['status' => 'in_progress', 'signees' => array_fill_keys($refs, 'invited')]);
        $this->calls[] = 'create:'.$id;

        return new CreatedDocument($id, $refs);
    }

    public function status(string $documentId): RemoteStatus
    {
        $this->maybeFail('status');
        $this->calls[] = 'status:'.$documentId;
        $state = $this->get($documentId);

        return new RemoteStatus($state['status'], $state['signees']);
    }

    public function download(string $documentId): string
    {
        $this->maybeFail('download');
        $this->calls[] = 'download:'.$documentId;
        if ($this->get($documentId)['status'] !== 'signed') {
            throw new SignatureException('conflict');
        }

        return self::signedPdf($documentId);
    }

    public function withdraw(string $documentId): void
    {
        $this->maybeFail('withdraw');
        $this->calls[] = 'withdraw:'.$documentId;
        $state = $this->get($documentId);
        if (! in_array($state['status'], ['draft', 'in_progress'], true)) {
            throw new SignatureException('conflict');
        }
        $this->put($documentId, ['status' => 'withdrawn'] + $state);
    }

    public function delete(string $documentId): void
    {
        $this->maybeFail('delete');
        $this->calls[] = 'delete:'.$documentId;
        Cache::forget(self::PREFIX.$documentId);
    }

    /** Test/Entwicklung: alle (bzw. die erste offene) Person unterschreiben lassen. */
    public function sign(string $documentId, bool $all = true): void
    {
        $state = $this->get($documentId);
        foreach ($state['signees'] as $ref => $status) {
            if ($status !== 'signed') {
                $state['signees'][$ref] = 'signed';
                if (! $all) {
                    break;
                }
            }
        }
        $state['status'] = in_array('invited', $state['signees'], true) ? 'in_progress' : 'signed';
        $this->put($documentId, $state);
    }

    /** Test: eine Person lehnt ab. */
    public function reject(string $documentId): void
    {
        $state = $this->get($documentId);
        $first = array_key_first($state['signees']);
        if ($first !== null) {
            $state['signees'][$first] = 'rejected';
        }
        $this->put($documentId, ['status' => 'rejected'] + $state);
    }

    /** Test: der nächste Aufruf der Methode scheitert mit dem Code. */
    public function failNext(string $method, string $code): void
    {
        $this->failNext[$method] = $code;
    }

    public function exists(string $documentId): bool
    {
        return Cache::has(self::PREFIX.$documentId);
    }

    public static function signedPdf(string $documentId): string
    {
        return "%PDF-1.4\n% erfundenes, signiertes Testdokument {$documentId}\n%%EOF\n";
    }

    private function maybeFail(string $method): void
    {
        if (isset($this->failNext[$method])) {
            $code = $this->failNext[$method];
            unset($this->failNext[$method]);

            throw new SignatureException($code);
        }
    }

    /** @return array{status: string, signees: array<string, string>} */
    private function get(string $documentId): array
    {
        $state = Cache::get(self::PREFIX.$documentId);
        if (! is_array($state)) {
            throw new SignatureException('not_found');
        }

        /** @var array{status: string, signees: array<string, string>} $state */
        return $state;
    }

    /** @param  array{status: string, signees: array<string, string>}  $state */
    private function put(string $documentId, array $state): void
    {
        Cache::put(self::PREFIX.$documentId, $state, now()->addDays(30));
    }
}
