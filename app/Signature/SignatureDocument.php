<?php

namespace App\Signature;

/**
 * Dokument für den Versand (Auflage 121): neutraler Titel ohne Namen und AHV-Nummer, Referenz als Zufalls-ID (nie die
 * ID des Kindes), PDF ohne AHV-Nummer und jedes Mal neu erzeugt.
 */
final readonly class SignatureDocument
{
    /** @param  list<SigneeInput>  $signees */
    public function __construct(
        public string $title,
        public string $reference,
        public string $pdf,
        public array $signees,
        public ?string $webhookUrl = null,
    ) {}
}
