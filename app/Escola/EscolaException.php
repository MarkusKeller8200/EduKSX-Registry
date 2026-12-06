<?php

namespace App\Escola;

use RuntimeException;

/**
 * Fehler der Escola-Anbindung nur als fester Code (Auflagen 160, 165): nie Fremdtexte, Rohantworten, Tokens, Namen
 * oder Dokumentinhalte in der Meldung. Die Codes stehen auch in escola_transfers.error_code (CHECK).
 */
final class EscolaException extends RuntimeException
{
    public const CODES = [
        'not_configured', 'not_allowed', 'login_failed', 'login_not_possible', 'code_invalid', 'session_expired',
        'forbidden', 'not_found', 'invalid_request', 'rate_limited', 'provider_error', 'unreachable', 'invalid_response',
        'folder_not_configured', 'folder_missing', 'folder_visible', 'folder_visibility_unknown', 'file_exists',
        'document_invalid', 'not_recorded',
    ];

    public function __construct(public readonly string $errorCode)
    {
        parent::__construct('escola.'.(in_array($errorCode, self::CODES, true) ? $errorCode : 'provider_error'));
    }

    public static function fromStatus(int $status): self
    {
        return new self(match (true) {
            $status === 400, $status === 422 => 'invalid_request',
            $status === 401 => 'session_expired',
            $status === 403 => 'forbidden',
            $status === 404 => 'not_found',
            $status === 429 => 'rate_limited',
            $status === 503 => 'session_expired',
            default => 'provider_error',
        });
    }

    /** Code für die Oberfläche bzw. das Protokoll (immer einer aus CODES). */
    public function code(): string
    {
        return in_array($this->errorCode, self::CODES, true) ? $this->errorCode : 'provider_error';
    }
}
