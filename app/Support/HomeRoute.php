<?php

namespace App\Support;

use App\Access\AccountRights;
use App\Models\User;

/**
 * Startziel nach Anmeldung, Testmodus-Wechsel und Wiederherstellungscodes – nach Recht, nicht nach Rollenname (RO1–RO3):
 * Verwaltung Sek → Einschulungen, Schulverwaltung Primarschule (#111) → /primar, sonst die Startseite.
 */
final class HomeRoute
{
    public static function for(?User $user): string
    {
        if ($user === null) {
            return route('start');
        }
        if ($user->isEmergency()) {
            return route('emergency.show');
        }
        if (AccountRights::has($user, 'transition_rounds.read')) {
            return route('verwaltung.runden.index');
        }
        if (AccountRights::has($user, 'primary_deliveries.write')) {
            return route('primar.index');
        }

        return route('start');
    }
}
