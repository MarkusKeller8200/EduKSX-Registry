<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\EnvironmentVariables;
use App\Support\Organization;
use EduKSX\Core\Security\SecurityLog;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administration › Einstellungen › Umgebungsvariablen (#311, KONZEPT-ADMIN AD12): alle Umgebungsvariablen der Instanz
 * mit Wert, Herkunft und Vorgabe. Recht `developer.read` (Rolle admin, nie in Produktion) und frischer zweiter Faktor;
 * Geheimnisse und Personenangaben verborgen (App\Support\EnvironmentVariables). Jeder Aufruf steht im
 * Sicherheitsprotokoll, ohne Werte.
 */
class EnvironmentController extends Controller
{
    public function __invoke(): Response
    {
        SecurityLog::record('developer.environment_viewed', Organization::id(), []);

        $variables = EnvironmentVariables::all();

        return Inertia::render('admin/einstellungen/umgebung', [
            'variables' => $variables,
            'environment' => (string) app()->environment(),
            'configCached' => app()->configurationIsCached(),
        ]);
    }
}
