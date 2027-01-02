<?php

namespace App\Http\Controllers\Uebertritt;

use App\Http\Controllers\Controller;
use App\Models\ConversationSlot;
use App\Models\ConversationWaiver;
use App\Models\TransitionClass;
use App\Transition\Access\TransitionSession;
use App\Transition\Calendar\CalendarFeed;
use App\Transition\Deadline;
use App\Transition\Overview\ScheduleView;
use App\Transition\Overview\TeacherCalendar;
use App\Transition\Parents\Slots\ConversationSlots;
use App\Transition\Process\ConversationAppointments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Zeitfenster für Eltern auf «Terminfenster» (#227, Paket E4; Kalender #289; Wochenkalender und Serien #679, #680): anlegen,
 * freigeben, freie Fenster einzeln oder als Serie ändern oder löschen. Vorschlag und Abgleich mit dem eigenen Kalender rechnet nur
 * der Browser, hier kommen bestätigte Zeitpunkte an (Auflage 1853). Nur Fenster der eigenen Klasse (BOLA, sonst 404), nur mit eingeschaltetem Elternzugang (Route, sonst 404).
 *
 * @phpstan-import-type Conversation from TeacherCalendar
 */
class SlotController extends Controller
{
    /** @var array<string, string> */
    private const MESSAGES = [
        'date.required' => 'Bitte das Datum eintragen.',
        'time.required' => 'Bitte die Zeit eintragen.',
        'starts.*.date.required' => 'Bitte das Datum eintragen.',
        'starts.*.date.after_or_equal' => ConversationSlots::PAST,
        'starts.*.time.required' => 'Bitte die Zeit eintragen.',
        'date.after_or_equal' => ConversationSlots::PAST,
        'duration.required' => 'Bitte die Dauer in Minuten eintragen.',
        'duration.between' => 'Die Dauer liegt zwischen 5 und 240 Minuten.',
        'starts.required' => 'Bitte mindestens ein Fenster wählen.',
        'starts.max' => 'In einem Schritt lassen sich höchstens '.ConversationSlots::MAX_STARTS.' Fenster anlegen.',
        'place.max' => 'Der Ort darf höchstens 200 Zeichen lang sein.',
    ];

    /** Angezeigte freie Fenster einer Serie mit ihrem Stand */
    private const VERSION_RULES = [
        'slots' => ['required', 'array', 'list', 'max:'.ConversationSlots::MAX_STARTS],
        'slots.*' => ['required', 'array:id,lock_version'],
        'slots.*.id' => ['required', 'uuid'],
        'slots.*.lock_version' => ['required', 'integer', 'min:0'],
    ];

    /**
     * Seite «Terminfenster»: Wochenkalender und Liste mit den nötigen Fenstern der Klasse. Kindnamen nur bei gebuchten Fenstern und
     * beim eigenen Zuteilungsgespräch (Auflage 1141); ein zweites Gespräch belegt nur die Zeit, ohne Namen (Auflage 1850).
     */
    public function index(Request $request): Response
    {
        $access = TransitionSession::access($request);
        $class = $access->transitionClass();
        $calendar = TeacherCalendar::for($class);

        return Inertia::render('uebertritt/terminfenster', [
            // Kalender-Abo (#290): nur der Anbieter, nie die geheime Adresse; aus, wenn keine Anbieter erlaubt sind
            'calendar_feed' => [
                'enabled' => config('registry.calendar_feed.hosts', []) !== [],
                'provider' => CalendarFeed::provider($access->teacher()->calendar_feed_url),
            ],
            'class' => ['name' => $class->name, 'school' => $class->school->name, 'round' => $class->round->name],
            // Kinder, die noch einen Termin brauchen: ohne Gespräch und ohne Verzicht der Eltern
            'needed' => $class->students()->entering()->whereDoesntHave('conversationAppointment')
                ->whereNotIn('id', ConversationWaiver::query()->whereNull('lifted_at')->select('transition_student_id'))->count(),
            'slots' => [
                'items' => ConversationSlots::forClass($class),
                'locked' => $class->round->isClosed() || Deadline::passed(Deadline::forClass($class)),
            ],
            'talks' => self::talks($calendar['conversations']),
            'holidays' => ScheduleView::holidays($class->round),
            'change_hours' => ConversationAppointments::changeHours(),
            'period' => self::period($class),
        ]);
    }

    public function store(Request $request, ConversationSlots $slots): RedirectResponse
    {
        self::trimPlace($request);
        $data = $request->validate([
            'starts' => ['required', 'array', 'list', 'max:'.ConversationSlots::MAX_STARTS],
            'starts.*' => ['required', 'array:date,time'],
            'starts.*.date' => self::dateRules(),
            'starts.*.time' => ['required', 'date_format:H:i'],
            'duration' => ['required', 'integer', 'between:5,240'],
            'place' => ['nullable', 'string', 'max:200'],
            'release' => ['required', 'boolean'],
        ], self::MESSAGES);
        $release = (bool) $data['release'];
        $count = $slots->create(TransitionSession::access($request)->transitionClass(), array_values(array_map(self::moment(...), $data['starts'])), (int) $data['duration'], self::place($data), $release);
        $created = $count === 1 ? '1 Fenster angelegt' : "{$count} Fenster angelegt";

        return back()->with('status', $release ? "{$created} und für die Eltern freigegeben." : "{$created}, für die Eltern noch nicht sichtbar.");
    }

    public function release(Request $request, ConversationSlots $slots): RedirectResponse
    {
        // immer die angezeigten Fenster nennen, nie stillschweigend alle (Auflage 1851)
        $ids = $request->validate(['ids' => ['required', 'array', 'list', 'max:500'], 'ids.*' => ['required', 'uuid']])['ids'];
        $count = $slots->release(TransitionSession::access($request)->transitionClass(), $ids);

        return back()->with('status', $count === 1 ? '1 Fenster freigegeben.' : "{$count} Fenster freigegeben.");
    }

    public function moveSeries(Request $request, string $series, ConversationSlots $slots): RedirectResponse
    {
        $data = $request->validate(['date' => self::dateRules(), 'time' => ['required', 'date_format:H:i']] + self::VERSION_RULES, self::MESSAGES);
        $count = $slots->moveSeries(TransitionSession::access($request)->transitionClass(), $series, self::moment($data), self::versions($data));

        return back()->with('status', $count === 1 ? '1 Fenster verschoben.' : "{$count} Fenster verschoben.");
    }

    public function destroySeries(Request $request, string $series, ConversationSlots $slots): RedirectResponse
    {
        $count = $slots->deleteSeries(TransitionSession::access($request)->transitionClass(), $series, self::versions($request->validate(self::VERSION_RULES)));

        return back()->with('status', $count === 1 ? '1 Fenster gelöscht.' : "{$count} Fenster gelöscht.");
    }

    public function update(Request $request, ConversationSlot $slot, ConversationSlots $slots): RedirectResponse
    {
        $this->authorizeSlot($request, $slot);
        self::trimPlace($request);
        $data = $request->validate([
            'date' => self::dateRules(),
            'time' => ['required', 'date_format:H:i'],
            'duration' => ['required', 'integer', 'between:5,240'],
            'place' => ['nullable', 'string', 'max:200'],
            'lock_version' => ['required', 'integer', 'min:0'],
        ], self::MESSAGES);
        $slots->update($slot, self::moment($data), (int) $data['duration'], self::place($data), (int) $data['lock_version']);

        return back()->with('status', 'Fenster gespeichert.');
    }

    public function destroy(Request $request, ConversationSlot $slot, ConversationSlots $slots): RedirectResponse
    {
        $this->authorizeSlot($request, $slot);
        $slots->delete($slot);

        return back()->with('status', 'Fenster gelöscht.');
    }

    /**
     * Künftige andere Gespräche der Klassenlehrperson, damit ein Fenster nicht darauf fällt; Gespräche in einem Fenster stehen schon als Fenster da.
     *
     * @param  list<Conversation>  $conversations
     * @return list<array{name: string|null, date: string, time: string, duration: int}>
     */
    private static function talks(array $conversations): array
    {
        $today = now('Europe/Zurich')->toDateString();

        return array_map(
            fn (array $talk): array => ['name' => $talk['second'] ? null : $talk['name'], 'date' => $talk['date'], 'time' => $talk['time'], 'duration' => $talk['duration']],
            array_values(array_filter($conversations, fn (array $talk): bool => ! $talk['in_slot'] && $talk['date'] >= $today)),
        );
    }

    /**
     * Zeitraum der Übertrittsgespräche aus dem Terminplan, soweit gesetzt, sonst bis zur Frist: Vorgabe für den Vorschlag.
     *
     * @return array{from: string|null, until: string}
     */
    private static function period(TransitionClass $class): array
    {
        $talks = collect(ScheduleView::teacher($class))->firstWhere('key', 'transfer_talks_from_on');
        $deadline = Deadline::forClass($class)->toDateString();

        // nach der Frist lässt sich nichts mehr buchen: Liegt der Zeitraum erst danach, hilft er hier nicht
        return $talks === null || $talks['date'] > $deadline
            ? ['from' => null, 'until' => $deadline]
            : ['from' => $talks['date'], 'until' => min($talks['until'] ?? $deadline, $deadline)];
    }

    /** @return list<string> */
    private static function dateRules(): array
    {
        return ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before_or_equal:'.now()->addYears(2)->toDateString()];
    }

    private static function trimPlace(Request $request): void
    {
        $place = $request->input('place');
        $request->merge(['place' => is_string($place) ? trim($place) : $place]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, int>
     */
    private static function versions(array $data): array
    {
        $versions = [];
        foreach ($data['slots'] as ['id' => $id, 'lock_version' => $version]) {
            $versions[(string) $id] = (int) $version;
        }

        return $versions;
    }

    /** @param array<string, mixed> $data */
    private static function moment(array $data): Carbon
    {
        $at = Carbon::createFromFormat('!Y-m-d H:i', $data['date'].' '.$data['time'], 'Europe/Zurich');
        if (! $at instanceof Carbon) {
            throw ValidationException::withMessages(['date' => 'Bitte ein gültiges Datum und eine gültige Zeit eintragen.']);
        }

        return $at;
    }

    /** @param array<string, mixed> $data */
    private static function place(array $data): ?string
    {
        $place = (string) ($data['place'] ?? '');

        return $place !== '' ? $place : null;
    }

    /** Nur Fenster der eigenen Klasse (BOLA); sonst 404. */
    private function authorizeSlot(Request $request, ConversationSlot $slot): void
    {
        abort_if($slot->transition_class_id !== TransitionSession::access($request)->classId(), 404);
    }
}
