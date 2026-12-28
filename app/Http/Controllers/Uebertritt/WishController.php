<?php

namespace App\Http\Controllers\Uebertritt;

use App\Http\Controllers\Controller;
use App\Models\PlacementWish;
use App\Models\TransitionStudent;
use App\Transition\Deadline;
use App\Transition\Process\PlacementWishes;
use App\Transition\Process\WishKind;
use Closure;
use EduKSX\Core\Eloquent\StaleModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Zuteilungswünsche der Eltern im Gespräch (#204, Paket Z9, Entscheid D5 = U46): Die Klassenlehrperson erfasst und
 * löscht Wünsche für Kinder der eigenen Klasse (BOLA über StudentController::authorizeStudent).
 *
 * - Auswahl «mit / nicht mit Kind» nur aus der eigenen Klasse, keine Liste der ganzen Einschulung (Auflage 641);
 *   Schulhaus aus den Sek-Schulhäusern, Lehrperson als Name (höchstens 100 Zeichen)
 * - sie sieht nur die selbst (über den Zugang der Klasse) erfassten Wünsche, auch «nicht mit Kind» (Auflage 642);
 *   Wünsche der Verwaltung Sek und Ergebnisse sieht sie nicht; von Gesuchen, die die Eltern direkt an die Sek richten
 *   (#746), nur dass eines eingegangen ist und das jüngste Datum, nie Art, Inhalt oder Anzahl (Auflage 2032)
 * - kein Ändern (löschen und neu erfassen), kein Freitext, keine Begründung (Auflage 640)
 * - nur solange das Formular offen ist (nicht abgeschlossen, Frist nicht abgelaufen)
 */
class WishController extends Controller
{
    public const STALE = 'Der Wunsch wurde inzwischen geändert oder gelöscht. Bitte die Seite neu laden.';

    public function store(Request $request, TransitionStudent $student): RedirectResponse
    {
        StudentController::authorizeStudent($request, $student);
        StudentController::assertOpen($student);
        $values = PlacementWishes::validated($request->all(), $student, true, self::ownClass($student));
        $wish = new PlacementWish;
        $wish->forceFill($values + [
            'transition_student_id' => $student->id,
            'received_on' => now()->toDateString(),
            'source' => PlacementWish::SOURCE_CLASS_TEACHER,
        ])->save();
        PlacementWishes::log('placement_wish.created', $wish, $student);

        return back()->with('status', 'Wunsch erfasst.');
    }

    public function destroy(Request $request, TransitionStudent $student, string $wish): RedirectResponse
    {
        StudentController::authorizeStudent($request, $student);
        StudentController::assertOpen($student);
        $version = (int) $request->validate(['lock_version' => ['required', 'integer', 'min:0']])['lock_version'];
        try {
            $deleted = DB::transaction(function () use ($student, $wish, $version): ?PlacementWish {
                /** @var PlacementWish|null $fresh */
                $fresh = self::own($student)->whereKey($wish)->lockForUpdate()->first();
                if ($fresh === null) {
                    return null;
                }
                $fresh->assertLockVersion($version);
                $fresh->delete();

                return $fresh;
            });
        } catch (StaleModel) {
            throw ValidationException::withMessages(['wish' => self::STALE]);
        }
        if ($deleted === null) {
            abort(404);
        }
        PlacementWishes::log('placement_wish.deleted', $deleted, $student);

        return back()->with('status', 'Wunsch gelöscht.');
    }

    /**
     * Wünsche, die die Klassenlehrperson für dieses Kind erfasst hat.
     *
     * @return Builder<PlacementWish>
     */
    public static function own(TransitionStudent $student): Builder
    {
        return PlacementWish::query()->where('transition_student_id', $student->id)
            ->where('source', PlacementWish::SOURCE_CLASS_TEACHER);
    }

    /**
     * Props für den Schritt «Gespräch»: eigene Wünsche und die Auswahl (Kinder nur der eigenen Klasse).
     *
     * @return array{items: list<array<string, mixed>>, kinds: list<array{value: string, label: string}>, houses: list<array{value: string, label: string}>, students: list<array{value: string, label: string}>, hint: string, direct: array{received_on: string|null}|null}
     */
    public static function props(TransitionStudent $student): array
    {
        $wishes = self::own($student)->with(['house', 'target.transitionClass'])->orderBy('created_at')->orderBy('id')->get();
        $query = PlacementWishes::targets($student)->with('transitionClass');
        (self::ownClass($student))($query);

        return [
            'items' => array_values($wishes->map(fn (PlacementWish $w): array => [
                'id' => $w->id,
                'kind_label' => WishKind::tryFrom($w->kind)?->label() ?? $w->kind,
                'detail' => PlacementWishes::detail($w),
                'lock_version' => $w->lock_version,
            ])->all()),
            'kinds' => WishKind::options(true),
            'houses' => PlacementWishes::houseOptions(),
            'students' => PlacementWishes::studentOptions($query->orderBy('family_name')->orderBy('given_name')->get()),
            'hint' => PlacementWishes::HINT,
            'direct' => self::direct($student),
        ];
    }

    /**
     * Gesuch direkt an die Sekundarschule (#746): nur dass es eines gibt, mit jüngstem Datum, und nur solange das Formular
     * offen ist; danach entfällt der Zweck (nicht doppelt fragen).
     *
     * @return array{received_on: string|null}|null
     */
    private static function direct(TransitionStudent $student): ?array
    {
        if ($student->form?->submitted_at !== null || Deadline::passed(Deadline::forStudent($student))) {
            return null;
        }
        $wish = PlacementWish::query()->where('transition_student_id', $student->id)
            ->whereIn('source', [PlacementWish::SOURCE_PARENT, PlacementWish::SOURCE_EMAIL])
            ->orderByRaw('received_on is null')->orderByDesc('received_on')->first(['id', 'received_on']);

        return $wish === null ? null : ['received_on' => $wish->received_on?->toDateString()];
    }

    /** @return Closure(Builder<TransitionStudent>): void nur Kinder der eigenen Klasse (Auflage 641) */
    private static function ownClass(TransitionStudent $student): Closure
    {
        $classId = $student->transition_class_id;

        return function (Builder $query) use ($classId): void {
            $query->where('transition_class_id', $classId);
        };
    }
}
