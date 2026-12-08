<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Gate;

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
        $gate = Gate::forUser($user);
        if ($gate->allows('transition_rounds.read')) {
            return route('verwaltung.runden.index');
        }
        if ($gate->allows('primary_deliveries.write')) {
            return route('primar.index');
        }

        return route('start');
    }
}
