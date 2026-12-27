<?php

namespace App\Http\Controllers\Uebertritt;

use App\Http\Controllers\Controller;
use App\Models\TransitionClass;
use App\Transition\Access\TransitionSession;
use App\Transition\Form\TransitionFormService;
use App\Transition\Overview\TeacherCockpit;
use App\Transition\ReadLog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Klassen-Cockpit der Klassenlehrperson (#673): Startseite «Meine Klasse» und «Unterschriften». Die Klasse kommt nur aus
 * dem Link der Sitzung; keine Parameter.
 */
class CockpitController extends Controller
{
    public function index(Request $request, TransitionFormService $forms): Response
    {
        $class = TransitionSession::link($request)->transitionClass;

        return Inertia::render('uebertritt/uebersicht', ['class' => self::classProps($class), ...self::cockpit($class, $forms)->overview()]);
    }

    public function signatures(Request $request, TransitionFormService $forms): Response
    {
        $class = TransitionSession::link($request)->transitionClass;
        $cockpit = self::cockpit($class, $forms);

        return Inertia::render('uebertritt/unterschriften', [
            'class' => self::classProps($class),
            'signatures' => $cockpit->signatures(),
            'unsigned' => $cockpit->unsigned(),
        ]);
    }

    /** Stände aus den Zuteilungsentscheiden: Leseprotokoll wie auf der Klassenliste (Auflage 14). */
    private static function cockpit(TransitionClass $class, TransitionFormService $forms): TeacherCockpit
    {
        $cockpit = new TeacherCockpit($class, $forms);
        ReadLog::placementDecisions('list', $cockpit->studentIds(), $class->transition_round_id);

        return $cockpit;
    }

    /** @return array{name: string, school: string, round: string} */
    private static function classProps(TransitionClass $class): array
    {
        return ['name' => $class->name, 'school' => $class->school->name, 'round' => $class->round->name];
    }
}
