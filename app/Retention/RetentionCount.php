<?php

namespace App\Retention;

/**
 * Zählung einer Kategorie je Einschulung (#22): nur Zahlen, nie Namen oder Kinder-IDs (Auflage 900).
 * special_needs_despite_appeal: Rückseite gelöscht, obwohl ein Rekurs hängig ist (U14 geht vor, Auflage 918).
 */
final class RetentionCount
{
    public int $deleted = 0;

    public int $deferredAppeal = 0;

    public int $deferredRemote = 0;

    public int $deferredArchive = 0;

    public int $specialNeedsDespiteAppeal = 0;

    public int $failed = 0;

    /** @var array<string, true> Klassennamen der Fehler, nie Meldungen (Auflage 916) */
    public array $errors = [];

    public function deferred(): int
    {
        return $this->deferredAppeal + $this->deferredRemote + $this->deferredArchive;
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
        $this->deferredArchive += $other->deferredArchive;
        $this->specialNeedsDespiteAppeal += $other->specialNeedsDespiteAppeal;
        $this->failed += $other->failed;
        $this->errors += $other->errors;
    }

    /** @return array{deleted: int, deferred_appeal: int, deferred_remote: int, deferred_archive: int, special_needs_despite_appeal: int, failed: int} */
    public function toArray(): array
    {
        return [
            'deleted' => $this->deleted,
            'deferred_appeal' => $this->deferredAppeal,
            'deferred_remote' => $this->deferredRemote,
            'deferred_archive' => $this->deferredArchive,
            'special_needs_despite_appeal' => $this->specialNeedsDespiteAppeal,
            'failed' => $this->failed,
        ];
    }
}
