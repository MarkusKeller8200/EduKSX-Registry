<?php

namespace App\Transition\Process;

/**
 * Elterngespräch zum ZE1 (#66, U35): im Gespräch oder Einigung auf dem Korrespondenzweg. Nur Stufe 1, Klartext mit
 * CHECK (placement_decisions.conversation_mode). Beim Korrespondenzweg gibt es kein Gesprächsdatum und keinen Ort.
 */
enum ConversationMode: string
{
    case InPerson = 'in_person';
    case Correspondence = 'correspondence';

    public function label(): string
    {
        return match ($this) {
            self::InPerson => 'Im Gespräch',
            self::Correspondence => 'Auf dem Korrespondenzweg',
        };
    }
}
