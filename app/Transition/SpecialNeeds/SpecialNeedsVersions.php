<?php

namespace App\Transition\SpecialNeeds;

use App\Models\TransitionForm;
use App\Models\TransitionMeasure;
use App\Models\TransitionSpecialNeeds;
use App\Models\TransitionStudent;
use App\Support\Organization;
use App\Transition\Form\DocumentCodes;
use App\Transition\Form\FormConflict;
use App\Transition\Form\TransitionFormService;
use App\Transition\Handover\HandoverConsent;
use App\Transition\MeasureType;
use App\Transition\Recommendation;
use App\Transition\RecordsAccessStatus;
use App\Transition\RoundLock;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Fassungen der Beilage «Fördermassnahmen» je abgebende Lehrperson (#1044, KONZEPT-IDENT UT9 e und j, Auflagen 2708, 2711–2713).
 *
 * Die Fassungen sind die einzige Quelle. Die Spalten in `transition_forms` und die Zeilen in `transition_measures`, aus denen die Schule liest,
 * druckt und löscht, entstehen nach jedem Speichern neu. Der Stand des Formulars (`lock_version`) steigt dabei nicht: Er verriete der
 * Lehrperson, dass jemand anders etwas erfasst hat. Angaben von vor der Umstellung werden vor der ersten Fassung selbst eine.
 */
final class SpecialNeedsVersions
{
    /** Felder einer Fassung, die in `transition_forms` stehen; ohne die Massnahmen */
    public const FIELDS = [
        'disadvantage_compensation', 'disadvantage_compensation_note', 'special_attention', 'special_attention_note',
        'special_needs_teacher_signed_on', 'parents_confirmed_completeness_on', 'records_access_status', 'records_access_acknowledged_on',
    ];

    private const FLAGS = ['disadvantage_compensation', 'special_attention'];

    private const NOTES = ['disadvantage_compensation_note', 'special_attention_note'];

    /** Nur einmal je Kind: Widersprechen sich Fassungen, bleibt das Feld leer, und die Schule sieht beide Werte */
    private const SINGLE = [
        'special_needs_teacher_signed_on' => 'Unterschrift der Lehrperson am',
        'parents_confirmed_completeness_on' => 'Vollständigkeit bestätigt am',
        'records_access_status' => 'Einsicht in Akten',
        'records_access_acknowledged_on' => 'Einsicht in Akten, zur Kenntnis genommen am',
    ];

    private const MEASURE = ['measure_type', 'detail', 'started_in', 'provider_name', 'recommendation'];

    /** @return Collection<int, TransitionSpecialNeeds> in fester Reihenfolge, damit gleiche Angaben gleiche Dokumentcodes ergeben */
    public static function of(TransitionStudent $student): Collection
    {
        return TransitionSpecialNeeds::query()->where('transition_student_id', $student->id)->with('teacher')->orderBy('created_at')->orderBy('id')->get();
    }

    /**
     * Was Lehrpersonen dieser Klasse sehen: nur Fassungen abgebender Lehrpersonen, erfasst in der Klasse, in der das Kind heute ist und zu
     * der der Zugang gehört (Auflage 2712).
     *
     * @return Collection<int, TransitionSpecialNeeds>
     */
    public static function forClass(TransitionStudent $student, string $classId): Collection
    {
        $current = TransitionStudent::query()->whereKey($student->id)->value('transition_class_id');

        return $current !== $classId ? new Collection : self::of($student)
            ->filter(fn (TransitionSpecialNeeds $v): bool => $v->origin === TransitionSpecialNeeds::TEACHER && $v->transition_class_id === $classId)->values();
    }

    /**
     * Eigene Fassung speichern. Geprüft wird nur ihr eigener Stand.
     *
     * @param  array<string, mixed>  $data  geprüfte Angaben
     * @return int neuer Stand der eigenen Fassung
     *
     * @throws FormConflict
     */
    public static function save(TransitionStudent $student, string $classId, string $teacherId, array $data, bool $complete, int $version): int
    {
        return self::change($student, $classId, function (TransitionForm $form) use ($student, $classId, $teacherId, $data, $complete, $version): int {
            self::adoptUnknown($student, $form);
            $own = self::own($student, $classId, $teacherId);
            if (($own->lock_version ?? 0) !== $version) {
                throw new FormConflict;
            }
            $own ??= (new TransitionSpecialNeeds)->fill(['transition_student_id' => $student->id, 'origin' => TransitionSpecialNeeds::TEACHER, 'transition_class_id' => $classId, 'transition_teacher_id' => $teacherId]);
            $content = self::content($data);
            if (! $own->exists || $own->content !== $content) {
                $own->content = $content;
            }
            $own->completed_at = $complete ? ($own->completed_at ?? now()) : null;
            // Stand 0 heisst «noch keine Fassung»; darum beginnt eine neue bei 1
            $own->exists ? $own->touch() : $own->forceFill(['lock_version' => 1])->save();

            return $own->refresh()->lock_version;
        });
    }

    /** Nur die eigene Fassung löschen; was andere erfasst haben, bleibt, ohne dass es jemand erfährt. */
    public static function delete(TransitionStudent $student, string $classId, string $teacherId, int $version): void
    {
        self::change($student, $classId, function (TransitionForm $form) use ($student, $classId, $teacherId, $version): int {
            self::adoptUnknown($student, $form);
            $own = self::own($student, $classId, $teacherId);
            if ($own !== null && $own->lock_version !== $version) {
                throw new FormConflict;
            }
            $own?->delete();

            return 0;
        });
    }

    /** Alle Fassungen löschen, zusammen mit der Sicht der Schule (Aufrufer). */
    public static function forget(string $studentId): int
    {
        $versions = TransitionSpecialNeeds::query()->where('transition_student_id', $studentId)->get();
        $versions->each->delete();

        return $versions->count();
    }

    /**
     * Widersprüche zwischen den Fassungen, für die Schule mit Herkunft.
     *
     * @return list<string>
     */
    public static function conflicts(TransitionStudent $student): array
    {
        $versions = self::of($student);
        $conflicts = [];
        foreach (self::SINGLE as $field => $label) {
            $values = self::distinct($versions, $field);
            if (count($values) > 1) {
                $conflicts[] = $label.': '.implode(' / ', array_map(function (string $value) use ($versions, $field): string {
                    $names = $versions->filter(fn (TransitionSpecialNeeds $v): bool => ($v->values()[$field] ?? null) === $value)->map(self::author(...))->unique()->implode(', ');

                    return self::display($field, $value).' ('.$names.')';
                }, $values));
            }
        }

        return $conflicts;
    }

    /**
     * Inhalt einer Fassung zum Lesen.
     *
     * @return list<array{label: string, text: string}>
     */
    public static function lines(TransitionSpecialNeeds $version): array
    {
        $lines = [];
        foreach ($version->measures() as $measure) {
            $lines[] = ['label' => MeasureType::tryFrom((string) $measure['measure_type'])?->label() ?? 'Massnahme', 'text' => implode(', ', array_filter([
                $measure['detail'], $measure['started_in'] === null ? null : 'seit '.$measure['started_in'], $measure['provider_name'],
                $measure['recommendation'] === null ? null : 'Empfehlung: '.(Recommendation::tryFrom($measure['recommendation'])?->label() ?? $measure['recommendation']),
            ])) ?: 'ohne weitere Angaben'];
        }
        $values = $version->values();
        foreach (['disadvantage_compensation' => 'Nachteilsausgleich', 'special_attention' => 'Besonderes Augenmerk'] as $field => $label) {
            if (($values[$field] ?? null) === true || ($values[$field.'_note'] ?? null) !== null) {
                $lines[] = ['label' => $label, 'text' => $values[$field.'_note'] ?? 'ja'];
            }
        }
        foreach (self::SINGLE as $field => $label) {
            if (($values[$field] ?? null) !== null) {
                $lines[] = ['label' => $label, 'text' => self::display($field, $values[$field])];
            }
        }

        return $lines;
    }

    public static function author(TransitionSpecialNeeds $version): string
    {
        return match (true) {
            $version->origin === TransitionSpecialNeeds::UNKNOWN => 'unbekannt, vor der Umstellung erfasst',
            $version->teacher === null => 'abgebende Lehrperson',
            default => $version->teacher->given_name.' '.$version->teacher->family_name,
        };
    }

    /**
     * Wer seine Fassung begonnen, aber nicht fertig hat; für die Schule, damit die Beilage nicht unbemerkt liegen bleibt.
     *
     * @return list<string>
     */
    public static function unfinished(TransitionStudent $student): array
    {
        return array_values(self::current($student, self::of($student))->whereNull('completed_at')->map(self::author(...))->unique()->all());
    }

    /**
     * Fassungen, die für «ausgefüllt» zählen: jene der heutigen Klasse. Was niemand mehr fertigstellen kann (unbekannte Herkunft, frühere
     * Klasse), hält die Beilage nicht auf.
     *
     * @param  Collection<int, TransitionSpecialNeeds>  $versions
     * @return Collection<int, TransitionSpecialNeeds>
     */
    private static function current(TransitionStudent $student, Collection $versions): Collection
    {
        return $versions->filter(fn (TransitionSpecialNeeds $v): bool => $v->origin === TransitionSpecialNeeds::TEACHER && $v->transition_class_id === $student->transition_class_id)->values();
    }

    /** @param  \Closure(TransitionForm): int  $change */
    private static function change(TransitionStudent $student, string $classId, \Closure $change): int
    {
        return DB::transaction(function () use ($student, $classId, $change): int {
            RoundLock::assertAccessible($student->transition_round_id);
            // zuerst das Kind, dann das Formular: gleiche Reihenfolge wie beim Speichern des Formulars
            $locked = TransitionStudent::query()->whereKey($student->id)->lockForUpdate()->first();
            // inzwischen «nicht eintretend» oder in einer anderen Klasse: nichts mehr anlegen
            abort_if($locked === null || $locked->not_entering_at !== null || $locked->transition_class_id !== $classId, 404);
            $form = TransitionForm::query()->where('transition_student_id', $student->id)->lockForUpdate()->first()
                ?? TransitionForm::query()->create(['transition_student_id' => $student->id]);
            if ($form->submitted_at !== null) {
                throw ValidationException::withMessages(['form' => 'Das Formular ist abgeschlossen. Änderungen sind nur über die Verwaltung möglich.']);
            }
            if (! HandoverConsent::collects($student->refresh()->unsetRelation('guardians'))) {
                throw ValidationException::withMessages(['form' => TransitionFormService::FURTHER_CLOSED]);
            }
            $result = $change($form);
            self::rebuild($student, $form);
            $student->unsetRelation('form')->unsetRelation('measures');

            return $result;
        });
    }

    private static function own(TransitionStudent $student, string $classId, string $teacherId): ?TransitionSpecialNeeds
    {
        return TransitionSpecialNeeds::query()->where('transition_student_id', $student->id)->where('origin', TransitionSpecialNeeds::TEACHER)
            ->where('transition_class_id', $classId)->where('transition_teacher_id', $teacherId)->lockForUpdate()->first();
    }

    /** Was schon ohne Fassung dasteht, wird selbst eine, mit unbekannter Herkunft; sonst wäre es danach nicht mehr zu unterscheiden. */
    private static function adoptUnknown(TransitionStudent $student, TransitionForm $form): void
    {
        if (TransitionSpecialNeeds::query()->where('transition_student_id', $student->id)->exists()
            || ($form->special_needs_completed_at === null && ! TransitionFormService::hasSpecialNeedsData($form))) {
            return;
        }
        $data = ['measures' => TransitionMeasure::query()->where('transition_student_id', $student->id)->orderBy('id')->get()
            ->map(fn (TransitionMeasure $m): array => $m->only(self::MEASURE))->all()];
        foreach (self::FIELDS as $field) {
            $value = $form->{$field};
            $data[$field] = $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value;
        }
        TransitionSpecialNeeds::query()->create(['transition_student_id' => $student->id, 'origin' => TransitionSpecialNeeds::UNKNOWN,
            'content' => self::content($data), 'completed_at' => $form->special_needs_completed_at]);
    }

    /** Sicht der Schule neu rechnen, ohne Ereignisse und ohne neuen Stand des Formulars; die Historie führt die Fassung. */
    private static function rebuild(TransitionStudent $student, TransitionForm $form): void
    {
        $versions = self::of($student);
        $measures = [];
        foreach ($versions as $version) {
            foreach ($version->measures() as $measure) {
                $measures[json_encode($measure, JSON_THROW_ON_ERROR)] = $measure;
            }
        }
        $values = [];
        foreach (self::FLAGS as $field) {
            $set = $versions->map(fn (TransitionSpecialNeeds $v): mixed => $v->values()[$field] ?? null)->filter(fn (mixed $value): bool => $value !== null);
            $values[$field] = $set->isEmpty() ? null : $set->contains(true);
        }
        foreach (self::NOTES as $field) {
            $values[$field] = implode("\n", self::distinct($versions, $field)) ?: null;
        }
        foreach (array_keys(self::SINGLE) as $field) {
            $single = self::distinct($versions, $field);
            $values[$field] = count($single) === 1 ? $single[0] : null;
        }
        $form->forceFill($values + [
            'special_needs_required' => $versions->isNotEmpty(),
            'special_needs_completed_at' => self::current($student, $versions)->every(fn (TransitionSpecialNeeds $v): bool => $v->completed_at !== null) ? $versions->max('completed_at') : null,
        ]);
        $columns = [...self::FIELDS, 'special_needs_required', 'special_needs_completed_at'];
        TransitionForm::query()->whereKey($form->id)->toBase()->update(array_intersect_key($form->getAttributes(), array_flip($columns)));
        $form->syncOriginalAttributes($columns);

        TransitionMeasure::query()->where('transition_student_id', $student->id)->toBase()->delete();
        TransitionMeasure::withoutEvents(function () use ($measures, $student): void {
            foreach ($measures as $measure) {
                (new TransitionMeasure)->forceFill($measure + ['organization_id' => Organization::id(), 'transition_student_id' => $student->id])->save();
            }
        });
        if ($versions->isEmpty()) {
            // ein früher gedrucktes Blatt gehört zu nichts mehr
            DocumentCodes::forget($student, DocumentCodes::SPECIAL_NEEDS);
        }
    }

    /** @param  array<string, mixed>  $data */
    private static function content(array $data): string
    {
        $text = fn (mixed $value): ?string => $value === null || trim((string) $value) === '' ? null : trim((string) $value);
        $content = ['measures' => array_map(
            fn (mixed $measure): array => array_combine(self::MEASURE, array_map(fn (string $key): ?string => $text(((array) $measure)[$key] ?? null), self::MEASURE)),
            array_values((array) ($data['measures'] ?? [])),
        )];
        foreach (self::FIELDS as $field) {
            $value = $data[$field] ?? null;
            $content[$field] = in_array($field, self::FLAGS, true) ? ($value === null ? null : (bool) $value) : $text($value);
        }

        return json_encode($content, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  Collection<int, TransitionSpecialNeeds>  $versions
     * @return list<string>
     */
    private static function distinct(Collection $versions, string $field): array
    {
        return array_values($versions->map(fn (TransitionSpecialNeeds $v): mixed => $v->values()[$field] ?? null)->filter(fn (mixed $v): bool => is_string($v) && $v !== '')->unique()->all());
    }

    private static function display(string $field, string $value): string
    {
        return $field === 'records_access_status' ? (RecordsAccessStatus::tryFrom($value)?->label() ?? $value) : Carbon::parse($value)->format('d.m.Y');
    }
}
