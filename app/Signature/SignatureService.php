<?php

namespace App\Signature;

/**
 * Austauschbare Anbindung an einen Signaturdienst (#16, Entscheid E1): heute Deepsign über die Connectors-API
 * (`apis/deepsign`, Treiber connectors), in Tests und CI der Treiber fake; später das Modul «sign». Bindung über
 * config('registry.signature.driver') im AppServiceProvider.
 *
 * Regeln für alle Treiber (Auflagen 121, 133, 138): keine E-Mail-Adressen, PDF-Inhalte, Tokens, Schlüssel oder
 * Rohantworten in Protokollen oder Ausnahmen; Fehler nur als feste Codes (SignatureException).
 */
interface SignatureService
{
    /** Schlüssel des Treibers für signature_requests.provider (connectors, fake, sign). */
    public function provider(): string;

    /**
     * Dokument hochladen, Unterzeichnende mit je einem Feld anlegen und den Ablauf starten (Einladungen gehen hinaus).
     *
     * @throws SignatureException
     */
    public function create(SignatureDocument $document): CreatedDocument;

    /** @throws SignatureException */
    public function status(string $documentId): RemoteStatus;

    /**
     * Signiertes PDF; die Prüfsumme des Dienstes ist geprüft (sonst SignatureException «hash_mismatch»).
     *
     * @throws SignatureException
     */
    public function download(string $documentId): string;

    /** @throws SignatureException */
    public function withdraw(string $documentId): void;

    /**
     * Dokument beim Dienst löschen; ein bereits gelöschtes Dokument gilt als gelöscht.
     *
     * @throws SignatureException
     */
    public function delete(string $documentId): void;
}
