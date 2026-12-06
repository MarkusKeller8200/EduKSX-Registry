<?php

namespace App\Signature;

/** Unterzeichnende Person für den Versand: Adresse nur im Arbeitsspeicher, nie gespeichert oder protokolliert. */
final readonly class SigneeInput
{
    public function __construct(
        public string $email,
        public int $order,
        public SignaturePosition $position,
    ) {}
}
