<?php

namespace App\Transition;

use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Support\RegistrySettings;
use App\Transition\Handover\HandoverConsent;
use EduKSX\Core\Settings\Settings;

/**
 * Sek-Modell einer Schule (KONZEPT-MANDANTEN § 5, Entscheid M4, #124): geführte Abteilungen und Niveaufächer mit
 * ihren Anforderungsstufen. Vorgabe in Administration › Einstellungen › «Abteilungen und Niveaus»; jede Einschulung
 * übernimmt beim Anlegen eine Kopie (transition_rounds.divisions, level_subjects, levels), damit spätere Änderungen
 * laufende Zuteilungen nicht verändern. Ohne Niveaufächer (U9) bleibt alles wie bisher.
 *
 * Dazu, ob die Schule das Formular der Sekundarschule verwendet (Entscheid M6, Einstellung «Formular der
 * Sekundarschule verwenden», Kopie in transition_rounds.school_form). Ohne Formular (nur ZE1/ZE2) entfallen
 * Gymnasium/Privatschule, Bemerkungen und das PDF des Formulars; digital unterschrieben werden dann ZE1 (bei
 * Nichteinigung mit ZE2) über Deepsign (Entscheid A). Unabhängig davon die Rückseite «Sonderpädagogische Massnahmen»
 * (K4, Entscheid B, Einstellung «Rückseite … verwenden», Kopie in transition_rounds.special_needs_page).
 */
final readonly class SchoolModel
{
    /** Erlaubte Abteilungen (Werte in transition_rounds.divisions, CHECK in der Migration). */
    public const DIVISION_CHOICES = ['A,B,C' => 'A, B und C (dreiteilige Sekundarschule)', 'A,B' => 'A und B (zweiteilige Sekundarschule)'];

    /** Höchstens drei der vier Fächer mit Anforderungsstufen (§ 6 VSV, #826) */
    public const MAX_SUBJECTS = 3;

    public const TOO_MANY_SUBJECTS = 'Höchstens drei Niveaufächer sind zulässig. Bitte eines abwählen.';

    /** Erlaubte Stufen (transition_rounds.levels). */
    public const LEVEL_CHOICES = ['I,II,III' => 'I, II und III', 'I,II' => 'I und II'];

    /**
     * @param  list<Division>  $divisions
     * @param  list<LevelSubject>  $subjects
     * @param  list<Level>  $levels
     */
    public function __construct(public array $divisions, public array $subjects, public array $levels, public bool $schoolForm = true, public bool $specialNeedsPage = true) {}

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
            $settings->bool(RegistrySettings::SCHOOL_FORM),
            $settings->bool(RegistrySettings::SPECIAL_NEEDS_PAGE),
        );
    }

    /** Eingefrorene Kopie der Einschulung; `schoolForm` heisst hier: Anmeldungen und Bemerkungen werden erfasst (auch in V8). */
    public static function fromRound(TransitionRound $round): self
    {
        return self::fromStrings((string) $round->divisions, (string) $round->level_subjects, (string) $round->levels, self::schoolFieldsFor($round), $round->special_needs_page);
    }

    /**
     * Ein gemeinsames Dokument «Formular» für ZE1 und ZE2 (M6)? Nur Einschulungen mit den Blättern vor V8, die das Formular der
     * Sekundarschule verwenden. Sonst sind ZE1 und ZE2 je ein eigenes Dokument (VSA bzw. V8, #825).
     */
    public static function schoolFormFor(TransitionStudent $student): bool
    {
        return $student->round->school_form && ! self::v8For($student);
    }

    /** Formulare V8 (#825)? */
    public static function v8For(TransitionStudent $student): bool
    {
        return $student->round->form_version === TransitionRound::FORMS_V8;
    }

    /** Erfasst die Klassenlehrperson Anmeldungen (Gymnasium, Privatschule) und Bemerkungen? In V8 immer, sie stehen auf dem ZE1. */
    public static function schoolFieldsFor(TransitionRound $round): bool
    {
        return $round->school_form || $round->form_version === TransitionRound::FORMS_V8;
    }

    /** Verwendet die Einschulung des Kindes die Rückseite «Sonderpädagogische Massnahmen» (K4, M6 Entscheid B)? */
    public static function specialNeedsPageFor(TransitionStudent $student): bool
    {
        return $student->round->special_needs_page;
    }

    /**
     * Zusatzformular (Rückseite K4) für dieses Kind erforderlich (Z7, #202, U47)? Nur, wenn die Einschulung die Rückseite
     * verwendet und die Klassenlehrperson den Schalter gesetzt hat. Sonst gibt es keine Rückseite: keine Pflicht, kein
     * PDF, kein Dokumentcode, keine Unterschrift. Schon das Ergebnis ist K4 (Auflage 632): nur für die Klassenlehrperson
     * der eigenen Klasse und Personen mit transition_students.read_special_needs.
     */
    public static function specialNeedsRequiredFor(TransitionStudent $student): bool
    {
        return self::specialNeedsPageFor($student) && $student->form?->special_needs_required === true && HandoverConsent::state($student) !== HandoverConsent::NO;
    }

    public static function fromStrings(string $divisions, string $subjects, string $levels, bool $schoolForm = true, bool $specialNeedsPage = true): self
    {
        $split = fn (string $v): array => array_values(array_filter(array_map('trim', explode(',', $v))));
        $d = array_values(array_filter(array_map(fn (string $v): ?Division => Division::tryFrom($v), $split($divisions))));
        $s = array_values(array_filter(array_map(fn (string $v): ?LevelSubject => LevelSubject::tryFrom($v), $split($subjects))));
        $l = array_values(array_filter(array_map(fn (string $v): ?Level => Level::tryFrom($v), $split($levels))));
        // Reihenfolge der Fächer wie auf den Formularen
        usort($s, fn (LevelSubject $a, LevelSubject $b): int => array_search($a, LevelSubject::cases(), true) <=> array_search($b, LevelSubject::cases(), true));

        return new self($d !== [] ? $d : [Division::A, Division::B, Division::C], $s, $l !== [] ? $l : [Level::I, Level::II, Level::III], $schoolForm, $specialNeedsPage);
    }

    /** @return array{divisions: string, level_subjects: string, levels: string, school_form: bool, special_needs_page: bool} */
    public function roundAttributes(): array
    {
        return [
            'divisions' => implode(',', array_map(fn (Division $d): string => $d->value, $this->divisions)),
            'level_subjects' => implode(',', array_map(fn (LevelSubject $s): string => $s->value, $this->subjects)),
            'levels' => implode(',', array_map(fn (Level $l): string => $l->value, $this->levels)),
            'school_form' => $this->schoolForm,
            'special_needs_page' => $this->specialNeedsPage,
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
