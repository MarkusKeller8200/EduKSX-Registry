<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Models\TransitionRound;
use App\Models\User;
use App\Transition\LevelSubject;
use App\Transition\Planning\PlanningChecklist;
use App\Transition\RoundLock;
use App\Transition\RoundStatus;
use App\Transition\SchoolModel;
use EduKSX\Core\Eloquent\StaleModel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Planung einer Einschulung erfassen und bestätigen (#571), Recht transition_rounds.write. Eröffnen prüft die
 * Bestätigungen selbst (TransitionRoundController::open). Abgeschlossen oder ab Beginn des Sek-Schuljahres: nur lesen.
 */
class RoundPlanningController extends Controller
{
    public function confirm(Request $request, TransitionRound $round, string $point): RedirectResponse
    {
        $this->assertEditable($round);
        $data = $request->validate(['fingerprint' => ['nullable', 'string']]);
        $current = PlanningChecklist::evaluate($round)[$point];
        if ($current['missing'] !== []) {
            throw ValidationException::withMessages(['planning' => '«'.$current['label'].'» lässt sich noch nicht bestätigen: '.implode(', ', $current['missing']).'.']);
        }
        // bestätigt wird, was die Person gesehen hat
        if (! hash_equals((string) $current['fingerprint'], (string) ($data['fingerprint'] ?? ''))) {
            throw ValidationException::withMessages(['planning' => 'Die Angaben wurden inzwischen geändert. Bitte prüfen und erneut bestätigen.']);
        }
        /** @var User $user */
        $user = $request->user();
        PlanningChecklist::confirm($round, $point, $user, (string) $current['fingerprint']);

        return back()->with('status', '«'.$current['label'].'» bestätigt.');
    }

    public function contact(Request $request, TransitionRound $round, string $point): RedirectResponse
    {
        $this->assertEditable($round);
        $role = PlanningChecklist::CONTACTS[$point];
        $data = $request->validate([
            'contact_id' => ['required', 'string', Rule::in(PlanningChecklist::candidates()->pluck('id')->all())],
            'function' => ['nullable', 'string', 'max:'.PlanningChecklist::FUNCTION_MAX, 'not_regex:/[\x00-\x1F\x7F]/'],
            'phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9 +()\/.\-]{3,40}$/'],
            'lock_version' => ['required', 'integer'],
        ], [
            'contact_id.required' => 'Bitte eine Person wählen.',
            'contact_id.in' => 'Bitte eine Person aus der Liste wählen.',
            'function.max' => 'Die Funktion darf höchstens '.PlanningChecklist::FUNCTION_MAX.' Zeichen haben.',
            'function.not_regex' => 'Die Funktion darf keine Zeilenumbrüche oder Steuerzeichen enthalten.',
            'phone.regex' => 'Bitte eine Telefonnummer eingeben, z. B. 044 000 00 00.',
        ]);
        $this->save($round, $data['lock_version'], [
            $role.'_contact_id' => $data['contact_id'],
            $role.'_contact_function' => $data['function'] ?? null,
            $role.'_contact_phone' => $data['phone'] ?? null,
        ]);

        return back()->with('status', '«'.PlanningChecklist::POINTS[$point].'» gespeichert.');
    }

    /** Modell der Sekundarstufe dieser Einschulung: nur solange sie vorbereitet ist. */
    public function model(Request $request, TransitionRound $round): RedirectResponse
    {
        $this->assertEditable($round);
        if ($round->status !== RoundStatus::Draft) {
            throw ValidationException::withMessages(['divisions' => 'Nach dem Eröffnen lässt sich das Modell nicht mehr ändern.']);
        }
        $data = $request->validate([
            'divisions' => ['required', Rule::in(array_keys(SchoolModel::DIVISION_CHOICES))],
            'subjects' => ['present', 'array', 'max:'.SchoolModel::MAX_SUBJECTS],
            'subjects.*' => ['distinct', Rule::enum(LevelSubject::class)],
            'levels' => ['required', Rule::in(array_keys(SchoolModel::LEVEL_CHOICES))],
            'lock_version' => ['required', 'integer'],
        ], ['subjects.max' => SchoolModel::TOO_MANY_SUBJECTS]);
        $model = SchoolModel::fromStrings($data['divisions'], implode(',', $data['subjects']), $data['levels'], $round->school_form, $round->special_needs_page);
        if ($round->secondaryClasses()->whereNotIn('division', $model->divisionValues())->exists()) {
            throw ValidationException::withMessages(['divisions' => 'Es gibt schon Sek-Klassen einer Abteilung, die wegfallen würde. Bitte zuerst diese Klassen ändern.']);
        }
        $this->save($round, $data['lock_version'], $model->roundAttributes());

        return back()->with('status', 'Modell der Sekundarstufe gespeichert.');
    }

    /** Testmail simulieren (local, staging, testing und Demo): sendet nichts. */
    public function simulateMail(Request $request, TransitionRound $round): RedirectResponse
    {
        abort_unless(PlanningChecklist::simulationAllowed(), 404);
        $this->assertEditable($round);
        $data = $request->validate(['lock_version' => ['required', 'integer']]);
        $this->save($round, $data['lock_version'], ['mail_test_simulated_at' => now()]);

        return back()->with('status', 'Testmail simuliert. Es wurde nichts gesendet.');
    }

    private function assertEditable(TransitionRound $round): void
    {
        RoundLock::assertWritable($round, 'planning');
        if ($round->accessEnded()) {
            throw ValidationException::withMessages(['planning' => 'Das Sek-Schuljahr dieser Einschulung hat begonnen. Die Planung ist nur noch lesbar.']);
        }
    }

    /** @param  array<string, mixed>  $values */
    private function save(TransitionRound $round, int|string $lockVersion, array $values): void
    {
        try {
            $round->assertLockVersion($lockVersion);
            $round->forceFill($values)->save();
        } catch (StaleModel) {
            throw ValidationException::withMessages(['lock_version' => 'Die Einschulung wurde inzwischen geändert. Bitte die Seite neu laden.']);
        }
    }
}
