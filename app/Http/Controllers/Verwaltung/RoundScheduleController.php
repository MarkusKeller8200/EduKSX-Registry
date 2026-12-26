<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Models\TransitionRound;
use App\Transition\Process\RoundSchedule;
use App\Transition\RoundLock;
use EduKSX\Core\Eloquent\StaleModel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Terminplan einer Einschulung nach Handreichung VSA (#66, U28): Infoveranstaltung, Gespräch voraussichtliche
 * Zuteilung, Gesamtbeurteilung, Promotionssitzung der Schulpflege, wirksam ab. Recht transition_rounds.write. Die
 * Reihenfolge ist nur ein Hinweis (RoundSchedule::hints), gespeichert wird auch bei Abweichung. Abgeschlossene
 * Einschulung: nur lesen (H2). Je Termin ein freiwilliger interner Hinweis (#573), ohne Angaben zu Personen.
 */
class RoundScheduleController extends Controller
{
    public function update(Request $request, TransitionRound $round): RedirectResponse
    {
        RoundLock::assertWritable($round, 'schedule');
        $rules = ['lock_version' => ['required', 'integer']];
        foreach (array_keys(RoundSchedule::FIELDS) as $field) {
            $rules[$field] = ['nullable', 'date_format:Y-m-d'];
        }
        // Interner Hinweis je Termin (#573): nur bekannte Schlüssel, einzeilig, höchstens 200 Zeichen
        $rules['schedule_notes'] = ['sometimes', 'array:'.implode(',', RoundSchedule::noteKeys())];
        $rules['schedule_notes.*'] = ['nullable', 'string', 'max:'.RoundSchedule::NOTE_MAX, 'not_regex:/[\x00-\x1F\x7F]/'];
        // Einteilung durch die Sekundarschule (#563): «bis» nicht vor «von», wenn beide gesetzt sind
        if ($request->filled('placement_from_on')) {
            $rules['placement_to_on'][] = 'after_or_equal:placement_from_on';
        }
        $data = $request->validate($rules, [
            'placement_to_on.after_or_equal' => '«Einteilung durch die Sekundarschule bis» liegt nicht vor «von».',
            'schedule_notes.array' => 'Unbekannter Termin beim Hinweis.',
            'schedule_notes.*.string' => 'Der Hinweis ist kein Text.',
            'schedule_notes.*.max' => 'Ein Hinweis darf höchstens '.RoundSchedule::NOTE_MAX.' Zeichen haben.',
            'schedule_notes.*.not_regex' => 'Ein Hinweis darf keine Zeilenumbrüche oder Steuerzeichen enthalten.',
        ]);
        try {
            $round->assertLockVersion($data['lock_version']);
            foreach (array_keys(RoundSchedule::FIELDS) as $field) {
                $round->setAttribute($field, $data[$field] ?? null);
            }
            if (array_key_exists('schedule_notes', $data)) {
                $notes = array_filter($data['schedule_notes'], fn (?string $note): bool => $note !== null && $note !== '');
                $round->schedule_notes = $notes === [] ? null : $notes;
            }
            $round->save();
        } catch (StaleModel) {
            throw ValidationException::withMessages(['lock_version' => 'Die Einschulung wurde inzwischen geändert. Bitte die Seite neu laden.']);
        }
        $hints = RoundSchedule::hints($round);
        // Ferien oder Wochenende (#329, U73): nur Hinweis, gespeichert wird trotzdem
        $warnings = RoundSchedule::warnings($round);

        return back()->with('status', trim('Terminplan gespeichert.'
            .($hints === [] ? '' : ' Bitte Reihenfolge prüfen: '.implode(' ', $hints))
            .($warnings === [] ? '' : ' Bitte prüfen: '.implode(' ', $warnings))));
    }
}
