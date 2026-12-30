<?php

namespace App\Transition\Process;

/**
 * Wer die Akten der Schulpflege überwiesen hat (#829, U155). Verantwortlich ist die Schulleitung der Primarschule (§ 39 Abs. 3 VSV). Feste
 * Auswahl ohne Namen, Klartext mit CHECK (placement_decisions.referral_responsible).
 */
enum ReferralResponsible: string
{
    case PrimaryHead = 'primary_head';
    case OnBehalf = 'on_behalf';

    public function label(): string
    {
        return match ($this) {
            self::PrimaryHead => 'Schulleitung der Primarschule',
            self::OnBehalf => 'Schulverwaltung im Auftrag der Schulleitung',
        };
    }
}
