<?php

namespace App\Http\Controllers\Uebertritt;

use App\Http\Controllers\Controller;
use App\Models\ConversationSlot;
use App\Transition\Access\TransitionSession;
use App\Transition\Calendar\CalendarFeed;
use App\Transition\Deadline;
use App\Transition\Parents\Slots\ConversationSlots;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Zeitfenster für Eltern auf «Terminfenster» (#227, Paket E4; Kalender #289): Serie anlegen, freigeben, freie Fenster ändern oder
 * löschen. Nur Fenster der eigenen Klasse (BOLA, sonst 404), nur mit eingeschaltetem Elternzugang (Route, sonst 404).
 */
class SlotController extends Controller
{
    /** @var array<string, string> */
    private const MESSAGES = [
        'date.required' => 'Bitte das Datum eintragen.',
        'time.required' => 'Bitte die Zeit eintragen.',
        'duration.required' => 'Bitte die Dauer in Minuten eintragen.',
        'duration.between' => 'Die Dauer liegt zwischen 5 und 240 Minuten.',
        'count.between' => 'Eine Serie hat 1 bis 30 Fenster.',
        'place.max' => 'Der Ort darf höchstens 200 Zeichen lang sein.',
    ];

    /**
     * Seite «Terminfenster» (#289, Paket L3): Kalender mit Drag & Drop, Liste mit Anzahl gegenüber den Kindern der Klasse.
     * Kindnamen nur bei gebuchten Fenstern der eigenen Klasse (Auflage 1141).
     */
    public function index(Request $request): Response
    {
        $link = TransitionSession::link($request);
        $class = $link->transitionClass;

        return Inertia::render('uebertritt/terminfenster', [
            // Kalender-Abo (#290): nur der Anbieter, nie die geheime Adresse; aus, wenn keine Anbieter erlaubt sind
            'calendar_feed' => [
                'enabled' => config('registry.calendar_feed.hosts', []) !== [],
                'provider' => CalendarFeed::provider($link->teacher->calendar_feed_url),
            ],
            'class' => ['name' => $class->name, 'school' => $class->school->name],
            'children' => $class->students()->entering()->count(),
            'slots' => [
                'items' => ConversationSlots::forClass($class),
                'locked' => $class->round->isClosed() || Deadline::passed(Deadline::forClass($class)),
            ],
        ]);
    }

    public function store(Request $request, ConversationSlots $slots): RedirectResponse
    {
        $class = TransitionSession::link($request)->transitionClass;
        $data = $this->validated($request, true);
        $count = $slots->createSeries($class, self::moment($data), (int) $data['duration'], (int) $data['count'], self::place($data));

        return back()->with('status', $count === 1 ? '1 Fenster angelegt. Geben Sie es für die Eltern frei.' : "{$count} Fenster angelegt. Geben Sie sie für die Eltern frei.");
    }

    public function release(Request $request, ConversationSlots $slots): RedirectResponse
    {
        $count = $slots->release(TransitionSession::link($request)->transitionClass);

        return back()->with('status', $count === 1 ? '1 Fenster freigegeben.' : "{$count} Fenster freigegeben.");
    }

    public function update(Request $request, ConversationSlot $slot, ConversationSlots $slots): RedirectResponse
    {
        $this->authorizeSlot($request, $slot);
        $data = $this->validated($request, false);
        $slots->update($slot, self::moment($data), (int) $data['duration'], self::place($data), (int) $data['lock_version']);

        return back()->with('status', 'Fenster gespeichert.');
    }

    public function destroy(Request $request, ConversationSlot $slot, ConversationSlots $slots): RedirectResponse
    {
        $this->authorizeSlot($request, $slot);
        $slots->delete($slot);

        return back()->with('status', 'Fenster gelöscht.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $series): array
    {
        $place = $request->input('place');
        $request->merge(['place' => is_string($place) ? trim($place) : $place]);

        return $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before_or_equal:'.now()->addYears(2)->toDateString()],
            'time' => ['required', 'date_format:H:i'],
            'duration' => ['required', 'integer', 'between:5,240'],
            'count' => $series ? ['required', 'integer', 'between:1,'.ConversationSlots::MAX_SERIES] : ['prohibited'],
            'place' => ['nullable', 'string', 'max:200'],
            'lock_version' => $series ? ['prohibited'] : ['required', 'integer', 'min:0'],
        ], self::MESSAGES);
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
        abort_if($slot->transition_class_id !== TransitionSession::link($request)->transition_class_id, 404);
    }
}
