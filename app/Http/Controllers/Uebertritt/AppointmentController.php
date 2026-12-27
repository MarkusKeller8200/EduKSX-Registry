<?php

namespace App\Http\Controllers\Uebertritt;

use App\Http\Controllers\Controller;
use App\Models\ConversationAppointment;
use App\Models\ConversationWaiver;
use App\Models\ParentAccess;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Transition\Access\TransitionSession;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\Invitations\ParentInvitations;
use App\Transition\Parents\Slots\AppointmentConfirmations;
use App\Transition\Process\ConversationAppointments;
use App\Transition\Process\SecondTalkPlanning;
use App\Transition\ReadLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Gespräche planen (#198, Paket Z3 aus #189): Terminliste der Zuteilungsgespräche (ZE1) der eigenen Klasse, je Kind
 * Datum, Zeit, Dauer und Ort; Druckansicht über die Druckfunktion des Browsers. Nur Kinder der eigenen Klasse (BOLA über
 * StudentController::authorizeStudent), Kinder «nicht eintretend» erscheinen nicht. Ohne Elternzugang kein Versand an
 * Eltern (Auflage 605); mit Elternzugang «Bestätigung an alle» mit ICS (#292 L6) und Anzeige «Eltern verzichten» (#294).
 */
class AppointmentController extends Controller
{
    public function index(Request $request): Response
    {
        $class = TransitionSession::link($request)->transitionClass;
        $students = $class->students()->entering()->with(['conversationAppointment.booking.slot', 'placementDecisions', 'round', 'guardians'])
            ->orderBy('family_name')->orderBy('given_name')->get();
        $parents = ParentAccessService::enabled();
        // Elternzugang (#292, #294): Stand der Bestätigung und Verzicht je Kind, nur Zahlen bzw. ja/nein
        $accesses = $parents ? ParentAccess::query()->whereIn('transition_student_id', $students->pluck('id'))->get()->keyBy('transition_guardian_id') : collect();
        $waived = $parents ? ConversationWaiver::query()->whereIn('transition_student_id', $students->pluck('id'))->pluck('transition_student_id')->flip() : collect();

        return Inertia::render('uebertritt/gespraeche', [
            'class' => [
                'name' => $class->name,
                'school' => $class->school->name,
            ],
            'parents' => $parents,
            'students' => $students->map(function (TransitionStudent $student) use ($parents, $accesses, $waived): array {
                $appointment = $student->conversationAppointment;

                return [
                    'id' => $student->id,
                    'family_name' => $student->family_name,
                    'given_name' => $student->given_name,
                    'locked' => ! ConversationAppointments::writable($student),
                    // von den Eltern online gebucht (#227 E4)
                    'booked_online' => $appointment?->booking !== null,
                    // Eltern verzichten auf einen Termin (#294 L8)
                    'waived' => $waived->has($student->id),
                    // Terminbestätigung mit ICS (#292 L6): none, open, sent, changed; Personen mit bestätigter Adresse
                    'confirmation' => $parents ? AppointmentConfirmations::state($student, $accesses) : null,
                    'mailable' => $parents ? $student->guardians->filter(fn (TransitionGuardian $g): bool => ParentInvitations::mailable($accesses->get($g->id), $g))->count() : 0,
                ] + self::appointmentProps($appointment);
            })->values()->all(),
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
            'duration' => ['nullable', 'integer', 'between:5,240'],
            'place' => ['nullable', 'string', 'max:200'],
        ], [
            'date.required' => 'Bitte das Datum eintragen.',
            'date.after_or_equal' => 'Bitte ein Datum im laufenden Schuljahr eintragen.',
            'date.before_or_equal' => 'Bitte ein Datum im laufenden Schuljahr eintragen.',
            'time.required' => 'Bitte die Zeit eintragen.',
            'duration.between' => 'Die Dauer liegt zwischen 5 und 240 Minuten.',
            'place.max' => 'Der Ort darf höchstens 200 Zeichen lang sein.',
        ]);
        $place = (string) ($data['place'] ?? '');
        // Datum und Zeit in Europe/Zurich (Zeitzone der Anwendung), wie bei der ZE2-Planung
        $scheduledAt = Carbon::createFromFormat('!Y-m-d H:i', $data['date'].' '.$data['time'], 'Europe/Zurich');
        if (! $scheduledAt instanceof Carbon) {
            throw ValidationException::withMessages(['date' => 'Bitte ein gültiges Datum und eine gültige Zeit eintragen.']);
        }
        $appointments->save($student, $scheduledAt, $place !== '' ? $place : null, (int) $data['lock_version'],
            isset($data['duration']) ? (int) $data['duration'] : null);

        return back()->with('status', 'Termin gespeichert.');
    }

    /**
     * Namen der Erziehungsberechtigten für die Detailansicht im Terminplan (#676, Auflage 1816), erst beim Öffnen geladen: nur
     * Namen, keine Kontaktdaten oder Vermerke.
     */
    public function guardians(Request $request, TransitionStudent $student): JsonResponse
    {
        StudentController::authorizeStudent($request, $student);

        // Das Fenster nennt ein gebuchtes zweites Gespräch beim Namen und verrät damit die Uneinigkeit (Auflage 1815)
        if ($student->secondTalkPlan?->scheduled_at !== null && SecondTalkPlanning::applies($student)) {
            ReadLog::placementDecisions('detail', [$student->id], $student->transition_round_id);
        }

        return response()->json([
            'guardians' => $student->guardians->map(fn (TransitionGuardian $g): string => trim($g->first_name.' '.$g->last_name))->filter()->values()->all(),
        ])->header('Cache-Control', 'no-store, private');
    }

    /** Terminbestätigung mit ICS an alle Eltern der Klasse mit neuem bzw. geändertem Termin (#292 L6). */
    public function confirm(Request $request, AppointmentConfirmations $confirmations): RedirectResponse
    {
        $class = TransitionSession::link($request)->transitionClass;
        ['mails' => $mails, 'skipped' => $skipped] = $confirmations->confirmAll($class);
        $text = $mails === 0 ? 'Alle Eltern mit bestätigter Adresse haben die Bestätigung bereits erhalten.'
            : ($mails === 1 ? '1 Bestätigung wird gesendet.' : $mails.' Bestätigungen werden gesendet.');
        if ($skipped > 0) {
            $text .= ' '.$skipped.' wegen der Mailgrenze nicht gesendet; bitte später nochmals auslösen.';
        }

        return back()->with('status', $text);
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
     * @return array{date: string|null, time: string|null, duration: int, place: string|null, lock_version: int}
     */
    public static function appointmentProps(?ConversationAppointment $appointment): array
    {
        $at = $appointment?->scheduled_at->copy()->setTimezone('Europe/Zurich');

        return [
            'date' => $at?->toDateString(),
            'time' => $at?->format('H:i'),
            'duration' => $appointment?->minutes() ?? ConversationAppointment::DEFAULT_MINUTES,
            'place' => $appointment?->place,
            'lock_version' => $appointment->lock_version ?? 0,
        ];
    }
}
