<?php

namespace App\Support;

use App\Access\AccountRights;
use App\Access\AuditHoldArea;
use App\Access\RoleModel;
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
        if ($user->isTransitionTeacher()) {
            return route('uebertritt.class');
        }
        if (AccountRights::has($user, 'transition_rounds.read')) {
            return route('verwaltung.runden.index');
        }
        if (AccountRights::has($user, 'primary_deliveries.write')) {
            return route('primar.index');
        }

        if (AuditHoldArea::only($user) && AuditHoldArea::links($user)['audit_holds.open']) {
            return route('eduksx.access.holds');
        }

        // ohne Freigabe in Ident nennt die Seite den Grund (RO28)
        return route(RoleModel::unreleased($user) ? 'ident.required' : 'start');
    }
}
