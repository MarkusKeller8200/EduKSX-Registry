<?php

namespace App\Transition\Import;

use App\Models\SendingSchool;
use App\Models\TransitionClass;
use App\Models\TransitionClassTeacher;
use App\Models\TransitionTeacher;
use App\Support\HashKey;
use App\Transition\NameKey;

/**
 * Abgleich von Schulhaus, Klasse und Klassenlehrperson einer Importzeile mit dem Bestand der Gemeinde in der
 * Einschulung (#159 Teil B, Plan 3.4, Paket I2). Ergebnis je Zeile nur Art und IDs (import_rows.matches), nie Namen:
 *
 * - Schulhaus: gleicher normalisierter Name in der Gemeinde = bestehend, sonst neu; ähnlicher Name = «!» mit Vorschlag.
 * - Klasse: gleicher Name im Schulhaus und in der Einschulung = bestehend, sonst neu; ähnlich = «!» mit Vorschlag.
 *   Ohne Schulhaus nur, wenn der Name in der Gemeinde genau eine Klasse trifft; sonst bleibt das Kind ohne Klasse.
 * - KLP: zuerst über die E-Mail (eindeutig je Einschulung), sonst Name + Vorname bzw. Textspalte «LP» gegen die LP der
 *   Gemeinde. Ein Treffer = verknüpft; mehrere oder nur ähnlich = «!»; kein Treffer = keine LP. Neu nur mit E-Mail.
 *
 * Ein Vorschlag wird nur übernommen, wenn die Person ihn in der Vorschau bestätigt (Kennung `token`).
 */
final class ImportMatcher
{
    /** Hinweise aus dem Abgleich; sie werden bei jeder Prüfung neu bestimmt. */
    public const WARNINGS = ['school.similar', 'class.similar', 'class.no_school', 'class.ambiguous', 'teacher.similar', 'teacher.ambiguous', 'teacher.not_found', 'teacher.incomplete'];

    /** @var array<string, array{id: string, name: string, key: string}> Schlüssel → Schulhaus */
    private array $schools = [];

    /** @var array<string, array{id: string, name: string, key: string, school_id: string}> Klassen-ID → Klasse */
    private array $classes = [];

    /** @var array<string, array{id: string, name: string, keys: list<string>, family_key: string}> LP-ID → LP der Gemeinde */
    private array $teachers = [];

    /** @var array<string, string> E-Mail → LP-ID (ganze Einschulung) */
    private array $emails = [];

    public function __construct(private readonly string $roundId, private readonly string $municipalityId)
    {
        foreach (SendingSchool::query()->where('sending_municipality_id', $municipalityId)->get(['id', 'name', 'name_key']) as $school) {
            $this->addSchool($school);
        }
        foreach (TransitionClass::query()->where('transition_round_id', $roundId)->where('sending_municipality_id', $municipalityId)
            ->get(['id', 'name', 'name_key', 'sending_school_id']) as $class) {
            $this->addClass($class);
        }
        $classTeachers = TransitionClassTeacher::query()->whereIn('transition_class_id', array_keys($this->classes))->pluck('transition_teacher_id')->all();
        foreach (TransitionTeacher::query()->where('transition_round_id', $roundId)
            ->get(['id', 'family_name', 'given_name', 'email_normalized', 'sending_municipality_id']) as $teacher) {
            $this->emails[$teacher->email_normalized] = $teacher->id;
            if ($teacher->sending_municipality_id === $municipalityId || in_array($teacher->id, $classTeachers, true)) {
                $this->addTeacher($teacher);
            }
        }
    }

    public function addSchool(SendingSchool $school): void
    {
        $key = $school->name_key ?? NameKey::normalize($school->name);
        $this->schools[$key] = ['id' => $school->id, 'name' => $school->name, 'key' => $key];
    }

    public function addClass(TransitionClass $class): void
    {
        $this->classes[$class->id] = [
            'id' => $class->id, 'name' => $class->name, 'key' => $class->name_key ?? NameKey::normalize($class->name),
            'school_id' => $class->sending_school_id,
        ];
    }

    public function addTeacher(TransitionTeacher $teacher): void
    {
        $this->emails[$teacher->email_normalized] = $teacher->id;
        $this->teachers[$teacher->id] = [
            'id' => $teacher->id,
            'name' => trim($teacher->given_name.' '.$teacher->family_name),
            'keys' => array_values(array_unique([
                NameKey::normalize($teacher->given_name.$teacher->family_name),
                NameKey::normalize($teacher->family_name.$teacher->given_name),
            ])),
            'family_key' => NameKey::normalize($teacher->family_name),
        ];
    }

    /**
     * Abgleich einer Zeile.
     *
     * @param  array<array-key, string|null>  $values
     * @return array{matches: array<string, array{kind: string, id?: string, suggestion?: string, token?: string}>, warnings: list<string>}
     */
    public function match(array $values): array
    {
        $matches = [];
        $warnings = [];

        $school = $this->text($values['school'] ?? null);
        $schoolId = null;
        if ($school !== null) {
            $matches['school'] = $this->matchSchool($school);
            $schoolId = $matches['school']['id'] ?? null;
            if ($matches['school']['kind'] === 'similar') {
                $warnings[] = 'school.similar';
            }
        }

        $class = $this->text($values['class'] ?? null);
        if ($class !== null) {
            $matches['class'] = $this->matchClass($class, $school !== null, $schoolId);
            $kind = $matches['class']['kind'];
            if (in_array($kind, ['similar', 'no_school', 'ambiguous'], true)) {
                $warnings[] = 'class.'.$kind;
            }
        }

        $teacher = $this->matchTeacher($values);
        if ($teacher !== null) {
            $matches['teacher'] = $teacher;
            if (in_array($teacher['kind'], ['similar', 'ambiguous', 'not_found', 'incomplete'], true)) {
                $warnings[] = 'teacher.'.$teacher['kind'];
            }
        }

        return ['matches' => $matches, 'warnings' => $warnings];
    }

    /** Anzeigename eines Vorschlags bzw. Treffers für die Vorschau (nur Bestand der eigenen Gemeinde). */
    public function name(string $type, string $id): ?string
    {
        return match ($type) {
            'school' => collect($this->schools)->firstWhere('id', $id)['name'] ?? null,
            'class' => $this->classes[$id]['name'] ?? null,
            'teacher' => $this->teachers[$id]['name'] ?? null,
            default => null,
        };
    }

    /** Schulhaus der Klasse (für eine Klasse ohne Schulhausangabe). */
    public function schoolOfClass(string $classId): ?string
    {
        return $this->classes[$classId]['school_id'] ?? null;
    }

    public function hasSchool(string $id): bool
    {
        return collect($this->schools)->contains('id', $id);
    }

    public function hasClass(string $id): bool
    {
        return isset($this->classes[$id]);
    }

    public function hasTeacher(string $id): bool
    {
        return isset($this->teachers[$id]);
    }

    public function teacherByEmail(string $email): ?string
    {
        return $this->emails[TransitionTeacher::normalizeEmail($email)] ?? null;
    }

    public function roundId(): string
    {
        return $this->roundId;
    }

    public function municipalityId(): string
    {
        return $this->municipalityId;
    }

    /** @return array{kind: string, id?: string, suggestion?: string, token?: string} */
    private function matchSchool(string $name): array
    {
        $key = NameKey::normalize($name);
        if (isset($this->schools[$key])) {
            return ['kind' => 'existing', 'id' => $this->schools[$key]['id']];
        }
        $similar = array_values(array_filter($this->schools, fn (array $s): bool => NameKey::similarSchool($name, $s['name'])));
        if (count($similar) === 1) {
            return ['kind' => 'similar', 'suggestion' => $similar[0]['id'], 'token' => self::token('school', $similar[0]['id'], $key)];
        }

        return ['kind' => 'new'];
    }

    /** @return array{kind: string, id?: string, suggestion?: string, token?: string} */
    private function matchClass(string $name, bool $withSchool, ?string $schoolId): array
    {
        $key = NameKey::normalize($name);
        if ($withSchool) {
            if ($schoolId === null) {
                return ['kind' => 'new'];   // neues Schulhaus: neue Klasse
            }
            $inSchool = array_filter($this->classes, fn (array $c): bool => $c['school_id'] === $schoolId);
            foreach ($inSchool as $class) {
                if ($class['key'] === $key) {
                    return ['kind' => 'existing', 'id' => $class['id']];
                }
            }
            $similar = array_values(array_filter($inSchool, fn (array $c): bool => NameKey::similarClass($name, $c['name'])));

            return count($similar) === 1
                ? ['kind' => 'similar', 'suggestion' => $similar[0]['id'], 'token' => self::token('class', $similar[0]['id'], $key)]
                : ['kind' => 'new'];
        }
        // ohne Schulhaus: nur ein eindeutiger Treffer in der Gemeinde
        $same = array_values(array_filter($this->classes, fn (array $c): bool => $c['key'] === $key));

        return match (count($same)) {
            1 => ['kind' => 'existing', 'id' => $same[0]['id']],
            0 => ['kind' => 'no_school'],
            default => ['kind' => 'ambiguous'],
        };
    }

    /**
     * @param  array<array-key, string|null>  $values
     * @return array{kind: string, id?: string, suggestion?: string, token?: string}|null
     */
    private function matchTeacher(array $values): ?array
    {
        $email = $this->text($values['teacher_email'] ?? null);
        $family = $this->text($values['teacher_family_name'] ?? null);
        $given = $this->text($values['teacher_given_name'] ?? null);
        $text = $this->text($values['teacher_text'] ?? null);
        if ($email !== null) {
            $id = $this->teacherByEmail($email);
            if ($id !== null) {
                return ['kind' => 'existing', 'id' => $id];
            }

            // neue LP nur mit E-Mail und Name (Login, Entscheid Markus 09.12. Nr. 4)
            return $family !== null && $given !== null ? ['kind' => 'new'] : ['kind' => 'incomplete'];
        }
        if ($family !== null || $given !== null) {
            $search = (string) $given.' '.(string) $family;
        } elseif ($text !== null) {
            $search = $text;
        } else {
            return null;
        }
        $key = NameKey::normalize($search);
        $exact = array_values(array_filter($this->teachers, fn (array $t): bool => in_array($key, $t['keys'], true)));
        if (count($exact) === 1) {
            return ['kind' => 'existing', 'id' => $exact[0]['id']];
        }
        if (count($exact) > 1) {
            return ['kind' => 'ambiguous'];
        }
        $similar = array_values(array_filter($this->teachers, fn (array $t): bool => $key === $t['family_key']
            || (strlen($key) >= 6 && $t['keys'] !== [] && min(array_map(fn (string $k): int => levenshtein($key, $k), $t['keys'])) <= 2)));

        return match (count($similar)) {
            1 => ['kind' => 'similar', 'suggestion' => $similar[0]['id'], 'token' => self::token('teacher', $similar[0]['id'], $key)],
            0 => ['kind' => 'not_found'],
            default => ['kind' => 'ambiguous'],
        };
    }

    private function text(?string $value): ?string
    {
        $value = $value === null ? '' : trim($value);

        return $value === '' ? null : $value;
    }

    /**
     * Kennung eines Vorschlags: Art, ID des Vorschlags und HMAC des normalisierten Werts (gleicher Wert = gleiche
     * Kennung über alle Zeilen). Der Wert selbst – bei der KLP ein Name – steht nie im Zwischenstand (Auflage 458).
     */
    private static function token(string $type, string $id, string $key): string
    {
        return $type.':'.$id.':'.substr(hash_hmac('sha256', $key, HashKey::get()), 0, 20);
    }
}
