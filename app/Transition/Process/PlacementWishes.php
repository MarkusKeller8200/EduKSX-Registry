<?php

namespace App\Transition\Process;

use App\Models\PlacementWish;
use App\Models\SecondarySchoolHouse;
use App\Models\TransitionStudent;
use App\Support\Organization;
use Closure;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Zuteilungswünsche mit Auswahl (#204, Paket Z9, Entscheid D5 = U46, Auflagen 640–645): gemeinsame Prüfung und Anzeige
 * für die Verwaltung Sek (alle Kinder der Einschulung) und die Klassenlehrperson (nur eigene Klasse).
 *
 * - Ziel «mit / nicht mit Kind» nur ein eintretendes Kind derselben Einschulung, nie das Kind selbst; für die KLP nur
 *   aus der eigenen Klasse (Auflage 641). Schulhaus nur ein aktives Sek-Schulhaus der Schule.
 * - «Nicht mit Kind» nur, wer negative Wünsche sehen darf (Auflage 642); keine Begründung, kein Freitext (Auflage 640).
 * - Sicherheitsprotokoll nur mit IDs des Wunsches, des Kindes und der Einschulung; nie das Wunschziel, nie die Art.
 */
final class PlacementWishes
{
    /** Hinweis an der Auswahl (Auflage 640) */
    public const HINT = 'Wünsche sind unverbindlich. Bitte keine Begründung erfassen.';

    /**
     * Angaben eines Wunsches prüfen und als Spaltenwerte liefern (Freitext immer leer).
     *
     * @param  array<string, mixed>  $input
     * @param  (Closure(Builder<TransitionStudent>): void)|null  $limitTargets  weitere Einschränkung der Kinder (KLP: Klasse)
     * @return array{kind: string, secondary_school_house_id: string|null, target_student_id: string|null, teacher_name: string|null, content: null}
     */
    public static function validated(array $input, TransitionStudent $owner, bool $negative, ?Closure $limitTargets = null): array
    {
        $teacher = $input['teacher_name'] ?? null;
        $input['teacher_name'] = is_string($teacher) ? trim($teacher) : $teacher;
        $data = Validator::make($input, [
            'kind' => ['required', Rule::in(WishKind::selectable($negative))],
            'secondary_school_house_id' => ['nullable', 'required_if:kind,'.WishKind::SchoolHouse->value, 'uuid'],
            'target_student_id' => ['nullable', 'required_if:kind,'.WishKind::WithStudent->value, 'required_if:kind,'.WishKind::NotWithStudent->value, 'uuid'],
            'teacher_name' => ['nullable', 'required_if:kind,'.WishKind::WithTeacher->value, 'string', 'max:'.PlacementWish::MAX_TEACHER_NAME],
        ], [
            'kind.required' => 'Bitte die Art des Wunsches wählen.',
            'kind.in' => 'Bitte eine gültige Art wählen.',
            'secondary_school_house_id.required_if' => 'Bitte das Schulhaus wählen.',
            'target_student_id.required_if' => 'Bitte das Kind wählen.',
            'teacher_name.required_if' => 'Bitte den Namen der Lehrperson eintragen.',
            'teacher_name.max' => 'Der Name der Lehrperson darf höchstens '.PlacementWish::MAX_TEACHER_NAME.' Zeichen lang sein.',
        ])->validate();
        $kind = WishKind::from((string) $data['kind']);
        $values = ['kind' => $kind->value, 'secondary_school_house_id' => null, 'target_student_id' => null, 'teacher_name' => null, 'content' => null];

        if ($kind === WishKind::SchoolHouse) {
            $house = SecondarySchoolHouse::query()->active()->whereKey((string) $data['secondary_school_house_id'])->first();
            if ($house === null) {
                throw ValidationException::withMessages(['secondary_school_house_id' => 'Bitte ein Schulhaus aus der Liste wählen.']);
            }
            $values['secondary_school_house_id'] = $house->id;
        } elseif ($kind->needsStudent()) {
            $query = self::targets($owner);
            if ($limitTargets !== null) {
                $limitTargets($query);
            }
            $target = $query->whereKey((string) $data['target_student_id'])->first();
            if ($target === null) {
                throw ValidationException::withMessages(['target_student_id' => 'Bitte ein Kind aus der Liste wählen.']);
            }
            $values['target_student_id'] = $target->id;
        } else {
            $values['teacher_name'] = (string) $data['teacher_name'];
        }

        return $values;
    }

    /**
     * Mögliche Wunschziele: eintretende Kinder derselben Einschulung ausser dem Kind selbst.
     *
     * @return Builder<TransitionStudent>
     */
    public static function targets(TransitionStudent $owner): Builder
    {
        return TransitionStudent::query()->where('transition_round_id', $owner->transition_round_id)->entering()
            ->whereKeyNot($owner->id);
    }

    /** @return list<array{value: string, label: string}> aktive Sek-Schulhäuser, mit $archived alle */
    public static function houseOptions(bool $archived = false): array
    {
        return array_values(SecondarySchoolHouse::query()->when(! $archived, fn (Builder $q) => $q->active())->ordered()->get()
            ->map(fn (SecondarySchoolHouse $h): array => ['value' => $h->id, 'label' => $h->name])->all());
    }

    /**
     * Kinder zur Auswahl, «Name, Vorname (Klasse)».
     *
     * @param  Collection<int, TransitionStudent>  $students
     * @return list<array{value: string, label: string}>
     */
    public static function studentOptions(Collection $students): array
    {
        return array_values($students->map(fn (TransitionStudent $s): array => ['value' => $s->id, 'label' => self::studentLabel($s)])->all());
    }

    public static function studentLabel(TransitionStudent $student): string
    {
        return $student->family_name.', '.$student->given_name.' ('.$student->className().')';
    }

    /** Inhalt des Wunsches zur Anzeige: Schulhaus, Kind, Lehrperson, noch nicht zugeordneter Name oder bisheriger Freitext. */
    public static function detail(PlacementWish $wish): string
    {
        if ($wish->secondary_school_house_id !== null) {
            return $wish->house->name ?? '–';
        }
        if ($wish->target_student_id !== null) {
            return $wish->target !== null ? self::studentLabel($wish->target) : '–';
        }

        return $wish->teacher_name ?? $wish->named_person ?? $wish->content ?? '';
    }

    /**
     * Löscht alle Wünsche, die das Kind haben oder nennen (Auflagen 267, 644). Über die Modelle, damit die Historie den
     * Eintrag ohne Werte erhält.
     */
    public static function deleteFor(TransitionStudent $student): int
    {
        $count = 0;
        $wishes = PlacementWish::query()
            ->where(fn (Builder $q) => $q->where('transition_student_id', $student->id)->orWhere('target_student_id', $student->id))
            ->get();
        foreach ($wishes as $wish) {
            $wish->delete();
            $count++;
        }

        return $count;
    }

    public static function log(string $action, PlacementWish $wish, TransitionStudent $student, ?Actor $actor = null): void
    {
        SecurityLog::record($action, Organization::id(), [
            'wish_id' => $wish->id,
            'student_id' => $student->id,
            'round_id' => $student->transition_round_id,
            'source' => $wish->source,
        ], null, $actor);
    }
}
