<?php

namespace App\Http\Controllers\Uebertritt;

use App\Http\Controllers\Controller;
use App\Transition\Access\TransitionSession;
use App\Transition\Calendar\CalendarFeed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Kalender-Abo der Klassenlehrperson auf «Terminfenster» (#290, Paket L4, Auflage 1142): Adresse hinterlegen bzw.
 * entfernen und den gekürzten Kalender (nur Zeitangaben) für die Anzeige «belegt» abholen. Nur die eigene Lehrperson
 * des Zugangs; nur mit eingeschaltetem Elternzugang (wie die Seite).
 */
class CalendarFeedController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(['calendar_feed_url' => ['required', 'string', 'max:2000']], [
            'calendar_feed_url.required' => 'Bitte die Adresse des veröffentlichten Kalenders eintragen.',
        ]);
        CalendarFeed::save(TransitionSession::access($request)->teacher(), $data['calendar_feed_url']);

        return back()->with('status', 'Kalender hinterlegt.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        CalendarFeed::forget(TransitionSession::access($request)->teacher());

        return back()->with('status', 'Kalender entfernt.');
    }

    /** Gekürzter Kalender als Text; nie zwischengespeichert. */
    public function show(Request $request, CalendarFeed $feed): Response
    {
        $ics = $feed->fetch(TransitionSession::access($request)->teacher());

        return response($ics, 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
