<?php

namespace App\Transition\Assistant;

use Illuminate\Contracts\Container\Container;
use LogicException;

/**
 * Findet die Schritte des Assistenten per Verzeichnis-Scan in `Steps/` (Plan P1): jede Datei eine Klasse, die
 * {@see AssistantStep} umsetzt. Spätere Pakete (P2–P4) legen Dateien an oder ersetzen sie, ohne diese Klasse zu ändern.
 * Schlüssel und Reihenfolge müssen eindeutig sein.
 */
final class StepRegistry
{
    /** @var list<AssistantStep>|null */
    private ?array $steps = null;

    public function __construct(private readonly Container $container) {}

    /** @return list<AssistantStep> nach order() sortiert */
    public function steps(): array
    {
        if ($this->steps !== null) {
            return $this->steps;
        }
        $steps = [];
        foreach (glob(__DIR__.'/Steps/*.php') ?: [] as $file) {
            $class = __NAMESPACE__.'\\Steps\\'.basename($file, '.php');
            if (! class_exists($class) || ! is_subclass_of($class, AssistantStep::class) || (new \ReflectionClass($class))->isAbstract()) {
                continue;
            }
            /** @var AssistantStep $step */
            $step = $this->container->make($class);
            $steps[] = $step;
        }
        usort($steps, fn (AssistantStep $a, AssistantStep $b): int => $a->order() <=> $b->order());
        $keys = array_map(fn (AssistantStep $s): string => $s->key(), $steps);
        $orders = array_map(fn (AssistantStep $s): int => $s->order(), $steps);
        if (count(array_unique($keys)) !== count($keys) || count(array_unique($orders)) !== count($orders)) {
            throw new LogicException('Schritte des Assistenten: Schlüssel und Reihenfolge müssen eindeutig sein.');
        }

        return $this->steps = $steps;
    }
}
