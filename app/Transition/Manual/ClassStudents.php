<?php

namespace App\Transition\Manual;

use App\Models\TransitionClass;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Transition\ClassStatus;
use App\Transition\NameKey;
use App\Transition\RoundLock;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Bereits erfasste Kinder ohne Klasse einer Klasse zuweisen, durch die Sekundarschule (#634). Nur Kinder derselben
 * Schulgemeinde und Einschulung; eine bestehende Zuteilung bleibt unberührt. Alles wird unter Sperre nochmals geprüft,
 * eine unpassende Auswahl lehnt die ganze Anfrage ab (Auflage 1722). Sicherheitsereignisse nur mit IDs und Anzahl.
 */
final class ClassStudents
{
    public const CLASS_SUBMITTED = 'Die Klasse ist abgeschlossen. Kinder lassen sich nicht mehr zuweisen.';

    private const CHANGED = 'Die Auswahl passt nicht mehr, z. B. weil ein Kind inzwischen eine Klasse hat. Es wurde nichts zugewiesen; bitte neu öffnen.';

    public function __construct(private readonly MunicipalityClasses $classes) {}

    /** Warum sich keine Kinder zuweisen lassen, oder null. */
    public static function blocked(TransitionClass $class): ?string
    {
        return match (true) {
            $class->round->isClosed() => RoundLock::MESSAGE,
            $class->round->isHeld() => RoundLock::HELD,
            $class->status === ClassStatus::Submitted => self::CLASS_SUBMITTED,
            $class->school->municipality->archived_at !== null => MunicipalityClasses::ARCHIVED,
            default => null,
        };
    }

    /**
     * Kinder ohne Klasse mit Name und Vorname, keine bei gesperrter Klasse oder Einschulung. Das Geburtsdatum steht nur bei gleichem Namen und nur mit `$withBirth`.
     *
     * @return list<array{id: string, name: string, born_on: string|null, same_name: bool}>
     */
    public function candidates(User $user, TransitionClass $class, bool $withBirth): array
    {
        if (self::blocked($class) !== null) {
            return [];
        }
        $students = $this->query($class)->orderBy('family_name')->orderBy('given_name')->get(['id', 'family_name', 'given_name', 'born_on']);
        $key = fn (TransitionStudent $s): string => NameKey::normalize($s->family_name.' '.$s->given_name);
        $count = $students->countBy($key);
        $this->log('class.unassigned_read', $user, $class, $students->count());

        return array_values($students->map(function (TransitionStudent $s) use ($key, $count, $withBirth): array {
            $same = $count->get($key($s), 0) > 1;

            return [
                'id' => $s->id,
                'name' => $s->family_name.', '.$s->given_name,
                'born_on' => $same && $withBirth ? $s->born_on->toDateString() : null,
                'same_name' => $same,
            ];
        })->all());
    }

    /** @param  list<string>  $ids */
    public function assign(User $user, TransitionClass $class, array $ids): int
    {
        $this->classes->write($class->school->municipality, $class->transition_round_id, function () use ($class, $ids): void {
            $locked = TransitionClass::query()->with(['round', 'school.municipality'])->whereKey($class->id)->lockForUpdate()->firstOrFail();
            $blocked = self::blocked($locked);
            if ($blocked !== null) {
                throw ValidationException::withMessages(['student_ids' => $blocked]);
            }
            $students = $this->query($locked)->whereIn('id', $ids)->lockForUpdate()->get();
            if ($students->count() !== count($ids)) {
                throw ValidationException::withMessages(['student_ids' => self::CHANGED]);
            }
            foreach ($students as $student) {
                $student->transition_class_id = $locked->id;
                $student->save();
            }
        });
        $this->log('class.students_assigned', $user, $class, count($ids));

        return count($ids);
    }

    /** @return Builder<TransitionStudent> */
    private function query(TransitionClass $class): Builder
    {
        return TransitionStudent::query()->where('transition_round_id', $class->transition_round_id)
            ->where('sending_municipality_id', $class->sending_municipality_id)->entering()->withoutClass();
    }

    private function log(string $action, User $user, TransitionClass $class, int $count): void
    {
        SecurityLog::record($action, $class->organization_id, ['class_id' => $class->id, 'students' => $count], actor: new Actor('user', $user->id));
    }
}
