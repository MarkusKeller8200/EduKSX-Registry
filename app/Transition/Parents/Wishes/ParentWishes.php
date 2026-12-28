<?php

namespace App\Transition\Parents\Wishes;

use App\Models\ParentAccess;
use App\Models\PlacementWish;
use App\Models\SecondarySchoolHouse;
use App\Models\TransitionStudent;
use App\Support\RegistrySettings;
use App\Transition\Deadline;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Process\PlacementWishes;
use App\Transition\Process\WishKind;
use App\Transition\Process\WishOutcome;
use App\Transition\Process\WishReason;
use App\Transition\RoundLock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Einteilungsgesuch im Elternzugang (#746, Entscheid E7 = U102, Auflagen 1996–1999, 2030–2033):
 *
 * - nur mit dem Systemschalter (Vorgabe aus) und bis zum Ende der Frist «Einteilungsgesuche bis»; ohne Frist geschlossen
 * - höchstens ein Gesuch je Person und Art; ein neues ersetzt das bisherige, zurückziehen löscht sofort
 * - «mit / nicht mit Kind» als Name in Text: keine Suche, die Antwort ist gleich, ob es das Kind gibt oder nicht. Der Name
 *   erscheint danach auch bei den Eltern nicht mehr, sonst verriete sein Verschwinden, dass die Verwaltung ihn zugeordnet hat
 * - nach der Frist sind Gesuche zu anderen Kindern für die Eltern unsichtbar: Der Lösch-Job entfernt nur nicht zugeordnete,
 *   bliebe das andere stehen, verriete das die Zuordnung (Auflage 2031)
 * - Grund aus einer Liste, dazu freiwillig ein kurzer Hinweis. Bei «mit Kind» erscheint er nach dem Senden nicht mehr, er
 *   könnte den Namen des anderen Kindes enthalten (Auflage 1997)
 * - die Person sieht nur die eigenen Gesuche, ohne Ergebnis; das Gesuch der anderen Person nie
 * - Sicherheitsprotokoll nur mit IDs
 */
final class ParentWishes
{
    public const MAX_NAME = 100;

    /** Arten in Worten der Eltern */
    private const LABELS = [
        WishKind::SchoolHouse->value => 'Ein bestimmtes Schulhaus',
        WishKind::WithStudent->value => 'Mit einem bestimmten Kind in der Klasse',
        WishKind::NotWithStudent->value => 'Nicht mit einem bestimmten Kind in der Klasse',
        WishKind::WithTeacher->value => 'Bei einer bestimmten Lehrperson',
    ];

    /** @return list<array{value: string, label: string}> */
    public static function kinds(): array
    {
        return array_map(fn (array $kind): array => ['value' => $kind['value'], 'label' => self::LABELS[$kind['value']] ?? $kind['label']], WishKind::options(true));
    }

    public static function open(TransitionStudent $student): bool
    {
        $due = $student->round->placement_requests_due_on;

        return RegistrySettings::parentWishes() && $due !== null && ! Deadline::passed($due)
            && ParentAccessService::studentOpen($student);
    }

    /** @return Builder<PlacementWish> Gesuche dieser Person */
    public static function own(ParentAccess $access): Builder
    {
        return PlacementWish::query()->where('transition_student_id', $access->transition_student_id)
            ->where('source', PlacementWish::SOURCE_PARENT)
            ->where('submitted_by_guardian_id', $access->transition_guardian_id);
    }

    /** @return Builder<PlacementWish> Gesuche, die diese Person im Elternzugang sieht (Liste und Anzahl) */
    public static function visible(ParentAccess $access): Builder
    {
        return self::own($access)->when(! self::open($access->student),
            fn (Builder $q) => $q->whereNotIn('kind', [WishKind::WithStudent->value, WishKind::NotWithStudent->value]));
    }

    /** @return list<array{id: string, kind: string, kind_label: string, detail: string|null, reason: string|null, note: string|null, received_on: string|null}> */
    public static function forParent(ParentAccess $access): array
    {
        return array_values(self::visible($access)->with('house')->orderBy('created_at')->orderBy('id')->get()->map(fn (PlacementWish $w): array => [
            'id' => $w->id,
            'kind' => $w->kind,
            'kind_label' => self::LABELS[$w->kind] ?? $w->kind,
            // Name des Kindes nie zurückgeben, weder vor noch nach der Zuordnung
            'detail' => WishKind::from($w->kind)->needsStudent() ? null : PlacementWishes::detail($w),
            'reason' => WishReason::tryFrom((string) $w->reason_code)?->label(),
            'note' => WishKind::from($w->kind)->needsStudent() ? null : $w->reason_note,
            'received_on' => $w->received_on?->toDateString(),
        ])->all());
    }

    /**
     * Gesuch stellen oder das bisherige derselben Art ersetzen.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function save(ParentAccess $access, array $input): void
    {
        $student = $access->student;
        self::assertOpen($student);
        $values = self::validated($input);
        $write = fn (): PlacementWish => DB::transaction(function () use ($access, $student, $values): PlacementWish {
            RoundLock::assertAccessible($student->transition_round_id, 'wish');
            $wish = self::own($access)->where('kind', $values['kind'])->lockForUpdate()->first() ?? new PlacementWish;
            $wish->forceFill($values + [
                'transition_student_id' => $student->id,
                'source' => PlacementWish::SOURCE_PARENT,
                'submitted_by_guardian_id' => $access->transition_guardian_id,
                'received_on' => now()->toDateString(),
                // eine frühere Zuordnung und ein früheres Ergebnis galten dem bisherigen Gesuch
                'target_student_id' => null,
                'outcome' => WishOutcome::Open->value,
                'outcome_reason' => null,
            ])->save();

            return $wish;
        });
        try {
            $wish = $write();
        } catch (UniqueConstraintViolationException) {
            // erstes Gesuch gleichzeitig zweimal gesendet: die Zeile besteht jetzt, also ersetzen statt anlegen
            $wish = $write();
        }
        PlacementWishes::log($wish->wasRecentlyCreated ? 'placement_wish.created' : 'placement_wish.updated', $wish, $student, ParentAccessService::actor($access));
    }

    /** Eigenes Gesuch zurückziehen: löscht es sofort; ein fremdes gibt es nicht (false). */
    public function withdraw(ParentAccess $access, string $id): bool
    {
        $student = $access->student;
        self::assertOpen($student);
        $wish = DB::transaction(function () use ($access, $student, $id): ?PlacementWish {
            RoundLock::assertAccessible($student->transition_round_id, 'wish');
            $wish = self::own($access)->whereKey($id)->lockForUpdate()->first();
            $wish?->delete();

            return $wish;
        });
        if ($wish === null) {
            return false;
        }
        PlacementWishes::log('placement_wish.deleted', $wish, $student, ParentAccessService::actor($access));

        return true;
    }

    private static function assertOpen(TransitionStudent $student): void
    {
        if (! self::open($student)) {
            throw ValidationException::withMessages(['wish' => 'Eine Eingabe ist zurzeit nicht möglich. Bitte wenden Sie sich an die Schule.']);
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{kind: string, secondary_school_house_id: string|null, named_person: string|null, teacher_name: string|null, reason_code: string|null, reason_note: string|null}
     */
    private static function validated(array $input): array
    {
        foreach (['named_person', 'teacher_name', 'reason_note'] as $key) {
            $value = $input[$key] ?? null;
            $input[$key] = is_string($value) ? trim($value) : $value;
        }
        $withStudent = [WishKind::WithStudent->value, WishKind::NotWithStudent->value];
        $data = Validator::make($input, [
            'kind' => ['required', 'string', Rule::in(WishKind::selectable(true))],
            'secondary_school_house_id' => ['nullable', 'required_if:kind,'.WishKind::SchoolHouse->value, 'uuid'],
            'named_person' => ['nullable', 'required_if:kind,'.implode(',', $withStudent), 'string', 'max:'.self::MAX_NAME],
            'teacher_name' => ['nullable', 'required_if:kind,'.WishKind::WithTeacher->value, 'string', 'max:'.PlacementWish::MAX_TEACHER_NAME],
            'reason_code' => ['nullable', 'required_with:reason_note', Rule::enum(WishReason::class)],
            'reason_note' => ['nullable', 'string', 'max:'.PlacementWish::MAX_NOTE],
        ], [
            'kind.*' => 'Bitte wählen Sie, was Sie wünschen.',
            'secondary_school_house_id.*' => 'Bitte wählen Sie das Schulhaus.',
            'named_person.required_if' => 'Bitte schreiben Sie Vorname und Name des Kindes.',
            'named_person.max' => 'Der Name darf höchstens '.self::MAX_NAME.' Zeichen lang sein.',
            'teacher_name.required_if' => 'Bitte schreiben Sie den Namen der Lehrperson.',
            'teacher_name.max' => 'Der Name darf höchstens '.PlacementWish::MAX_TEACHER_NAME.' Zeichen lang sein.',
            'reason_code' => 'Bitte wählen Sie einen Grund aus der Liste.',
            'reason_note' => 'Der Hinweis darf höchstens '.PlacementWish::MAX_NOTE.' Zeichen lang sein.',
        ])->validate();
        $kind = WishKind::from((string) $data['kind']);
        $note = $kind->isNegative() ? '' : (string) ($data['reason_note'] ?? '');
        $house = $kind === WishKind::SchoolHouse ? (string) $data['secondary_school_house_id'] : null;
        if ($house !== null && ! SecondarySchoolHouse::query()->active()->whereKey($house)->exists()) {
            throw ValidationException::withMessages(['secondary_school_house_id' => 'Bitte wählen Sie ein Schulhaus aus der Liste.']);
        }

        return [
            'kind' => $kind->value,
            'secondary_school_house_id' => $house,
            'named_person' => $kind->needsStudent() ? (string) $data['named_person'] : null,
            'teacher_name' => $kind === WishKind::WithTeacher ? (string) $data['teacher_name'] : null,
            'reason_code' => $kind->isNegative() ? null : ($data['reason_code'] ?? null),
            'reason_note' => $note !== '' ? $note : null,
        ];
    }
}
