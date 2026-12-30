<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Models\TransitionStudent;
use App\Transition\Process\AppealOutcome;
use App\Transition\Process\BoardDecisionService;
use App\Transition\Process\HearingAbsence;
use App\Transition\Process\ReferralResponsible;
use App\Transition\SchoolModel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Schulpflege der Sekundarstufe und Rekurs (#66, U29, U38): Überweisung, Entscheid, Eröffnung bzw. Rekurs erfassen.
 * Recht placement_decisions.board_write (admin, school_head), frischer zweiter Faktor; nur wenn die Eltern dem ZE2
 * nicht zugestimmt haben, auch nach Abschluss der Einschulung. Keine Felder für Begründung und Akten; Anhörung: BoardHearingController.
 * Geschäftsnummern verschlüsselt und ohne Namen (Auflage 195). Führt die Einschulung Niveaufächer (Sek-Modell, #124),
 * verlangen Entscheid und Rekurs «geändert» eine Anforderungsstufe je Fach; ohne Niveaufächer sind Stufen verboten.
 */
class BoardDecisionController extends Controller
{
    /** Geschäftsnummer: Buchstaben, Ziffern und Trennzeichen, höchstens 50 Zeichen (keine Namen, Hinweis in der Oberfläche) */
    private const REFERENCE = ['nullable', 'string', 'max:50', 'regex:/^[\pL\pN][\pL\pN .\/:_-]*$/u'];

    public function board(Request $request, TransitionStudent $student, BoardDecisionService $service): RedirectResponse
    {
        $model = SchoolModel::fromRound($student->round);
        $data = $request->validate([
            'lock_version' => ['required', 'integer', 'min:0'],
            'referred_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            // Nachweis der Überweisung (#829): ob nötig, prüft BoardDecisionService
            'referral_responsible' => ['nullable', Rule::enum(ReferralResponsible::class)],
            'decided_on' => ['bail', 'nullable', 'required_with:division,hearing_absence', 'date_format:Y-m-d', 'after_or_equal:referred_on', 'before_or_equal:today'],
            // nur Abteilungen, die die Einschulung führt (Sek-Modell, #124)
            'division' => ['nullable', 'required_with:decided_on', Rule::in($model->divisionValues())],
            'decision_reference' => self::REFERENCE,
            'notified_on' => ['bail', 'nullable', 'date_format:Y-m-d', 'prohibited_if:decided_on,null', 'after_or_equal:decided_on', 'before_or_equal:today'],
            // Entscheid ohne Anhörung (#830): feste Auswahl, ob nötig, prüft BoardDecisionService
            'hearing_absence' => ['nullable', Rule::enum(HearingAbsence::class)],
        ] + self::levelRules($model, 'levels', 'required_with:decided_on'), [
            'referred_on.required' => 'Bitte das Datum der Überweisung eintragen.',
            'decided_on.required_with' => 'Bitte das Datum des Entscheids eintragen.',
            'decided_on.after_or_equal' => 'Der Entscheid liegt nach der Überweisung.',
            'division.required_with' => 'Bitte die zugeteilte Abteilung wählen.',
            'decision_reference.regex' => 'Bitte nur die Geschäftsnummer eintragen (Buchstaben, Ziffern, Punkt, Schrägstrich, Bindestrich), ohne Namen.',
            'notified_on.prohibited_if' => 'Eröffnet werden kann erst ein erfasster Entscheid.',
            'notified_on.after_or_equal' => 'Die Eröffnung liegt nach dem Entscheid.',
            '*.before_or_equal' => 'Das Datum darf nicht in der Zukunft liegen.',
        ] + self::levelMessages($model, 'levels', 'required_with'));
        $service->recordBoard($student, $this->nullable($data, ['referred_on', 'referral_responsible', 'decided_on', 'division', 'decision_reference', 'notified_on'])
            + (array_key_exists('hearing_absence', $data) ? $this->nullable($data, ['hearing_absence']) : [])
            + ['levels' => $this->levels($model, $data['levels'] ?? null)], (int) $data['lock_version']);

        return back()->with('status', 'Angaben der Schulpflege gespeichert.');
    }

    public function appeal(Request $request, TransitionStudent $student, BoardDecisionService $service): RedirectResponse
    {
        $model = SchoolModel::fromRound($student->round);
        $data = $request->validate([
            'lock_version' => ['required', 'integer', 'min:0'],
            'appeal_filed_on' => ['nullable', 'required_with:appeal_decided_on,appeal_outcome,appeal_reference', 'date_format:Y-m-d', 'before_or_equal:today'],
            'appeal_decided_on' => ['bail', 'nullable', 'required_with:appeal_outcome', 'date_format:Y-m-d', 'after_or_equal:appeal_filed_on', 'before_or_equal:today'],
            'appeal_outcome' => ['nullable', 'required_with:appeal_decided_on', Rule::enum(AppealOutcome::class)],
            'appeal_division' => ['nullable', 'required_if:appeal_outcome,'.AppealOutcome::Changed->value, Rule::in($model->divisionValues())],
            'appeal_reference' => self::REFERENCE,
        ] + self::levelRules($model, 'appeal_levels', 'required_if:appeal_outcome,'.AppealOutcome::Changed->value), [
            'appeal_filed_on.required_with' => 'Bitte das Datum eintragen, an dem der Rekurs eingereicht wurde.',
            'appeal_decided_on.required_with' => 'Bitte das Datum des Rekursentscheids eintragen.',
            'appeal_decided_on.after_or_equal' => 'Der Rekursentscheid liegt nach der Einreichung.',
            'appeal_outcome.required_with' => 'Bitte das Ergebnis des Rekurses wählen.',
            'appeal_division.required_if' => 'Bitte die neue Abteilung wählen.',
            'appeal_reference.regex' => 'Bitte nur die Geschäftsnummer eintragen (Buchstaben, Ziffern, Punkt, Schrägstrich, Bindestrich), ohne Namen.',
            '*.before_or_equal' => 'Das Datum darf nicht in der Zukunft liegen.',
        ] + self::levelMessages($model, 'appeal_levels', 'required_if'));
        $service->recordAppeal($student, $this->nullable($data, ['appeal_filed_on', 'appeal_decided_on', 'appeal_outcome', 'appeal_division', 'appeal_reference'])
            + ['appeal_levels' => $this->levels($model, $data['appeal_levels'] ?? null)], (int) $data['lock_version']);

        return back()->with('status', 'Angaben zum Rekurs gespeichert.');
    }

    /**
     * Anforderungsstufe je Niveaufach (#124) wie im Formular der KLP: nur geführte Fächer und Stufen des Modells; ohne
     * Niveaufächer verboten.
     *
     * @return array<string, mixed>
     */
    private static function levelRules(SchoolModel $model, string $field, string $required): array
    {
        if (! $model->hasLevels()) {
            return [$field => ['prohibited']];
        }
        $rules = [$field => ['nullable', 'array:'.implode(',', $model->subjectValues())]];
        foreach ($model->subjectValues() as $subject) {
            $rules["$field.$subject"] = ['nullable', $required, Rule::in($model->levelValues())];
        }

        return $rules;
    }

    /** @return array<string, string> */
    private static function levelMessages(SchoolModel $model, string $field, string $rule): array
    {
        $messages = [$field.'.prohibited' => 'Diese Einschulung führt keine Niveaufächer.'];
        foreach ($model->subjects as $subject) {
            $messages["$field.{$subject->value}.$rule"] = 'Bitte die Anforderungsstufe '.$subject->label().' wählen.';
        }

        return $messages;
    }

    /**
     * Bereinigte Stufen; leer → null.
     *
     * @return array<string, string>|null
     */
    private function levels(SchoolModel $model, mixed $levels): ?array
    {
        $clean = $model->cleanLevels(is_array($levels) ? $levels : null);

        return $clean !== [] ? $clean : null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $fields
     * @return array<string, string|null>
     */
    private function nullable(array $data, array $fields): array
    {
        $values = [];
        foreach ($fields as $field) {
            $value = trim((string) ($data[$field] ?? ''));
            $values[$field] = $value !== '' ? $value : null;
        }

        return $values;
    }
}
