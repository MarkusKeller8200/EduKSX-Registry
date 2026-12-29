<?php

namespace App\Transition\Process;

/**
 * Elterngespräch zum ZE1 (#66, U35, #879): im Gespräch oder ohne, weil die Eltern verzichten ({@see TalkWaiver}). «Korrespondenzweg» gibt
 * es nur noch bei früher erfassten Entscheiden. Nur Stufe 1, Klartext mit CHECK (placement_decisions.conversation_mode). Ohne Gespräch
 * gibt es weder Datum noch Ort noch Anwesenheit.
 */
enum ConversationMode: string
{
    case InPerson = 'in_person';
    case Correspondence = 'correspondence';
    case Waived = 'waived';

    /** @var list<string> */
    public const WITHOUT_TALK = ['correspondence', 'waived'];

    public function label(): string
    {
        return match ($this) {
            self::InPerson => 'Im Gespräch',
            self::Correspondence => 'Auf dem Korrespondenzweg',
            self::Waived => 'Kein Gespräch gewünscht',
        };
    }
}
