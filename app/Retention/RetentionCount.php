<?php

namespace App\Retention;

/**
 * Zählung einer Kategorie je Einschulung (#22): nur Zahlen, nie Namen oder Kinder-IDs (Auflage 900).
 * special_needs_despite_appeal: Rückseite gelöscht, obwohl ein Rekurs hängig ist (U14 geht vor, Auflage 918).
 * deferred_dependency: zurückgestellt, weil eine Kategorie mit längerer Frist (Versandprotokoll, Nachweis der digitalen
 * Unterschrift), ein laufender Zugang oder ein offener Lieferauftrag den Datensatz noch braucht (#257, Auflage 962).
 * deferredRestricted: zurückgestellt wegen eingeschränkter Bearbeitung (#506). Je Einschulung und Kategorie wäre eine 1 oft ein
 * bestimmtes Kind, darum steht die Zahl nur in der Summe des Laufs, nie in toArray().
 * Bei «primary_lock» und «staff_lock» zählt deleted die gesperrten Konten.
 */
final class RetentionCount
{
    public int $deleted = 0;

    public int $deferredAppeal = 0;

    public int $deferredRemote = 0;

    public int $deferredDependency = 0;

    public int $deferredRestricted = 0;

    public int $specialNeedsDespiteAppeal = 0;

    public int $failed = 0;

    /** @var array<string, true> Klassennamen der Fehler, nie Meldungen (Auflage 916) */
    public array $errors = [];

    public function deferred(): int
    {
        return $this->deferredAppeal + $this->deferredRemote + $this->deferredDependency;
    }

    /** Einen Datensatz zählen: gelöscht (null) bzw. zurückgestellt nach Grund ('appeal', 'remote', 'dependency', 'restricted'). */
    public function tally(?string $reason): void
    {
        match ($reason) {
            'appeal' => $this->deferredAppeal++,
            'remote' => $this->deferredRemote++,
            'dependency' => $this->deferredDependency++,
            'restricted' => $this->deferredRestricted++,
            default => $this->deleted++,
        };
    }

    public function any(): bool
    {
        return $this->deleted + $this->deferred() + $this->specialNeedsDespiteAppeal + $this->failed > 0;
    }

    public function add(self $other): void
    {
        $this->deleted += $other->deleted;
        $this->deferredAppeal += $other->deferredAppeal;
        $this->deferredRemote += $other->deferredRemote;
        $this->deferredDependency += $other->deferredDependency;
        $this->deferredRestricted += $other->deferredRestricted;
        $this->specialNeedsDespiteAppeal += $other->specialNeedsDespiteAppeal;
        $this->failed += $other->failed;
        $this->errors += $other->errors;
    }

    /** @return array{deleted: int, deferred_appeal: int, deferred_remote: int, deferred_dependency: int, special_needs_despite_appeal: int, failed: int} */
    public function toArray(): array
    {
        return [
            'deleted' => $this->deleted,
            'deferred_appeal' => $this->deferredAppeal,
            'deferred_remote' => $this->deferredRemote,
            'deferred_dependency' => $this->deferredDependency,
            'special_needs_despite_appeal' => $this->specialNeedsDespiteAppeal,
            'failed' => $this->failed,
        ];
    }
}
