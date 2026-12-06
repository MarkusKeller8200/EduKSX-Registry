<?php

namespace App\Signature;

/**
 * Stand beim Dienst, vereinheitlicht: draft, in_progress, signed, withdrawn, rejected. Unterzeichnende als
 * Kennung → Stand (waiting, invited, in_progress, signed, rejected).
 */
final readonly class RemoteStatus
{
    /** @param  array<string, string>  $signees */
    public function __construct(
        public string $status,
        public array $signees,
    ) {}
}
