<?php

namespace App\Transition\ClassAssignment;

use App\Access\HouseSight;
use App\Models\SecondaryClass;
use App\Models\TransitionRound;
use App\Transition\NameKey;

/**
 * Vorgesehene Klassenlehrpersonen der Sek-Klassen einer Einschulung (#705) und Abgleich mit dem Namen aus dem Wunsch «Bei
 * Lehrperson». Der Wunsch ist ein getippter Name: Reihenfolge, Anrede und Schreibweise zählen nicht, ein Nachname allein genügt,
 * wenn er zu genau einer Lehrperson passt. Steht bei der Klasse weniger als im Wunsch oder passen mehrere, bleibt der Wunsch «nicht prüfbar», es wird nie geraten.
 */
final class ClassTeachers
{
    private const TITLES = ['herr', 'herrn', 'frau', 'hr', 'fr', 'dr'];

    /** Statt der Kennung einer Klasse eines anderen Schulhauses (#439): Der Wunsch bleibt prüfbar, die Klasse ungenannt. */
    public const ELSEWHERE = 'elsewhere';

    /**
     * @param  array<string, string>  $names  Klassen-ID → Name
     * @param  array<string, true>  $foreign  Klassen anderer Schulhäuser
     */
    private function __construct(private readonly array $names, private readonly array $foreign) {}

    public static function of(TransitionRound $round, HouseSight $sight = new HouseSight(null)): self
    {
        $names = [];
        $foreign = [];
        foreach (SecondaryClass::query()->where('transition_round_id', $round->id)->ordered()->get() as $class) {
            if ($class->teacher_name !== null) {
                $names[$class->id] = $class->teacher_name;
                if (! $sight->includesHouse($class->secondary_school_house_id)) {
                    $foreign[$class->id] = true;
                }
            }
        }

        return new self($names, $foreign);
    }

    /** Löschfrist und «Übertrittsdaten löschen» (Auflage 1923); über das Modell, damit die Historie den Vorgang kennt. */
    public static function clear(TransitionRound $round): void
    {
        SecondaryClass::query()->where('transition_round_id', $round->id)->whereNotNull('teacher_name')->get()
            ->each(fn (SecondaryClass $class) => $class->update(['teacher_name' => null]));
    }

    /** @return list<string> Namen zur Auswahl, ohne Wiederholung */
    public function names(): array
    {
        $names = array_values(array_unique($this->names));
        sort($names);

        return $names;
    }

    /** @return list<string> Klassen der gewünschten Lehrperson; leer, wenn der Name zu keiner oder zu mehreren passt */
    public function classesFor(?string $wished): array
    {
        $wanted = self::words((string) $wished);
        if ($wanted === []) {
            return [];
        }
        $matches = [];
        foreach ($this->names as $classId => $name) {
            $words = self::words($name);
            if (array_diff($wanted, $words) === []) {
                $matches[implode(' ', $words)][] = $classId;
            }
        }
        $full = implode(' ', $wanted);
        // Vor- und Nachname genau gleich: ein weiterer Vorname bei einer anderen Klasse macht den Wunsch nicht mehrdeutig
        if (count($wanted) > 1 && isset($matches[$full])) {
            return $this->shown($matches[$full]);
        }

        return count($matches) === 1 ? $this->shown(array_values($matches)[0]) : [];
    }

    /**
     * @param  list<string>  $classes
     * @return list<string>
     */
    private function shown(array $classes): array
    {
        return array_values(array_unique(array_map(fn (string $id): string => isset($this->foreign[$id]) ? self::ELSEWHERE : $id, $classes)));
    }

    /** Gleiche Person, soweit die zwei Namen es zeigen. */
    public static function same(string $a, string $b): bool
    {
        $x = self::words($a);
        $y = self::words($b);

        return $x !== [] && $y !== [] && (array_diff($x, $y) === [] || array_diff($y, $x) === []);
    }

    /** @return list<string> Namensteile ohne Anrede, sortiert */
    private static function words(string $name): array
    {
        $parts = preg_split('/[\s,.]+/u', trim($name), flags: PREG_SPLIT_NO_EMPTY) ?: [];
        $words = array_values(array_unique(array_diff(array_map(NameKey::normalize(...), $parts), self::TITLES)));
        sort($words);

        return $words;
    }
}
