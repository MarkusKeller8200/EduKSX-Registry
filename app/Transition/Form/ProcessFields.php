<?php

namespace App\Transition\Form;

use App\Models\PlacementDecision;
use App\Models\TransitionForm;
use App\Transition\Process\ConversationMode;
use Illuminate\Validation\Rule;

/**
 * Felder des Prozesses nach VSA im Formular der Klassenlehrperson (#66):
 * - U34 Gespräch voraussichtliche Zuteilung: Datum je Kind (`preliminary_talk_on`, transition_forms)
 * - U35 Einigung auf dem Korrespondenzweg: `ze1.conversation_mode` statt Gesprächsdatum; beim Korrespondenzweg werden
 *   Gesprächsdatum und Ort nicht gespeichert und nicht verlangt.
 */
final class ProcessFields
{
    /** @return array<string, mixed> Regeln für Uebertritt\StudentController::rules() */
    public static function rules(): array
    {
        return [
            'preliminary_talk_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'ze1.conversation_mode' => ['nullable', Rule::enum(ConversationMode::class)],
        ];
    }

    /** @param  array<string, mixed>  $data  validierte Angaben des Formulars */
    public static function applyForm(TransitionForm $form, array $data): void
    {
        if (array_key_exists('preliminary_talk_on', $data)) {
            $form->forceFill(['preliminary_talk_on' => $data['preliminary_talk_on'] !== null ? (string) $data['preliminary_talk_on'] : null]);
        }
    }

    /**
     * ZE1: Art des Elterngesprächs. Ohne Angabe gilt ein erfasstes Gesprächsdatum als «im Gespräch». Fehlt der Schlüssel
     * im Request ganz, bleibt eine gewählte Art bestehen (beim Korrespondenzweg weiterhin ohne Datum und Ort); nur eine
     * noch leere Art wird bei erfasstem Gesprächsdatum zu «im Gespräch» ergänzt.
     *
     * @param  array<string, mixed>  $ze1
     */
    public static function applyFirst(PlacementDecision $first, array $ze1): void
    {
        if (array_key_exists('conversation_mode', $ze1)) {
            $mode = ConversationMode::tryFrom((string) ($ze1['conversation_mode'] ?? ''));
        } else {
            $mode = ConversationMode::tryFrom((string) ($first->getOriginal('conversation_mode') ?? ''));
        }
        if ($mode === ConversationMode::Correspondence) {
            $first->forceFill(['conversation_mode' => $mode->value, 'conversation_held_on' => null, 'conversation_place' => null]);

            return;
        }
        $first->forceFill(['conversation_mode' => $mode->value ?? ($first->conversation_held_on !== null ? ConversationMode::InPerson->value : null)]);
    }

    /** Korrespondenzweg gewählt: kein Gesprächsdatum nötig. */
    public static function byCorrespondence(?PlacementDecision $first): bool
    {
        return $first?->conversation_mode === ConversationMode::Correspondence->value;
    }
}
