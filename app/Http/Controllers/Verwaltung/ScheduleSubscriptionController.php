<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Transition\Calendar\ScheduleIcs;
use App\Transition\Calendar\ScheduleSubscriptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Terminplan in Outlook oder Apple Kalender abonnieren (#667): eigene Adresse erstellen, ersetzen, beenden und der Abruf. */
class ScheduleSubscriptionController extends Controller
{
    /** Name der einmaligen Angabe in der Sitzung */
    public const FLASH = 'calendar_subscription_url';

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return back()->with(self::FLASH, route('terminplan.kalender', ScheduleSubscriptions::create($user)));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        ScheduleSubscriptions::end($user);

        return back()->with('status', 'Kalenderabo beendet.');
    }

    /** Abruf durch das Kalenderprogramm, ohne Sitzung; ungültig, beendet und pausiert sehen gleich aus. */
    public function feed(string $token): Response
    {
        abort_unless(ScheduleSubscriptions::allows($token), 404);

        return response(ScheduleIcs::build(), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="terminplan.ics"',
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
