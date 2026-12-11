<?php

namespace App\Transition\Form;

use App\Models\TransitionStudent;
use App\Transition\ParentConsent;

/**
 * Stand der Schritte des Formulars der Klassenlehrperson je Kind (#193, Paket Z2 aus #189) für die Klassenseite:
 * Daten geprüft · Gespräch · Zuteilungsentscheid 1 · Zuteilungsentscheid 2 · abgeschlossen. Nur Ja/Nein (ZE2 zusätzlich
 * «entfällt») aus Angaben, welche die Klassenlehrperson für ihre eigene Klasse ohnehin sieht; keine neuen Inhalte,
 * keine neuen Leserechte (Auflage 601). Relationen `form` und `placementDecisions` geladen.
 */
final class FormSteps
{
    public const ITEMS = [
        'data' => 'Daten geprüft',
        'talk' => 'Gespräch',
        'ze1' => 'ZE1',
        'ze2' => 'ZE2',
        'submitted' => 'Abgeschlossen',
    ];

    /**
     * ZE2 null = entfällt (Eltern beim ZE1 einverstanden oder noch ohne Erklärung).
     *
     * @return array{data: bool, talk: bool, ze1: bool, ze2: bool|null, submitted: bool}
     */
    public static function of(TransitionStudent $student): array
    {
        $form = $student->form;
        $first = $student->placementDecisions->firstWhere('stage', 1);
        $second = $student->placementDecisions->firstWhere('stage', 2);

        return [
            'data' => $form?->data_checked_at !== null,
            'talk' => $form?->preliminary_talk_on !== null,
            'ze1' => $first?->division !== null && $first->parent_consent !== null,
            'ze2' => $first?->parent_consent === ParentConsent::Disagreed->value ? $second?->parent_consent !== null : null,
            'submitted' => $form?->submitted_at !== null,
        ];
    }
}
