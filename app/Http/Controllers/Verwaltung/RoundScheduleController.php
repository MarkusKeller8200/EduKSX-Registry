<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Models\TransitionRound;
use App\Transition\Process\RoundSchedule;
use App\Transition\RoundLock;
use EduKSX\Core\Eloquent\StaleModel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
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
        // Zeiträume (#563, #580): «bis» nicht vor «von», wenn beide gesetzt sind
        $messages = [];
        foreach (RoundSchedule::RANGES as $from => [$to, $label]) {
            if ($request->filled($from)) {
                $rules[$to][] = 'after_or_equal:'.$from;
            }
            $messages[$to.'.after_or_equal'] = '«'.$label.' bis» liegt nicht vor «von».';
        }
        $data = $request->validate($rules, $messages + [
            'schedule_notes.array' => 'Unbekannter Termin beim Hinweis.',
            'schedule_notes.*.string' => 'Der Hinweis ist kein Text.',
            'schedule_notes.*.max' => 'Ein Hinweis darf höchstens '.RoundSchedule::NOTE_MAX.' Zeichen haben.',
            'schedule_notes.*.not_regex' => 'Ein Hinweis darf keine Zeilenumbrüche oder Steuerzeichen enthalten.',
        ]);
        $dates = [];
        foreach (array_keys(RoundSchedule::FIELDS) as $field) {
            $dates[$field] = $data[$field] ?? null;
        }

        return $this->save($round, $data['lock_version'], $dates, $data['schedule_notes'] ?? null, 'Terminplan gespeichert.');
    }

    /**
     * Einzelner Termin aus der Zeitachse (#619): nur die mitgesendeten Termine und Hinweise ändern sich, auch Fristen der
     * Einschulung. Es gelten dieselben Regeln wie in den Formularen «Terminplan» und «Einschulung bearbeiten».
     */
    public function updateEntry(Request $request, TransitionRound $round): RedirectResponse
    {
        RoundLock::assertWritable($round, 'schedule');
        $keys = implode(',', RoundSchedule::noteKeys());
        $data = $request->validate([
            'lock_version' => ['required', 'integer'],
            'dates' => ['required', 'array:'.$keys],
            'dates.*' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['sometimes', 'array:'.$keys],
            'notes.*' => ['nullable', 'string', 'max:'.RoundSchedule::NOTE_MAX, 'not_regex:/[\x00-\x1F\x7F]/'],
        ], [
            'dates.required' => 'Bitte einen Termin wählen.',
            'dates.array' => 'Unbekannter Termin.',
            'dates.*.date_format' => 'Bitte ein Datum wählen.',
            'notes.array' => 'Unbekannter Termin beim Hinweis.',
            'notes.*.string' => 'Der Hinweis ist kein Text.',
            'notes.*.max' => 'Ein Hinweis darf höchstens '.RoundSchedule::NOTE_MAX.' Zeichen haben.',
            'notes.*.not_regex' => 'Ein Hinweis darf keine Zeilenumbrüche oder Steuerzeichen enthalten.',
        ]);
        $this->assertDates($round, $data['dates']);
        // Hinweise der übrigen Termine bleiben
        $notes = isset($data['notes']) ? [...RoundSchedule::notes($round), ...$data['notes']] : null;

        return $this->save($round, $data['lock_version'], $data['dates'], $notes, 'Termin gespeichert.', short: true);
    }

    /**
     * Zusammen mit den übrigen, gespeicherten Terminen prüfen: Zeiträume, Pflichtfristen und ihre Reihenfolge.
     *
     * @param  array<string, string|null>  $changed
     */
    private function assertDates(TransitionRound $round, array $changed): void
    {
        $value = function (string $field) use ($round, $changed): ?string {
            if (array_key_exists($field, $changed)) {
                return $changed[$field];
            }
            $stored = $round->getAttribute($field);

            return $stored instanceof Carbon ? $stored->toDateString() : null;
        };
        $errors = [];
        foreach (['submission_due_on', 'links_valid_until_on'] as $field) {
            if ($value($field) === null) {
                $errors[$field] = 'Diese Frist braucht ein Datum.';
            }
        }
        // «später» darf nicht vor «früher» liegen; nur prüfen, was diese Änderung berührt
        $pairs = [
            ['submission_due_on', 'second_submission_due_on', 'Die Frist ZE2 liegt nach der Frist ZE1.'],
            ['submission_due_on', 'links_valid_until_on', 'Die Links gelten mindestens bis zur Frist ZE1.'],
        ];
        foreach (RoundSchedule::RANGES as $from => [$to, $label]) {
            $pairs[] = [$from, $to, '«'.$label.' bis» liegt nicht vor «von».'];
        }
        foreach ($pairs as [$early, $late, $message]) {
            $touched = array_key_exists($early, $changed) || array_key_exists($late, $changed);
            if ($touched && $value($early) !== null && $value($late) !== null && $value($late) < $value($early)) {
                $errors[array_key_exists($late, $changed) ? $late : $early] ??= $message;
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages(array_combine(array_map(fn (string $field): string => 'dates.'.$field, array_keys($errors)), array_values($errors)));
        }
    }

    /** Überschneidung mit Ferien oder Wochenende bestätigen oder die Bestätigung zurücknehmen (#666). Wer das war, steht nur in der Änderungshistorie. */
    public function confirmCheck(Request $request, TransitionRound $round): RedirectResponse
    {
        RoundLock::assertWritable($round, 'check');
        $data = $request->validate([
            'key' => ['required', 'string', Rule::in(RoundSchedule::noteKeys())],
            'fingerprint' => ['required', 'string', 'size:64'],
            'confirmed' => ['required', 'boolean'],
            'lock_version' => ['required', 'integer'],
        ]);
        $check = collect(RoundSchedule::checks($round))->firstWhere('key', $data['key']);
        // bestätigt wird nur, was angezeigt war
        if ($check === null || ! hash_equals($check['fingerprint'], $data['fingerprint'])) {
            throw ValidationException::withMessages(['check' => 'Der Termin oder die Ferien haben sich geändert. Bitte die Seite neu laden.']);
        }
        if ($check['statutory']) {
            throw ValidationException::withMessages(['check' => 'Eine gesetzliche Frist lässt sich nicht bestätigen. Bitte den Termin anpassen.']);
        }
        try {
            $round->assertLockVersion($data['lock_version']);
            RoundSchedule::confirmCheck($round, $data['key'], (bool) $data['confirmed']);
        } catch (StaleModel) {
            throw ValidationException::withMessages(['check' => 'Die Einschulung wurde inzwischen geändert. Bitte die Seite neu laden.']);
        }

        return back()->with('status', $data['confirmed'] ? 'Überschneidung bestätigt.' : 'Bestätigung zurückgenommen.');
    }

    /** Termine auf der öffentlichen Seite für Eltern freigeben oder zurücknehmen, mit Zeit und Ort der Infoveranstaltung (#724, U106). */
    public function publish(Request $request, TransitionRound $round): RedirectResponse
    {
        RoundLock::assertWritable($round, 'published');
        $data = $request->validate([
            'lock_version' => ['required', 'integer'],
            'info_event_place' => ['nullable', 'string', 'max:200', 'not_regex:/[\x00-\x1F\x7F]/'],
            'published' => ['required', 'boolean'],
        ], [
            'info_event_place.max' => 'Zeit und Ort dürfen zusammen höchstens 200 Zeichen haben.',
            'info_event_place.not_regex' => 'Bitte Zeit und Ort auf einer Zeile eingeben.',
        ]);
        $published = (bool) $data['published'];
        try {
            $round->assertLockVersion($data['lock_version']);
            $round->forceFill([
                'info_event_place' => $data['info_event_place'] ?? null,
                'parent_dates_published_at' => $published ? ($round->parent_dates_published_at ?? now()) : null,
            ])->save();
        } catch (StaleModel) {
            throw ValidationException::withMessages(['lock_version' => 'Die Einschulung wurde inzwischen geändert. Bitte die Seite neu laden.']);
        }

        return back()->with('status', $published ? 'Termine für die Eltern gespeichert und freigegeben.' : 'Gespeichert. Die Termine sind nicht öffentlich.');
    }

    /**
     * @param  array<string, string|null>  $dates
     * @param  array<string, string|null>|null  $notes  null = Hinweise unverändert
     * @param  bool  $short  Hinweise nur ankündigen, die Seite zeigt sie im Terminplan bereits einzeln
     */
    private function save(TransitionRound $round, int|string $lockVersion, array $dates, ?array $notes, string $message, bool $short = false): RedirectResponse
    {
        try {
            $round->assertLockVersion($lockVersion);
            foreach ($dates as $field => $date) {
                $round->setAttribute($field, $date);
            }
            if ($notes !== null) {
                $notes = array_filter($notes, fn (?string $note): bool => $note !== null && $note !== '');
                $round->schedule_notes = $notes === [] ? null : $notes;
            }
            $round->save();
        } catch (StaleModel) {
            throw ValidationException::withMessages(['lock_version' => 'Die Einschulung wurde inzwischen geändert. Bitte die Seite neu laden.']);
        }
        $hints = RoundSchedule::hints($round);
        // Ferien oder Wochenende (#329, U73): nur Hinweis, gespeichert wird trotzdem
        $warnings = RoundSchedule::warnings($round);
        if ($short) {
            return back()->with('status', $message.($hints === [] && $warnings === [] ? '' : ' Bitte die Hinweise zum Terminplan beachten.'));
        }

        return back()->with('status', trim($message
            .($hints === [] ? '' : ' Bitte Reihenfolge prüfen: '.implode(' ', $hints))
            .($warnings === [] ? '' : ' Bitte prüfen: '.implode(' ', $warnings))));
    }
}
