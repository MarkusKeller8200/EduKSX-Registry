<?php

namespace App\Escola;

/**
 * Allowlist der Escola-IDs (Auflage 150): Jeder Treiber prüft sie vor JEDEM Aufruf, der eine Schüler-ID trägt (Lesen,
 * Ordner, Probelauf, Upload, Löschen), und filtert Suchtreffer. Ausserhalb der Produktion ist sie Pflicht und auf die
 * Testobjekte begrenzt (registry.escola.test_objects: 649, 650, 120, 3); leer = nichts erlaubt. In Produktion gilt eine
 * gesetzte Liste ebenso; leer = alle IDs.
 */
final readonly class EscolaAllowlist
{
    /** @param  list<int>  $ids */
    public function __construct(
        public array $ids,
        public bool $enforced,
    ) {}

    public static function fromConfig(): self
    {
        $ids = array_values(array_unique(array_map('intval', (array) config('registry.escola.write_allowlist', []))));
        $production = app()->environment('production');
        if (! $production) {
            $ids = array_values(array_intersect($ids, array_map('intval', (array) config('registry.escola.test_objects', []))));
        }

        return new self($ids, ! $production || $ids !== []);
    }

    public function allows(int $id): bool
    {
        return $id > 0 && (! $this->enforced || in_array($id, $this->ids, true));
    }

    /** @throws EscolaException */
    public function assert(int $id): int
    {
        if (! $this->allows($id)) {
            throw new EscolaException('not_allowed');
        }

        return $id;
    }
}
