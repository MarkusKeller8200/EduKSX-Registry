<?php

namespace App\Transition\Form;

use App\Models\PlacementDecision;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Transition\Parents\ContactProtection;
use App\Transition\Process\ConversationMode;
use App\Transition\Process\TalkDateMails;
use App\Transition\Process\TalkWaiver;
use Illuminate\Validation\Rule;

/**
 * Felder des Prozesses nach VSA im Formular der Klassenlehrperson (#66):
 * - U34 Gespräch voraussichtliche Zuteilung: Datum je Kind (`preliminary_talk_on`, transition_forms)
 * - U103 Geplantes Datum des Standortgesprächs (#744): nur das Datum, ohne Zeit, Ort und Beteiligte; mit Freigabe im
 *   Elternzugang sichtbar. Leer, sobald das Gespräch stattgefunden hat.
 * - U35 Einigung auf dem Korrespondenzweg: `ze1.conversation_mode` statt Gesprächsdatum; beim Korrespondenzweg werden
 *   Gesprächsdatum und Ort nicht gespeichert und nicht verlangt.
 */
final class ProcessFields
{
    /** @return array<string, mixed> Regeln für Uebertritt\StudentController::rules() */
    public static function rules(?TransitionForm $form): array
    {
        $planned = $form?->preliminary_talk_planned_on?->toDateString();

        return [
            'preliminary_talk_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'preliminary_talk_planned_on' => ['bail', 'nullable', 'date_format:Y-m-d', function (string $attribute, mixed $value, \Closure $fail) use ($planned): void {
                // Hat das Gespräch stattgefunden, wird das geplante Datum ohnehin geleert. Ein vergangener Termin bleibt sonst stehen
                if ($value === $planned || filled(request()->input('preliminary_talk_on'))) {
                    return;
                }
                if ($value < now()->toDateString()) {
                    $fail('Bitte ein Datum ab heute eintragen. Hat das Gespräch schon stattgefunden, tragen Sie es unter «Gespräch stattgefunden am» ein.');
                } elseif ($value > now()->addYear()->toDateString()) {
                    $fail('Bitte ein Datum innerhalb eines Jahres eintragen.');
                }
            }],
            'preliminary_talk_shared' => ['nullable', 'boolean'],
            // Platz der Person im Formular (#1080); fehlt das Feld, bleibt die Angabe
            'preliminary_talk_with' => ['sometimes', 'nullable', Rule::in(['1', '2'])],
            'ze1.conversation_mode' => ['nullable', Rule::enum(ConversationMode::class)],
        ];
    }

    /** @param  array<string, mixed>  $data  validierte Angaben des Formulars */
    public static function applyForm(TransitionForm $form, array $data): void
    {
        if (array_key_exists('preliminary_talk_on', $data)) {
            $form->forceFill(['preliminary_talk_on' => $data['preliminary_talk_on'] !== null ? (string) $data['preliminary_talk_on'] : null]);
        }
        if (array_key_exists('preliminary_talk_planned_on', $data)) {
            $form->forceFill(['preliminary_talk_planned_on' => $data['preliminary_talk_planned_on'] !== null ? (string) $data['preliminary_talk_planned_on'] : null]);
        }
        if (array_key_exists('preliminary_talk_shared', $data)) {
            $form->forceFill(['preliminary_talk_shared_at' => (bool) $data['preliminary_talk_shared'] ? ($form->preliminary_talk_shared_at ?? now()) : null]);
        }
        // Zweck erfüllt (#744): das geplante Datum bleibt nicht neben dem durchgeführten stehen
        if ($form->preliminary_talk_on !== null) {
            $form->forceFill(['preliminary_talk_planned_on' => null]);
            TalkDateMails::clear($form);
        }
        if ($form->preliminary_talk_planned_on === null) {
            $form->forceFill(['preliminary_talk_shared_at' => null]);
        } else {
            self::applyPerson($form, $data);
        }
    }

    /**
     * Mit wem das geplante Datum vereinbart ist (#1080). Bei einer einzigen Person mit elterlicher Sorge ist das klar.
     *
     * @param  array<string, mixed>  $data
     */
    private static function applyPerson(TransitionForm $form, array $data): void
    {
        $student = $form->student()->firstOrFail();
        $parents = $student->guardians()->get()->filter(fn (TransitionGuardian $g): bool => $g->parental());
        if (array_key_exists('preliminary_talk_with', $data)) {
            $form->forceFill(['preliminary_talk_guardian_id' => $parents->firstWhere('position', (int) $data['preliminary_talk_with'])?->id]);
        } elseif ($form->preliminary_talk_guardian_id !== null && ! $parents->contains('id', $form->preliminary_talk_guardian_id)) {
            $form->forceFill(['preliminary_talk_guardian_id' => null]);
        }
        // nur bei einem neuen Datum: Fällt die vereinbarte Person weg, rückt niemand nach
        $new = $form->isDirty('preliminary_talk_planned_on');
        if ($new && $form->preliminary_talk_guardian_id === null && $parents->count() === 1) {
            $form->forceFill(['preliminary_talk_guardian_id' => $parents->firstOrFail()->id]);
        }
        $form->forceFill(['preliminary_talk_restricted' => ($form->preliminary_talk_restricted && $form->getOriginal('preliminary_talk_planned_on') !== null) || ContactProtection::applies($student)]);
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
        if ($mode !== null && in_array($mode->value, ConversationMode::WITHOUT_TALK, true)) {
            $first->forceFill(['conversation_mode' => $mode->value, 'conversation_held_on' => null, 'conversation_place' => null]);

            return;
        }
        $first->forceFill(['conversation_mode' => $mode->value ?? ($first->conversation_held_on !== null ? ConversationMode::InPerson->value : null)]);
    }

    /** Früher auf dem Korrespondenzweg oder Verzicht (#879): ohne Gesprächsdatum. */
    public static function withoutTalk(?PlacementDecision $first): bool
    {
        return in_array($first?->conversation_mode, ConversationMode::WITHOUT_TALK, true);
    }

    /**
     * Ohne Gespräch lässt sich nur neu wählen, was die Schulgemeinde zulässt (#879); eine schon gespeicherte Art bleibt bis zum Abschluss.
     *
     * @param  array<string, mixed>  $ze1
     */
    public static function modeProblem(TransitionStudent $student, ?PlacementDecision $first, array $ze1): ?string
    {
        $mode = (string) ($ze1['conversation_mode'] ?? '');
        if ($mode === (string) $first?->conversation_mode) {
            return null;
        }

        return match ($mode) {
            ConversationMode::Correspondence->value => TalkWaiver::CORRESPONDENCE_ENDED,
            ConversationMode::Waived->value => TalkWaiver::allowed($student) ? null : TalkWaiver::NOT_ALLOWED,
            default => null,
        };
    }
}
