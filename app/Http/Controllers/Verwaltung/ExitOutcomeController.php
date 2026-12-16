<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Transition\ExitOutcome;
use App\Transition\Process\ExitOutcomes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Resultat nach dem Abschluss erfassen (#324, U65): Gymiprüfung, Sportschule, Privatschule. Recht
 * transition_rounds.write (Route); das Formular bleibt abgeschlossen, Unterschriften bleiben gültig (ExitOutcomes).
 */
class ExitOutcomeController extends Controller
{
    public function update(Request $request, TransitionStudent $student): RedirectResponse
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(401);
        }
        $data = $request->validate([
            'exit_outcome' => ['nullable', Rule::enum(ExitOutcome::class)],
        ]);
        $outcome = ExitOutcome::tryFrom((string) ($data['exit_outcome'] ?? ''));
        try {
            $result = ExitOutcomes::record($student, $outcome, $user);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['exit_outcome' => $e->getMessage()]);
        }
        $message = match (true) {
            $outcome === null => 'Resultat entfernt.',
            $outcome->leaves() => 'Resultat gespeichert. Das Kind wird nicht eingeteilt.'
                .($result['class_assignments'] > 0 ? ' Die Klasseneinteilung des Kindes ist entfernt.' : '')
                .' Steht der Eintritt fest, das Kind bitte als «nicht eintretend» markieren (löscht die erweiterten Angaben).',
            default => 'Resultat gespeichert. Das Formular und die Unterschriften bleiben unverändert.',
        };

        return back()->with('status', $message);
    }
}
