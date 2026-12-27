<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\AccountRights;
use App\Http\Controllers\Controller;
use App\Models\TransitionClass;
use App\Models\TransitionTeacher;
use App\Models\User;
use App\Transition\Access\ClassAccesses;
use App\Transition\Manual\ClassStudents;
use App\Transition\Manual\MunicipalityPeople;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Angaben, die «Klassen und Zugänge» erst beim Öffnen einer Detailansicht lädt (#633, #634): Verlauf des Versands,
 * Lehrpersonen zur Auswahl, Kinder ohne Klasse. Antworten nie aus dem Zwischenspeicher. Rechte in routes/web.php.
 */
class ClassPeopleController extends Controller
{
    public function __construct(private readonly MunicipalityPeople $people, private readonly ClassStudents $students) {}

    public function history(TransitionClass $class, TransitionTeacher $teacher): JsonResponse
    {
        if (! $class->teachers()->whereKey($teacher->id)->exists()) {
            abort(404);
        }

        return $this->json(['entries' => ClassAccesses::history($class, $teacher)]);
    }

    /** Nur Name und Adresse, ohne Telefon, Notiz und Schulleitungen (Auflage 1721). */
    public function teachers(TransitionClass $class): JsonResponse
    {
        return $this->json(['teachers' => $this->people->choices($class)]);
    }

    public function unassigned(Request $request, TransitionClass $class): JsonResponse
    {
        $user = $this->user($request);

        return $this->json(['students' => $this->students->candidates($user, $class, AccountRights::granted($user, 'transition_students.read_personal'))]);
    }

    public function assign(Request $request, TransitionClass $class): RedirectResponse
    {
        $data = $request->validate([
            'student_ids' => ['required', 'array', 'min:1', 'max:2000'],
            'student_ids.*' => ['string', 'uuid'],
        ], [
            'student_ids.required' => 'Bitte mindestens ein Kind wählen.',
            'student_ids.max' => 'Bitte höchstens 2000 Kinder auf einmal zuweisen.',
        ]);
        $count = $this->students->assign($this->user($request), $class, array_values(array_unique(array_map(strval(...), (array) $data['student_ids']))));

        return back()->with('status', sprintf('%d %s der Klasse %s zugewiesen.', $count, $count === 1 ? 'Kind' : 'Kinder', $class->name));
    }

    /** @param  array<string, mixed>  $data */
    private function json(array $data): JsonResponse
    {
        return response()->json($data)->header('Cache-Control', 'no-store, private');
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }
}
