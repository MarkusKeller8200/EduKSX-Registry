<?php

namespace App\Http\Controllers\Uebertritt;

use App\Http\Controllers\Controller;
use App\Models\ConversationAppointment;
use App\Models\TransitionStudent;
use App\Transition\Access\TransitionSession;
use App\Transition\Deadline;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\Slots\ConversationSlots;
use App\Transition\Process\ConversationAppointments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Gespräche planen (#198, Paket Z3 aus #189): Terminliste der Zuteilungsgespräche (ZE1) der eigenen Klasse, je Kind
 * Datum, Zeit und Ort; Druckansicht über die Druckfunktion des Browsers. Nur Kinder der eigenen Klasse (BOLA über
 * StudentController::authorizeStudent), Kinder «nicht eintretend» erscheinen nicht. Kein Versand an Eltern
 * (Auflage 605).
 */
class AppointmentController extends Controller
{
    public function index(Request $request): Response
    {
        $class = TransitionSession::link($request)->transitionClass;
        $students = $class->students()->entering()->with(['conversationAppointment.booking', 'placementDecisions', 'round'])
            ->orderBy('family_name')->orderBy('given_name')->get();

        return Inertia::render('uebertritt/gespraeche', [
            'class' => [
                'name' => $class->name,
                'school' => $class->school->name,
            ],
            'students' => $students->map(function (TransitionStudent $student): array {
                $appointment = $student->conversationAppointment;

                return [
                    'id' => $student->id,
                    'family_name' => $student->family_name,
                    'given_name' => $student->given_name,
                    'locked' => ! ConversationAppointments::writable($student),
                    // von den Eltern online gebucht (#227 E4)
                    'booked_online' => $appointment?->booking !== null,
                ] + self::appointmentProps($appointment);
            })->values()->all(),
            // Zeitfenster für Eltern (#227 E4): null, solange der Elternzugang aus ist
            'slots' => ParentAccessService::enabled() ? [
                'items' => ConversationSlots::forClass($class),
                'locked' => $class->round->isClosed() || Deadline::passed(Deadline::forClass($class)),
            ] : null,
        ]);
    }

    public function update(Request $request, TransitionStudent $student, ConversationAppointments $appointments): RedirectResponse
    {
        StudentController::authorizeStudent($request, $student);
        $place = $request->input('place');
        $request->merge(['place' => is_string($place) ? trim($place) : $place]);
        $data = $request->validate([
            'lock_version' => ['required', 'integer', 'min:0'],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.now()->subYear()->toDateString(), 'before_or_equal:'.now()->addYears(2)->toDateString()],
            'time' => ['required', 'date_format:H:i'],
            'place' => ['nullable', 'string', 'max:200'],
        ], [
            'date.required' => 'Bitte das Datum eintragen.',
            'date.after_or_equal' => 'Bitte ein Datum im laufenden Schuljahr eintragen.',
            'date.before_or_equal' => 'Bitte ein Datum im laufenden Schuljahr eintragen.',
            'time.required' => 'Bitte die Zeit eintragen.',
            'place.max' => 'Der Ort darf höchstens 200 Zeichen lang sein.',
        ]);
        $place = (string) ($data['place'] ?? '');
        // Datum und Zeit in Europe/Zurich (Zeitzone der Anwendung), wie bei der ZE2-Planung
        $scheduledAt = Carbon::createFromFormat('!Y-m-d H:i', $data['date'].' '.$data['time'], 'Europe/Zurich');
        if (! $scheduledAt instanceof Carbon) {
            throw ValidationException::withMessages(['date' => 'Bitte ein gültiges Datum und eine gültige Zeit eintragen.']);
        }
        $appointments->save($student, $scheduledAt, $place !== '' ? $place : null, (int) $data['lock_version']);

        return back()->with('status', 'Termin gespeichert.');
    }

    public function destroy(Request $request, TransitionStudent $student, ConversationAppointments $appointments): RedirectResponse
    {
        StudentController::authorizeStudent($request, $student);
        $data = $request->validate(['lock_version' => ['required', 'integer', 'min:0']]);
        $appointments->delete($student, (int) $data['lock_version']);

        return back()->with('status', 'Termin gelöscht.');
    }

    /**
     * Termin als Props (Datum und Zeit getrennt in Europe/Zurich, unabhängig von der Zeitzone des Browsers).
     *
     * @return array{date: string|null, time: string|null, place: string|null, lock_version: int}
     */
    public static function appointmentProps(?ConversationAppointment $appointment): array
    {
        $at = $appointment?->scheduled_at->copy()->setTimezone('Europe/Zurich');

        return [
            'date' => $at?->toDateString(),
            'time' => $at?->format('H:i'),
            'place' => $appointment?->place,
            'lock_version' => $appointment->lock_version ?? 0,
        ];
    }
}
