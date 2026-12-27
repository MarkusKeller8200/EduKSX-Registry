<?php

namespace App\Http\Controllers\Uebertritt;

use App\Http\Controllers\Controller;
use App\Models\TransitionStudent;
use App\Transition\Process\SecondTalkInvitation;
use App\Transition\Process\SecondTalkPlanning;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Termin des Zweitgesprächs durch die Klassenlehrperson (#215, U51, Auflagen 676–680): nur Datum, Zeit und Ort auf der
 * Seite des Kindes der eigenen Klasse (BOLA über StudentController::authorizeStudent), nie Lehrperson oder Adresse.
 * Die Sek-Lehrperson und die Schulleitung Primar (#703) erhalten danach eine Mitteilung (SecondTalkPlanning::scheduleByTeacher). Nicht in der Terminliste
 * «Gespräche planen» (Auflage 677).
 */
class SecondTalkAppointmentController extends Controller
{
    public function update(Request $request, TransitionStudent $student, SecondTalkPlanning $planning): RedirectResponse
    {
        StudentController::authorizeStudent($request, $student);
        $place = $request->input('place');
        $request->merge(['place' => is_string($place) ? trim($place) : $place]);
        $data = $request->validate([
            'lock_version' => ['required', 'integer', 'min:0'],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before_or_equal:'.now()->addYears(2)->toDateString()],
            'time' => ['required', 'date_format:H:i'],
            'place' => ['nullable', 'string', 'max:200'],
        ], [
            'date.required' => 'Bitte das Datum eintragen.',
            'date.after_or_equal' => 'Bitte ein Datum ab heute eintragen.',
            'date.before_or_equal' => 'Bitte ein Datum im laufenden Schuljahr eintragen.',
            'time.required' => 'Bitte die Zeit eintragen.',
            'place.max' => 'Der Ort darf höchstens 200 Zeichen lang sein.',
        ]);
        $scheduledAt = Carbon::createFromFormat('!Y-m-d H:i', $data['date'].' '.$data['time'], 'Europe/Zurich');
        if (! $scheduledAt instanceof Carbon) {
            throw ValidationException::withMessages(['date' => 'Bitte ein gültiges Datum und eine gültige Zeit eintragen.']);
        }
        $place = (string) ($data['place'] ?? '');
        $student->loadMissing('round');
        $planning->scheduleByTeacher($student, $scheduledAt, $place !== '' ? $place : null, (int) $data['lock_version']);

        return back()->with('status', 'Termin gespeichert. Die Lehrperson der Sekundarschule und, sofern erfasst, die Schulleitung Ihres Schulhauses erhalten eine Mitteilung.');
    }

    /**
     * Brief «Einladung zum zweiten Gespräch» für die Eltern zum Ausdrucken, sobald ein Termin eingetragen ist: derselbe
     * Brief wie bei der Schulleitung Sek (Auflage 724, nie gespeichert), nur für Kinder der eigenen Klasse.
     */
    public function invitation(Request $request, TransitionStudent $student, SecondTalkInvitation $invitation): Response
    {
        StudentController::authorizeStudent($request, $student);

        try {
            $content = $invitation->pdf($student);
        } catch (ValidationException $e) {
            // «zurück» wäre bei erneutem Öffnen der Brief selbst
            throw $e->redirectTo('/uebertritt/kinder/'.$student->id);
        }

        return response($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="einladung-zweitgespraech.pdf"',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
