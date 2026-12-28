<?php

namespace App\Http\Controllers\Eltern;

use App\Http\Controllers\Controller;
use App\Support\RegistrySettings;
use App\Transition\ClassAssignment\ClassAnnouncement;
use App\Transition\Parents\Access\LoginWithoutLetter;
use App\Transition\Parents\Access\ParentSession;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Klassenzuteilung im Elternzugang (#739, Auflagen 2044–2046, Ausnahme zu 737): Klasse, Schulhaus und Klassenlehrperson des eigenen
 * Kindes. Erreichbar nur im Fenster (EnsureParentSession). Nie Abteilung, Wünsche oder der Grund, warum etwas fehlt.
 */
class ClassController extends Controller
{
    public const PROPS = ['child', 'assignment', 'school_year', 'until', 'contact', 'session'];

    public function __invoke(Request $request): Response
    {
        $access = ParentSession::access($request);
        $student = $access->student;

        return Inertia::render('eltern/klasse', [
            'child' => ['given_name' => trim($student->given_name)],
            // ohne Brief (#745) wie jeder andere Grund: «Die Schule informiert Sie direkt»
            'assignment' => LoginWithoutLetter::applies($access) ? null : ClassAnnouncement::forParents($student),
            'school_year' => $student->round->schoolYearLabel('lang'),
            'until' => ClassAnnouncement::endsOn($student->round),
            'contact' => RegistrySettings::contact(),
            'session' => ParentSession::remaining($request),
        ]);
    }
}
