<?php

namespace App\Transition\Form;

use App\Models\TransitionStudent;
use App\Transition\Assistant\TeacherChecklist;
use App\Transition\ParentConsent;

/**
 * Fortschritt der Formularschritte im Menü der Klassenlehrperson (#919): nur Ja/Nein, nur beim geöffneten Kind der eigenen
 * Klasse, nie in einer Liste (Auflagen 197, 601, 2315). Nach dem Abschluss gelten die Schritte mit Pflichtangaben als
 * erledigt; ein nicht erfasstes Standortgespräch bleibt offen. «Abschluss» braucht auch die Unterschriften.
 */
final class FormProgress
{
    /**
     * @param  array<string, mixed>  $missing  aus {@see TransitionFormService::missing()}
     * @param  bool  $protected  false = Zugang ohne besonders schützenswerte Angaben: kein Stand der Beilage (Auflage 1540)
     * @return array{daten: bool, gespraech: bool, ze1: bool, zweitgespraech: bool, ze2: bool, sonderpaedagogik: bool, abschluss: bool}
     */
    public static function of(TransitionStudent $student, array $missing, bool $protected): array
    {
        $form = $student->form;
        $submitted = $form?->submitted_at !== null;
        // vor dem Speichern der Uneinigkeit gibt es noch keine Pflichtangaben: die beiden Schritte sind dann offen, nicht erledigt
        $disagreed = $student->placementDecisions->firstWhere('stage', 1)?->parent_consent === ParentConsent::Disagreed->value;
        $complete = fn (string $prefix): bool => array_filter(array_keys($missing), fn (string $key): bool => str_starts_with($key, $prefix)) === [];
        $talk = array_filter(array_keys($missing), fn (string $key): bool => in_array($key, ['ze2.conversation_held_on', 'ze2.guardians_present'], true)) === [];
        $decision = array_filter(array_keys($missing), fn (string $key): bool => str_starts_with($key, 'ze2.')
            && ! in_array($key, ['ze2.conversation_held_on', 'ze2.guardians_present'], true)) === [];

        return [
            'daten' => $submitted || ($form?->data_checked_at !== null && $student->schooling_reviewed_at !== null && $complete('personal.') && $complete('guardians.')),
            'gespraech' => $form?->preliminary_talk_on !== null,
            'ze1' => $submitted || $complete('ze1.'),
            'zweitgespraech' => $disagreed && ($submitted || $talk),
            'ze2' => $disagreed && ($submitted || $decision),
            'sonderpaedagogik' => $protected && $form?->special_needs_completed_at !== null,
            'abschluss' => $submitted && TeacherChecklist::signed($student),
        ];
    }

    /**
     * Auswahl «Lernende wechseln»: nur Namen der eigenen Klasse, ohne Stand; Kinder «nicht eintretend» fehlen wie ihr Formular.
     *
     * @return list<array{id: string, name: string}>
     */
    public static function classmates(TransitionStudent $student): array
    {
        return array_values(TransitionStudent::query()->where('transition_class_id', $student->transition_class_id)->whereNull('not_entering_at')
            ->orderBy('family_name')->orderBy('given_name')->orderBy('id')->get(['id', 'family_name', 'given_name'])
            ->map(fn (TransitionStudent $s): array => ['id' => $s->id, 'name' => $s->given_name.' '.$s->family_name])->all());
    }
}
