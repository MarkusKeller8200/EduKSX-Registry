<?php

namespace App\Signature;

use App\Models\DocumentCode;
use App\Models\PlacementDecision;
use App\Transition\Form\DocumentCodes;
use App\Transition\Form\FormPdf;
use App\Transition\Form\FormsV8;
use App\Transition\Form\Templates\FormTemplates;
use App\Transition\Handover\HandoverConsent;
use App\Transition\SocialSecurityNumbers;

/**
 * Stand eines Dokumentcodes für «Papier zuordnen» (#199) und «Scan einlesen» (#231): passt der Code zum heutigen Stand
 * des Dokuments, und lässt sich «Papier liegt vor» schon bestätigen?
 */
final class PaperCodeState
{
    public function __construct(private readonly FormPdf $pdf) {}

    /** Stand des Codes = heutiger Stand des Dokuments? */
    public function isCurrent(DocumentCode $row): bool
    {
        $student = $row->student;
        if ($student->not_entering_at !== null) {
            return false;
        }

        // neue Angaben zählen nur, wenn das Blatt sie zeigt (#977)
        $values = FormsV8::state($student, $row->document, $this->pdf->documentValues($student, $row->document), FormTemplates::find($row->form_template_id));

        return hash_equals($row->state_hash, DocumentCodes::stateHash($values, $row->document));
    }

    /**
     * «Papier liegt vor» möglich? Rückseite nur, wenn die Einschulung sie verwendet und sie abgeschlossen ist (#16);
     * «Personaldaten», sobald die Schule die AHV-Nummer führt (#1081); Formular nach dem Abschluss; ZE1 und ZE2, sobald der Entscheid abgeschlossen ist.
     */
    public static function confirmable(DocumentCode $row): bool
    {
        $student = $row->student;
        if ($row->document === DocumentCodes::PERSONAL_DATA) {
            // unabhängig vom Abschluss: Die Eltern kontrollieren die Angaben auch vorher (#1081)
            return SocialSecurityNumbers::enabled();
        }
        $form = $student->form;
        if ($form === null || $form->submitted_at === null) {
            return false;
        }

        return match ($row->document) {
            DocumentCodes::SPECIAL_NEEDS => HandoverConsent::specialNeeds($student) && $form->special_needs_completed_at !== null,
            DocumentCodes::FORM => true,
            DocumentCodes::FIRST_DECISION, DocumentCodes::SECOND_DECISION => PlacementDecision::query()
                ->where('transition_student_id', $student->id)
                ->where('stage', $row->document === DocumentCodes::SECOND_DECISION ? 2 : 1)
                ->whereNotNull('submitted_at')->exists(),
            default => false,
        };
    }
}
