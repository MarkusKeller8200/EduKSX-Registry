<?php

namespace App\Http\Controllers\Uebertritt;

use App\Http\Controllers\Controller;
use App\Models\ConversationAppointment;
use App\Models\ConversationSlot;
use App\Models\ConversationWaiver;
use App\Models\ParentAccess;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Transition\Access\TransitionSession;
use App\Transition\Overview\ScheduleView;
use App\Transition\Overview\TeacherCalendar;
use App\Transition\Parents\Access\LoginWithoutLetter;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\Invitations\ParentInvitations;
use App\Transition\Parents\Slots\AppointmentConfirmations;
use App\Transition\Parents\Slots\AppointmentSight;
use App\Transition\Parents\Slots\ConversationWaivers;
use App\Transition\Process\ConversationAppointments;
use App\Transition\Process\SecondTalkPlanning;
use App\Transition\ReadLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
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
        $class = TransitionSession::access($request)->transitionClass();
        $students = $class->students()->entering()->with(['conversationAppointment.booking.slot', 'placementDecisions', 'round', 'guardians', 'parentAccesses'])
            ->orderBy('family_name')->orderBy('given_name')->get();
        $parents = ParentAccessService::enabled();
        // Elternzugang (#292, #294): Stand der Bestätigung und Verzicht je Kind, nur Zahlen bzw. ja/nein
        $accesses = $parents ? ParentAccess::query()->whereIn('transition_student_id', $students->pluck('id'))->get()->keyBy('transition_guardian_id') : collect();
        $waived = $parents ? ConversationWaiver::query()->with('guardian')->whereIn('transition_student_id', $students->pluck('id'))->get()->groupBy('transition_student_id') : collect();
        $calendar = TeacherCalendar::for($class);
        [$second, $first] = collect($calendar['conversations'])->partition(fn (array $c): bool => $c['second']);
        $conflicts = $first->pluck('conflicts', 'student_id');

        return Inertia::render('uebertritt/gespraeche', [
            'class' => [
                'name' => $class->name,
                'school' => $class->school->name,
            ],
            'parents' => $parents,
            // Fassungen der Terminmail für die Vorschau (#837)
            'without_letter' => $accesses->contains(fn (ParentAccess $a): bool => LoginWithoutLetter::applies($a)),
            // Woche und Überschneidungen (#684) aus denselben Daten wie der Terminplan (#676). Ein zweites Gespräch verrät die
            // Uneinigkeit der Eltern: hier nur als belegte Zeit, ohne Kind, Ort und Art (Auflagen 604, 1870)
            'slots' => array_map(fn (array $s): array => ['id' => Str::after($s['key'], 'fenster-')] + Arr::except($s, ['key', 'conflicts']), $calendar['slots']),
            'busy' => array_map(fn (array $c): array => Arr::only($c, ['date', 'time', 'duration']), $second->values()->all()),
            'holidays' => ScheduleView::holidays($class->round),
            'students' => $students->map(function (TransitionStudent $student) use ($parents, $accesses, $waived, $conflicts): array {
                $appointment = $student->conversationAppointment;
                // Anzahl Mails und Briefe: nur Personen, die den Termin sehen (#1074)
                $informed = $student->guardians->filter(fn (TransitionGuardian $g): bool => $appointment === null || AppointmentSight::sees($appointment, $g, $student));

                return [
                    'id' => $student->id,
                    'family_name' => $student->family_name,
                    'given_name' => $student->given_name,
                    'locked' => ! ConversationAppointments::writable($student),
                    // von den Eltern online gebucht (#227 E4)
                    'booked_online' => $appointment?->bookedOnline() ?? false,
                    // Hinweise auf Überschneidungen, ohne das andere Kind zu nennen (Auflage 1876)
                    'conflicts' => $conflicts->get($student->id, []),
                    // die Buchung hat einen Verzicht aufgehoben (RO21 c); nie, wer
                    'waiver_lifted' => $appointment !== null && $appointment->waiver_lifted,
                    // Termin liegt in einem Gesprächsfenster (#684)
                    'in_slot' => $appointment?->booking !== null,
                    // Eltern verzichten auf einen Termin (#294 L8); zu klärende Verzichte mit Namen (#1074, RO21 d)
                    ...ConversationWaivers::forTeacher($waived->get($student->id) ?? new Collection, $appointment),
                    // mit wem der Termin vereinbart ist (#1074), bei einer Online-Buchung fest; immer gezeigt, damit der Schutz nicht erkennbar ist
                    'persons' => $parents ? $student->guardians->filter(fn (TransitionGuardian $g): bool => $g->parental())
                        ->map(fn (TransitionGuardian $g): array => ['id' => $g->id, 'name' => trim($g->first_name.' '.$g->last_name)])->values()->all() : [],
                    'agreed_with' => $appointment?->knownTo(),
                    'agreed_fixed' => $appointment?->booked_by_guardian_id !== null,
                    // Terminbestätigung mit ICS (#292 L6): none, open, sent, changed; Personen mit bestätigter Adresse
                    'confirmation' => $parents ? AppointmentConfirmations::state($student, $accesses) : null,
                    'mailable' => $parents ? $informed->filter(fn (TransitionGuardian $g): bool => $g->parental() && ParentInvitations::mailable($accesses->get($g->id), $g))->count() : 0,
                    // Personen, die nur ein Brief erreicht (#684), nur die Anzahl; nie bei «keine Zustellung» (#327)
                    'letters' => $parents ? $informed->filter(fn (TransitionGuardian $g): bool => ParentInvitations::needsLetter($accesses->get($g->id), $g))->count() : 0,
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
            'appointment_id' => ['nullable', 'uuid'],
            // eigenes Gesprächsfenster (#684): Datum, Zeit und Dauer kommen dann vom Fenster
            'slot' => ['nullable', 'uuid'],
            'date' => ['required_without:slot', 'nullable', 'date_format:Y-m-d', 'after_or_equal:'.now()->subYear()->toDateString(), 'before_or_equal:'.now()->addYears(2)->toDateString()],
            'time' => ['required_without:slot', 'nullable', 'date_format:H:i'],
            'duration' => ['nullable', 'integer', 'between:5,240'],
            'place' => ['nullable', 'string', 'max:200'],
            // Person mit elterlicher Sorge dieses Kindes (#1074); fehlt das Feld, bleibt die Angabe
            'agreed_with' => ['sometimes', 'nullable', 'uuid', Rule::in($student->guardians->filter(fn (TransitionGuardian $g): bool => $g->parental())->pluck('id')->all())],
        ], [
            'agreed_with.*' => 'Diese Person ist beim Kind nicht mehr erfasst. Bitte die Seite neu laden.',
            'date.required_without' => 'Bitte das Datum eintragen.',
            'date.after_or_equal' => 'Bitte ein Datum im laufenden Schuljahr eintragen.',
            'date.before_or_equal' => 'Bitte ein Datum im laufenden Schuljahr eintragen.',
            'time.required_without' => 'Bitte die Zeit eintragen.',
            'duration.between' => 'Die Dauer liegt zwischen 5 und 240 Minuten.',
            'place.max' => 'Der Ort darf höchstens 200 Zeichen lang sein.',
        ]);
        $place = (string) ($data['place'] ?? '');
        $place = $place !== '' ? $place : null;
        $agreedWith = array_key_exists('agreed_with', $data) ? $data['agreed_with'] : false;
        if (isset($data['slot'])) {
            abort_unless(ParentAccessService::enabled(), 404);
            // gelöschte und fremde Fenster gleich melden, das verrät nichts über andere Klassen (Auflage 1871)
            $slot = ConversationSlot::query()->whereKey($data['slot'])->where('transition_class_id', $student->transition_class_id)->first()
                ?? throw ValidationException::withMessages(['slot' => ConversationAppointments::SLOT_GONE]);
            $appointments->planInSlot($student, $slot, $place, (int) $data['lock_version'], $data['appointment_id'] ?? null, $agreedWith);

            return back()->with('status', 'Termin gespeichert. Das Terminfenster ist vergeben.');
        }
        // Datum und Zeit in Europe/Zurich (Zeitzone der Anwendung), wie bei der ZE2-Planung
        $scheduledAt = Carbon::createFromFormat('!Y-m-d H:i', $data['date'].' '.$data['time'], 'Europe/Zurich');
        if (! $scheduledAt instanceof Carbon) {
            throw ValidationException::withMessages(['date' => 'Bitte ein gültiges Datum und eine gültige Zeit eintragen.']);
        }
        $appointments->save($student, $scheduledAt, $place, (int) $data['lock_version'],
            isset($data['duration']) ? (int) $data['duration'] : null, $data['appointment_id'] ?? null, $agreedWith);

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
        $class = TransitionSession::access($request)->transitionClass();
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
        $data = $request->validate(['lock_version' => ['required', 'integer', 'min:0'], 'appointment_id' => ['nullable', 'uuid']]);
        $appointments->delete($student, (int) $data['lock_version'], $data['appointment_id'] ?? null);

        return back()->with('status', 'Termin gelöscht.');
    }

    /**
     * Termin als Props (Datum und Zeit getrennt in Europe/Zurich, unabhängig von der Zeitzone des Browsers).
     *
     * @return array{appointment_id: string|null, date: string|null, time: string|null, duration: int, place: string|null, lock_version: int}
     */
    public static function appointmentProps(?ConversationAppointment $appointment): array
    {
        $at = $appointment?->scheduled_at->copy()->setTimezone('Europe/Zurich');

        return [
            // Kennung: unterscheidet eine Neubuchung vom bisherigen Termin (#697)
            'appointment_id' => $appointment?->id,
            'date' => $at?->toDateString(),
            'time' => $at?->format('H:i'),
            'duration' => $appointment?->minutes() ?? ConversationAppointment::DEFAULT_MINUTES,
            'place' => $appointment?->place,
            'lock_version' => $appointment->lock_version ?? 0,
        ];
    }
}
