<?php

namespace App\Transition;

use App\Models\TransitionRound;
use App\Support\RegistrySettings;
use EduKSX\Core\Settings\Settings;

/**
 * Sek-Modell einer Schule (KONZEPT-MANDANTEN § 5, Entscheid M4, #124): geführte Abteilungen und Niveaufächer mit
 * ihren Anforderungsstufen. Vorgabe in Administration › Einstellungen › «Abteilungen und Niveaus»; jede Einschulung
 * übernimmt beim Anlegen eine Kopie (transition_rounds.divisions, level_subjects, levels), damit spätere Änderungen
 * laufende Zuteilungen nicht verändern. Ohne Niveaufächer (Sek Bülach, U9) bleibt alles wie bisher.
 */
final readonly class SchoolModel
{
    /** Erlaubte Abteilungen (Werte in transition_rounds.divisions, CHECK in der Migration). */
    public const DIVISION_CHOICES = ['A,B,C' => 'A, B und C (dreiteilige Sekundarschule)', 'A,B' => 'A und B (zweiteilige Sekundarschule)'];

    /** Erlaubte Stufen (transition_rounds.levels). */
    public const LEVEL_CHOICES = ['I,II,III' => 'I, II und III', 'I,II' => 'I und II'];

    /**
     * @param  list<Division>  $divisions
     * @param  list<LevelSubject>  $subjects
     * @param  list<Level>  $levels
     */
    public function __construct(public array $divisions, public array $subjects, public array $levels) {}

    public static function default(): self
    {
        return self::fromStrings('A,B,C', '', 'I,II,III');
    }

    /** Vorgabe der Schule aus den Einstellungen (für eine neue Einschulung). */
    public static function fromSettings(): self
    {
        $settings = app(Settings::class);
        $subjects = array_values(array_filter(
            LevelSubject::cases(),
            fn (LevelSubject $s): bool => $settings->bool(RegistrySettings::LEVEL_SUBJECT_PREFIX.$s->value),
        ));

        return self::fromStrings(
            $settings->string('school_model.divisions'),
            implode(',', array_map(fn (LevelSubject $s): string => $s->value, $subjects)),
            $settings->string('school_model.levels'),
        );
    }

    /** Eingefrorene Kopie der Einschulung. */
    public static function fromRound(TransitionRound $round): self
    {
        return self::fromStrings((string) $round->divisions, (string) $round->level_subjects, (string) $round->levels);
    }

    public static function fromStrings(string $divisions, string $subjects, string $levels): self
    {
        $split = fn (string $v): array => array_values(array_filter(array_map('trim', explode(',', $v))));
        $d = array_values(array_filter(array_map(fn (string $v): ?Division => Division::tryFrom($v), $split($divisions))));
        $s = array_values(array_filter(array_map(fn (string $v): ?LevelSubject => LevelSubject::tryFrom($v), $split($subjects))));
        $l = array_values(array_filter(array_map(fn (string $v): ?Level => Level::tryFrom($v), $split($levels))));
        // Reihenfolge der Fächer wie auf den Formularen
        usort($s, fn (LevelSubject $a, LevelSubject $b): int => array_search($a, LevelSubject::cases(), true) <=> array_search($b, LevelSubject::cases(), true));

        return new self($d !== [] ? $d : [Division::A, Division::B, Division::C], $s, $l !== [] ? $l : [Level::I, Level::II, Level::III]);
    }

    /** @return array{divisions: string, level_subjects: string, levels: string} */
    public function roundAttributes(): array
    {
        return [
            'divisions' => implode(',', array_map(fn (Division $d): string => $d->value, $this->divisions)),
            'level_subjects' => implode(',', array_map(fn (LevelSubject $s): string => $s->value, $this->subjects)),
            'levels' => implode(',', array_map(fn (Level $l): string => $l->value, $this->levels)),
        ];
    }

    public function hasLevels(): bool
    {
        return $this->subjects !== [];
    }

    /** @return list<string> */
    public function divisionValues(): array
    {
        return array_map(fn (Division $d): string => $d->value, $this->divisions);
    }

    /** @return list<string> */
    public function subjectValues(): array
    {
        return array_map(fn (LevelSubject $s): string => $s->value, $this->subjects);
    }

    /** @return list<string> */
    public function levelValues(): array
    {
        return array_map(fn (Level $l): string => $l->value, $this->levels);
    }

    /** «A, B oder C» für Meldungen. */
    public function divisionList(): string
    {
        $values = $this->divisionValues();
        $last = array_pop($values);

        return $values === [] ? (string) $last : implode(', ', $values).' oder '.$last;
    }

    /**
     * Nur Stufen geführter Fächer mit erlaubtem Wert; Reihenfolge wie im Modell.
     *
     * @param  array<array-key, mixed>|null  $levels
     * @return array<string, string>
     */
    public function cleanLevels(?array $levels): array
    {
        $clean = [];
        foreach ($this->subjects as $subject) {
            $value = $levels[$subject->value] ?? null;
            if (is_string($value) && in_array($value, $this->levelValues(), true)) {
                $clean[$subject->value] = $value;
            }
        }

        return $clean;
    }

    /**
     * Für die Oberfläche.
     *
     * @return array{divisions: list<array{value: string, label: string}>, subjects: list<array{value: string, label: string}>, levels: list<array{value: string, label: string}>}
     */
    public function props(): array
    {
        return [
            'divisions' => array_map(fn (Division $d): array => ['value' => $d->value, 'label' => $d->value], $this->divisions),
            'subjects' => array_map(fn (LevelSubject $s): array => ['value' => $s->value, 'label' => $s->label()], $this->subjects),
            'levels' => array_map(fn (Level $l): array => ['value' => $l->value, 'label' => $l->value], $this->levels),
        ];
    }

    /**
     * Kurztext der Stufen, z. B. «Mathematik II, Englisch I».
     *
     * @param  array<array-key, mixed>|null  $levels
     */
    public static function describe(?array $levels): string
    {
        $parts = [];
        foreach (LevelSubject::cases() as $subject) {
            $value = $levels[$subject->value] ?? null;
            if (is_string($value) && $value !== '') {
                $parts[] = $subject->label().' '.$value;
            }
        }

        return implode(', ', $parts);
    }
}
