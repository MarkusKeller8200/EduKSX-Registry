<?php

namespace App\Signature;

use RuntimeException;

/**
 * Fehler des Signaturdienstes nur als fester Code (Auflagen 160, 165): nie Fremdtexte, Rohantworten, Adressen oder
 * Dokumentinhalte in der Meldung.
 */
final class SignatureException extends RuntimeException
{
    public const CODES = [
        'dry_run', 'invalid_request', 'unauthorized', 'forbidden', 'not_found', 'conflict', 'rate_limited',
        'not_configured', 'provider_error', 'unreachable', 'hash_mismatch', 'invalid_response', 'incomplete',
    ];

    public function __construct(public readonly string $errorCode)
    {
        parent::__construct('signature.'.(in_array($errorCode, self::CODES, true) ? $errorCode : 'provider_error'));
    }

    public static function fromStatus(int $status): self
    {
        return new self(match (true) {
            $status === 400, $status === 422 => 'invalid_request',
            $status === 401 => 'unauthorized',
            $status === 403 => 'forbidden',
            $status === 404 => 'not_found',
            $status === 409 => 'conflict',
            $status === 429 => 'rate_limited',
            $status === 501 => 'not_configured',
            default => 'provider_error',
        });
    }
}
