<?php

namespace App\Http\Controllers\Uebertritt;

use App\Http\Controllers\Controller;
use App\Testing\TestMode;
use App\Transition\Access\TransitionSession;
use App\Transition\Calendar\TeacherSubscriptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Terminplan der eigenen Klasse abonnieren (#677): Adresse erstellen, ersetzen, beenden. Abruf: Verwaltung\ScheduleSubscriptionController. */
class ScheduleSubscriptionController extends Controller
{
    /** Name der einmaligen Angabe in der Sitzung */
    public const FLASH = 'teacher_calendar_subscription_url';

    public function store(Request $request): RedirectResponse
    {
        // Die Sicht aus dem Testmodus gehört nicht der Lehrperson (Auflage 1813)
        $link = TransitionSession::access($request)->link();
        abort_if($link === null || self::testing($request), 404);

        return back()->with(self::FLASH, route('terminplan.kalender', TeacherSubscriptions::create($link)));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $link = TransitionSession::access($request)->link();
        abort_if($link === null || self::testing($request), 404);
        TeacherSubscriptions::end($link);

        return back()->with('status', 'Kalenderabo beendet.');
    }

    public static function testing(Request $request): bool
    {
        return $request->session()->has(TestMode::SESSION_TRANSITION);
    }
}
