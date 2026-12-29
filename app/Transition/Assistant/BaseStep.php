<?php

namespace App\Transition\Assistant;

use Illuminate\Support\Carbon;

/** Vorgaben für Schritte: für alle sichtbar, ohne Frist, Link und Hinweis. */
abstract class BaseStep implements AssistantStep
{
    public function visible(RoundSnapshot $snapshot): bool
    {
        return true;
    }

    public function known(RoundSnapshot $snapshot): bool
    {
        return true;
    }

    public function progress(RoundSnapshot $snapshot): ?string
    {
        return null;
    }

    public function deadline(RoundSnapshot $snapshot): ?Carbon
    {
        return null;
    }

    public function link(RoundSnapshot $snapshot): ?array
    {
        return null;
    }

    public function note(RoundSnapshot $snapshot): ?string
    {
        return null;
    }

    public function measure(RoundSnapshot $snapshot): ?array
    {
        return null;
    }

    public function attention(RoundSnapshot $snapshot): ?string
    {
        return null;
    }

    public function links(RoundSnapshot $snapshot): array
    {
        $link = $this->link($snapshot);

        return $link === null ? [] : [$link];
    }

    /** Stand aus «x von y»: nichts → offen, teilweise → in Bearbeitung, alles → abgeschlossen. */
    protected static function fromCounts(int $done, int $total): StepState
    {
        return match (true) {
            $total > 0 && $done >= $total => StepState::Done,
            $done > 0 => StepState::Running,
            default => StepState::Open,
        };
    }
}
