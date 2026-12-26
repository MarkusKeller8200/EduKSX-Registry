<?php

namespace App\Transition\Manual;

use App\Models\SecondaryHouseRule;
use App\Models\SendingMunicipality;
use App\Models\SendingSchool;
use App\Models\SendingSchoolHead;
use App\Models\TransitionClass;
use App\Models\TransitionClassTeacher;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Transition\ClassStatus;
use App\Transition\NameKey;
use App\Transition\RoundLock;
use App\Transition\RoundStatus;
use Closure;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Eloquent\StaleModel;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Schulhäuser und 6. Klassen einer Primarschulgemeinde durch die Sekundarschule (#596, AD48), unabhängig von einem
 * Lieferauftrag der Primarschule. Namen gelten wie beim Import über NameKey, darum legt eine Liste mit denselben Namen
 * nichts doppelt an. Klassen nur in Einschulungen, die nicht abgeschlossen sind.
 *
 * Hier nur Namen und Gründe, keine Personen und keine Zahlen dazu (Auflage 1592); Lehrpersonen und Schulleitungen
 * führt MunicipalityPeople. Löschen nur, solange
 * nichts daran hängt, unter Sperre geprüft (Auflage 1593). Sicherheitsereignisse nur mit IDs und Feldnamen (1594).
 */
final class MunicipalityClasses
{
    public const ARCHIVED = 'Die Schulgemeinde ist archiviert.';

    public const SCHOOL_IN_USE = 'Zum Schulhaus gibt es noch Klassen, Schulleitungen oder eine Regel für die Einteilung.';

    public const CLASS_IN_USE = 'Zur Klasse gibt es schon Kinder, Lehrpersonen oder eine Einladung.';

    public const CLASS_SUBMITTED = 'Die Klasse ist abgeschlossen.';

    public const CLASS_FIXED = 'Das Schulhaus lässt sich nicht mehr wechseln, weil die Klasse schon eingeladen ist.';

    private const SCHOOL_TAKEN = 'Dieses Schulhaus gibt es in der Schulgemeinde schon.';

    private const CLASS_TAKEN = 'Diese Klasse gibt es im Schulhaus schon.';

    /**
     * Angaben für die Seite der Schulgemeinde.
     *
     * @return array{schools: list<array{id: string, name: string, postal_street: string, postal_locality: string, lock_version: int, delete_blocked: string|null}>, rounds: list<array{id: string, name: string, classes: list<array{id: string, name: string, school_id: string, school: string, lock_version: int, edit_blocked: string|null, school_blocked: string|null, delete_blocked: string|null}>}>}
     */
    public function overview(SendingMunicipality $municipality): array
    {
        $schools = SendingSchool::query()->where('sending_municipality_id', $municipality->id)->get()
            ->sortBy(fn (SendingSchool $s): string => NameKey::normalize($s->name), SORT_NATURAL)->values();
        $names = $schools->mapWithKeys(fn (SendingSchool $s): array => [$s->id => $s->name]);
        $used = TransitionClass::query()->where('sending_municipality_id', $municipality->id)->distinct()->pluck('sending_school_id')
            // auch aus abgeschlossenen Einschulungen, die hier nicht erscheinen (Auflage 1593)
            ->merge(SendingSchoolHead::query()->whereIn('sending_school_id', $schools->pluck('id'))->distinct()->pluck('sending_school_id'))
            ->merge(SecondaryHouseRule::query()->whereIn('sending_school_id', $schools->pluck('id'))->distinct()->pluck('sending_school_id'))->all();
        $rounds = TransitionRound::query()->where('status', '!=', RoundStatus::Closed->value)->orderByDesc('school_year_start')->orderBy('name')->get();
        $classes = TransitionClass::query()->where('sending_municipality_id', $municipality->id)->whereIn('transition_round_id', $rounds->pluck('id'))->get()
            ->sortBy(fn (TransitionClass $c): string => NameKey::normalize($names->get($c->sending_school_id, '').' '.$c->name), SORT_NATURAL);

        return [
            'schools' => array_values($schools->map(fn (SendingSchool $s): array => [
                'id' => $s->id,
                'name' => $s->name,
                'postal_street' => $s->postal_street ?? '',
                'postal_locality' => $s->postal_locality ?? '',
                'lock_version' => $s->lock_version,
                'delete_blocked' => in_array($s->id, $used, true) ? self::SCHOOL_IN_USE : null,
            ])->all()),
            'rounds' => array_values($rounds->map(fn (TransitionRound $round): array => [
                'id' => $round->id,
                'name' => $round->name,
                'classes' => $this->classRows($classes->where('transition_round_id', $round->id), $names),
            ])->all()),
        ];
    }

    /** @param  array{name: string, postal_street: string|null, postal_locality: string|null}  $data */
    public function createSchool(User $user, SendingMunicipality $municipality, array $data): SendingSchool
    {
        $school = $this->write($municipality, null, function () use ($municipality, $data): SendingSchool {
            $this->assertSchoolNameFree($municipality, $data['name']);

            return ManualEntry::unique('name', self::SCHOOL_TAKEN, fn (): SendingSchool => SendingSchool::query()->create([
                'sending_municipality_id' => $municipality->id,
            ] + $data));
        });
        $this->log('school_created', $user, $municipality, ['school_id' => $school->id]);

        return $school;
    }

    /**
     * Der Name gilt für alle Einschulungen, auch mit Klassen: Das darf nur die Sekundarschule (vgl. Auflage 509).
     *
     * @param  array{name: string, postal_street: string|null, postal_locality: string|null}  $data
     */
    public function updateSchool(User $user, SendingMunicipality $municipality, string $id, array $data, mixed $lockVersion): void
    {
        $fields = $this->write($municipality, null, function () use ($municipality, $id, $data, $lockVersion): array {
            $school = $this->school($municipality, $id);
            $school->assertLockVersion($lockVersion);
            // Altbestand mit gleichem Namen (Schlüssel «key#id») bleibt änderbar, solange der Name gleich bleibt
            if ($data['name'] !== $school->name) {
                $this->assertSchoolNameFree($municipality, $data['name'], $school->id);
            }
            $school->fill($data);
            $fields = array_values(array_intersect(array_keys($school->getDirty()), ['name', 'postal_street', 'postal_locality']));
            ManualEntry::unique('name', self::SCHOOL_TAKEN, fn () => $school->save());

            return $fields;
        });
        $this->log('school_updated', $user, $municipality, ['school_id' => $id, 'fields' => $fields]);
    }

    public function deleteSchool(User $user, SendingMunicipality $municipality, string $id): void
    {
        $this->write($municipality, null, function () use ($municipality, $id): void {
            $school = $this->school($municipality, $id);
            if (TransitionClass::query()->where('sending_school_id', $school->id)->exists() || SendingSchoolHead::query()->where('sending_school_id', $school->id)->exists()
                || SecondaryHouseRule::query()->where('sending_school_id', $school->id)->exists()) {
                throw ValidationException::withMessages(['school' => self::SCHOOL_IN_USE]);
            }
            $school->delete();
        });
        $this->log('school_deleted', $user, $municipality, ['school_id' => $id]);
    }

    public function createClass(User $user, SendingMunicipality $municipality, TransitionRound $round, string $schoolId, string $name): TransitionClass
    {
        $class = $this->write($municipality, $round->id, function () use ($municipality, $round, $schoolId, $name): TransitionClass {
            $school = $this->chosenSchool($municipality, $schoolId);
            $this->assertClassNameFree($round->id, $school, $name);

            return ManualEntry::unique('name', self::CLASS_TAKEN, fn (): TransitionClass => TransitionClass::query()->create([
                'transition_round_id' => $round->id, 'sending_school_id' => $school->id, 'name' => $name,
            ]));
        });
        $this->log('class_created', $user, $municipality, ['round_id' => $round->id, 'class_id' => $class->id]);

        return $class;
    }

    public function updateClass(User $user, SendingMunicipality $municipality, string $id, string $schoolId, string $name, mixed $lockVersion): void
    {
        $fields = $this->write($municipality, $this->roundOfClass($municipality, $id), function () use ($municipality, $id, $schoolId, $name, $lockVersion): array {
            $class = $this->transitionClass($municipality, $id);
            $class->assertLockVersion($lockVersion);
            if ($class->status === ClassStatus::Submitted) {
                throw ValidationException::withMessages(['class' => self::CLASS_SUBMITTED]);
            }
            $school = $this->chosenSchool($municipality, $schoolId);
            if ($school->id !== $class->sending_school_id && ManualEntry::classLocked($class) !== null) {
                throw ValidationException::withMessages(['school_id' => self::CLASS_FIXED]);
            }
            if ($name !== $class->name || $school->id !== $class->sending_school_id) {
                $this->assertClassNameFree($class->transition_round_id, $school, $name, $class->id);
            }
            $class->fill(['name' => $name, 'sending_school_id' => $school->id]);
            $fields = array_values(array_intersect(array_keys($class->getDirty()), ['name', 'sending_school_id']));
            ManualEntry::unique('name', self::CLASS_TAKEN, fn () => $class->save());

            return $fields;
        });
        $this->log('class_updated', $user, $municipality, ['class_id' => $id, 'fields' => $fields]);
    }

    public function deleteClass(User $user, SendingMunicipality $municipality, string $id): void
    {
        $this->write($municipality, $this->roundOfClass($municipality, $id), function () use ($municipality, $id): void {
            $class = $this->transitionClass($municipality, $id);
            if ($this->occupied([$class->id]) !== [] || ManualEntry::classLocked($class) !== null) {
                throw ValidationException::withMessages(['class' => self::CLASS_IN_USE]);
            }
            $class->delete();
        });
        $this->log('class_deleted', $user, $municipality, ['class_id' => $id]);
    }

    /**
     * @param  Collection<int, TransitionClass>  $classes
     * @param  Collection<string, string>  $schoolNames
     * @return list<array{id: string, name: string, school_id: string, school: string, lock_version: int, edit_blocked: string|null, school_blocked: string|null, delete_blocked: string|null}>
     */
    private function classRows(Collection $classes, Collection $schoolNames): array
    {
        $occupied = $this->occupied(array_values($classes->map(fn (TransitionClass $c): string => $c->id)->all()));

        return array_values($classes->map(function (TransitionClass $class) use ($schoolNames, $occupied): array {
            $locked = ManualEntry::classLocked($class) !== null;

            return [
                'id' => $class->id,
                'name' => $class->name,
                'school_id' => $class->sending_school_id,
                'school' => (string) $schoolNames->get($class->sending_school_id, ''),
                'lock_version' => $class->lock_version,
                'edit_blocked' => $class->status === ClassStatus::Submitted ? self::CLASS_SUBMITTED : null,
                'school_blocked' => $locked ? self::CLASS_FIXED : null,
                'delete_blocked' => $locked || in_array($class->id, $occupied, true) ? self::CLASS_IN_USE : null,
            ];
        })->all());
    }

    /**
     * Klassen mit Kindern oder Lehrpersonen; nur ob, nie wie viele.
     *
     * @param  list<string>  $ids
     * @return list<string>
     */
    private function occupied(array $ids): array
    {
        return array_values(array_unique([
            ...TransitionStudent::query()->whereIn('transition_class_id', $ids)->distinct()->pluck('transition_class_id')->all(),
            ...TransitionClassTeacher::query()->whereIn('transition_class_id', $ids)->distinct()->pluck('transition_class_id')->all(),
        ]));
    }

    /**
     * Sperrt zuerst die Einschulung (wie beim Abschluss und in ManualEntry), danach die Schulgemeinde: gleichzeitiges
     * Abschliessen, Archivieren und Erfassen warten aufeinander. Ohne `$roundId` nur die Schulgemeinde.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function write(SendingMunicipality $municipality, ?string $roundId, Closure $callback): mixed
    {
        try {
            return DB::transaction(function () use ($municipality, $roundId, $callback): mixed {
                if ($roundId !== null) {
                    RoundLock::assertWritable(TransitionRound::query()->whereKey($roundId)->sharedLock()->firstOrFail(), 'class');
                }
                $locked = SendingMunicipality::query()->whereKey($municipality->id)->lockForUpdate()->firstOrFail();
                if ($locked->archived_at !== null) {
                    throw ValidationException::withMessages(['school' => self::ARCHIVED]);
                }

                return $callback();
            });
        } catch (StaleModel) {
            throw ValidationException::withMessages(['school' => ManualEntry::STALE]);
        }
    }

    /** @param  array<string, mixed>  $details */
    public function log(string $action, User $user, SendingMunicipality $municipality, array $details): void
    {
        SecurityLog::record('municipality.'.$action, $municipality->organization_id, ['municipality_id' => $municipality->id] + $details, actor: new Actor('user', $user->id));
    }

    /** Schulhaus dieser Schulgemeinde, sonst 404. */
    private function school(SendingMunicipality $municipality, string $id): SendingSchool
    {
        return SendingSchool::query()->where('sending_municipality_id', $municipality->id)->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    public function chosenSchool(SendingMunicipality $municipality, string $id): SendingSchool
    {
        $school = SendingSchool::query()->where('sending_municipality_id', $municipality->id)->whereKey($id)->sharedLock()->first();
        if (! $school instanceof SendingSchool) {
            throw ValidationException::withMessages(['school_id' => 'Bitte ein Schulhaus dieser Schulgemeinde wählen.']);
        }

        return $school;
    }

    /** Einschulung der Klasse, vor der Sperre gelesen; eine Klasse wechselt die Einschulung nie. */
    private function roundOfClass(SendingMunicipality $municipality, string $id): string
    {
        return TransitionClass::query()->where('sending_municipality_id', $municipality->id)->whereKey($id)->firstOrFail()->transition_round_id;
    }

    /** Klasse dieser Schulgemeinde, sonst 404. */
    private function transitionClass(SendingMunicipality $municipality, string $id): TransitionClass
    {
        return TransitionClass::query()->where('sending_municipality_id', $municipality->id)->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    private function assertSchoolNameFree(SendingMunicipality $municipality, string $name, ?string $except = null): void
    {
        if (SendingSchool::query()->where('sending_municipality_id', $municipality->id)->where('name_key', NameKey::normalize($name))
            ->when($except !== null, fn ($q) => $q->whereKeyNot($except))->exists()) {
            throw ValidationException::withMessages(['name' => self::SCHOOL_TAKEN]);
        }
    }

    private function assertClassNameFree(string $roundId, SendingSchool $school, string $name, ?string $except = null): void
    {
        if (TransitionClass::query()->where('transition_round_id', $roundId)->where('sending_school_id', $school->id)->where('name_key', NameKey::normalize($name))
            ->when($except !== null, fn ($q) => $q->whereKeyNot($except))->exists()) {
            throw ValidationException::withMessages(['name' => self::CLASS_TAKEN]);
        }
    }
}
