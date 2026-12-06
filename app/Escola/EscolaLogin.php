<?php

namespace App\Escola;

/**
 * Ergebnis der Escola-Anmeldung (Schritt 1). Das Token der Connectors-Sitzung verlässt den Server nie (Auflage 129);
 * die 2FA-Methoden nur als Schlüssel und Bezeichnung (keine Telefonnummern).
 */
final readonly class EscolaLogin
{
    /** @param  list<array{id: string, label: string}>  $methods */
    public function __construct(
        public string $token,
        public bool $authenticated,
        public array $methods = [],
    ) {}
}
