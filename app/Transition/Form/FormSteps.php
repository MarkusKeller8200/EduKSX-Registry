<?php

namespace App\Transition\Form;

use App\Models\TransitionStudent;
use App\Transition\ParentConsent;

/**
 * Stand der Schritte des Formulars der Klassenlehrperson je Kind (#193, Paket Z2 aus #189) für die Klassenseite:
 * Daten geprüft · Zuteilung · abgeschlossen. Nur Ja/Nein aus Angaben, welche die Klassenlehrperson für ihre eigene
 * Klasse ohnehin sieht; keine neuen Inhalte, keine neuen Leserechte (Auflage 601). Bewusst ohne «Gespräch» (Datum der
 * voraussichtlichen Zuteilung nur in der Detailansicht, Auflage 197) und ohne eigene ZE2-Spalte: ZE1 und ZE2 sind zu
 * «Zuteilung erledigt» verdichtet, damit die Liste keine Nichteinigung je Kind zeigt (wie Auflage 248). Relationen
 * `form` und `placementDecisions` geladen.
 */
final class FormSteps
{
    public const ITEMS = [
        'data' => 'Daten geprüft',
        'allocation' => 'Zuteilung',
        'submitted' => 'Abgeschlossen',
    ];

    /**
     * «Zuteilung» erledigt = ZE1 mit Abteilung und Erklärung der Eltern, bei «nicht einverstanden» zusätzlich ZE2 mit
     * Erklärung.
     *
     * @return array{data: bool, allocation: bool, submitted: bool}
     */
    public static function of(TransitionStudent $student): array
    {
        $form = $student->form;
        $first = $student->placementDecisions->firstWhere('stage', 1);
        $second = $student->placementDecisions->firstWhere('stage', 2);

        $firstDone = $first?->division !== null && $first->parent_consent !== null;
        $allocation = $firstDone && ($first->parent_consent !== ParentConsent::Disagreed->value || $second?->parent_consent !== null);

        return [
            'data' => $form?->data_checked_at !== null,
            'allocation' => $allocation,
            'submitted' => $form?->submitted_at !== null,
        ];
    }
}
