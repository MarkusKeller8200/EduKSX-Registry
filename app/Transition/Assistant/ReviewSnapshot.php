<?php

namespace App\Transition\Assistant;

use App\Models\TransitionClass;
use App\Models\TransitionTeacher;
use App\Support\HashKey;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Prüfstand einer Bestätigung (#690, Auflage 1890): Klassen mit Name, Schulhaus und Lehrpersonen (IDs) sowie je Lehrperson ein
 * Prüfwert zu Name und Adresse. Damit lässt sich nennen, was sich seither geändert hat, ohne frühere Namen oder Adressen
 * aufzubewahren.
 */
final class ReviewSnapshot
{
    /**
     * @param  Collection<int, TransitionClass>  $classes  mit geladenen `teachers`
     * @return array{classes: array<string, array{name: string, school: string, teachers: list<string>}>, teachers: array<string, array{name: string, email: string}>}
     */
    public static function of(Collection $classes): array
    {
        $result = ['classes' => [], 'teachers' => []];
        foreach ($classes as $class) {
            $result['classes'][$class->id] = [
                'name' => $class->name,
                'school' => $class->sending_school_id,
                'teachers' => array_values($class->teachers->map(fn (TransitionTeacher $t): string => $t->id)->sort()->all()),
            ];
            foreach ($class->teachers as $teacher) {
                $result['teachers'][$teacher->id] = [
                    'name' => self::hash($teacher, 'name', trim($teacher->given_name).'|'.trim($teacher->family_name)),
                    'email' => self::hash($teacher, 'email', mb_strtolower(trim($teacher->email))),
                ];
            }
        }

        return $result;
    }

    /**
     * Kennung des angezeigten Stands: Bestätigt wird nur, was die Person gesehen hat (#690).
     *
     * @param  Collection<int, TransitionClass>  $classes  mit geladenen `teachers`
     */
    public static function token(Collection $classes): string
    {
        $state = self::of($classes);
        ksort($state['classes']);
        ksort($state['teachers']);

        return hash('sha256', (string) json_encode($state, JSON_THROW_ON_ERROR));
    }

    /**
     * Änderungen seit der Bestätigung, je Klasse. Namen der Lehrpersonen nur mit `$withNames`.
     *
     * @param  array<string, mixed>|null  $snapshot  null: Bestätigung von vor #690
     * @param  Collection<int, TransitionClass>  $classes  heutige Klassen der Schulgemeinde mit `teachers` und `school`
     * @return list<array{class_id: string|null, text: string}>
     */
    public static function changes(?array $snapshot, Collection $classes, Carbon $reviewedAt, ?Carbon $importedAt, bool $withNames): array
    {
        $changes = [];
        if ($importedAt !== null && $importedAt->greaterThan($reviewedAt)) {
            $changes[] = ['class_id' => null, 'text' => 'Neue Klassenliste importiert am '.$importedAt->copy()->setTimezone('Europe/Zurich')->format('d.m.Y')];
        }
        if ($snapshot === null) {
            return $changes;
        }
        /** @var array<string, array{name: string, school: string, teachers: list<string>}> $before */
        $before = $snapshot['classes'] ?? [];
        /** @var array<string, array{name: string, email: string}> $people */
        $people = $snapshot['teachers'] ?? [];
        $now = self::of($classes)['teachers'];
        $who = fn (TransitionTeacher $t): string => $withNames ? trim($t->given_name.' '.$t->family_name) : 'Lehrperson';

        $twice = $classes->countBy(fn (TransitionClass $c): string => mb_strtolower($c->name));

        foreach ($classes as $class) {
            // gleichnamige Klassen in zwei Schulhäusern unterscheiden
            $label = 'Klasse '.$class->name.($twice[mb_strtolower($class->name)] > 1 ? ' ('.$class->school->name.')' : '');
            $add = function (string $text) use (&$changes, $class, $label): void {
                $changes[] = ['class_id' => $class->id, 'text' => $label.': '.$text];
            };
            $old = $before[$class->id] ?? null;
            if ($old === null) {
                $add('neu erfasst');

                continue;
            }
            if ($old['name'] !== $class->name) {
                $add('hiess vorher '.$old['name']);
            }
            if ($old['school'] !== $class->sending_school_id) {
                $add('neu im Schulhaus '.$class->school->name);
            }
            foreach ($class->teachers as $teacher) {
                if (! in_array($teacher->id, $old['teachers'], true)) {
                    $add($who($teacher).' neu zugewiesen');

                    continue;
                }
                $known = $people[$teacher->id] ?? null;
                $name = $known !== null && ! hash_equals($known['name'], $now[$teacher->id]['name']);
                $email = $known !== null && ! hash_equals($known['email'], $now[$teacher->id]['email']);
                if ($name) {
                    $add($withNames ? 'Name der Lehrperson geändert, neu '.$who($teacher) : 'Name der Lehrperson geändert');
                }
                if ($email) {
                    $add('E-Mail-Adresse geändert'.($withNames ? ' ('.$who($teacher).')' : ''));
                }
                if (! $name && ! $email && $teacher->updated_at?->greaterThan($reviewedAt)) {
                    $add('weitere Angaben geändert'.($withNames ? ' ('.$who($teacher).')' : ''));
                }
            }
            $removed = count(array_diff($old['teachers'], $class->teachers->pluck('id')->all()));
            if ($removed > 0) {
                $add($removed === 1 ? 'eine Lehrperson entfernt' : $removed.' Lehrpersonen entfernt');
            }
        }
        foreach (array_diff_key($before, $classes->keyBy('id')->all()) as $gone) {
            $changes[] = ['class_id' => null, 'text' => 'Klasse '.$gone['name'].': gelöscht'];
        }

        return $changes;
    }

    /** Je Lehrperson eigener Prüfwert, damit gleiche Adressen nicht als gleich erkennbar sind. */
    private static function hash(TransitionTeacher $teacher, string $field, string $value): string
    {
        return hash_hmac('sha256', 'municipality-review|'.$teacher->id.'|'.$field.'|'.$value, HashKey::get());
    }
}
