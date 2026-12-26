<?php

namespace App\Access;

use App\Access\Ident\IdentAccounts;
use App\Models\User;
use EduKSX\Core\Access\AccessCheck;
use EduKSX\Core\Access\AccessSession;
use EduKSX\Core\Access\AccessState;
use EduKSX\Core\Access\LocalClaim;
use EduKSX\Core\Federation\EmergencyAccess;
use Illuminate\Http\Request;
use Throwable;

/**
 * Zwei Notfallkonten für den Ausfall von EduKSX-Ident (#432 R21, Plan 432 Abschnitt 9; Architektur KONZEPT-ANMELDUNG
 * NK1–NK6, KONZEPT-ROLLEN MX10). Sie gehören keiner Person, sehen nur den Zustand der Anbindung und haben nie Rechte der
 * Schule. Anlegen, Zurücksetzen, Sperren, Entfernen, Protokoll und Meldung macht der Core (#531, `eduksx:notfallkonto`,
 * {@see EmergencyAccess}); hier steht nur, was allein die Registry weiss: das eine Recht und ob die Rolle wirkt.
 */
final class EmergencyAccounts
{
    /** `users.role` und Plattformrolle im Manifest. */
    public const ROLE = 'emergency';

    /** Einziges Recht: Zustand der Anbindung ansehen und Erreichbarkeit prüfen. */
    public const ABILITY = 'ident_connection.read';

    public static function find(int $number): ?User
    {
        return User::query()->where('emergency_no', $number)->first();
    }

    /** Darf die angemeldete Person den Zustand der Anbindung ansehen? Mit Eintrag im Zugriffsprotokoll. */
    public static function allows(Request $request, User $user, ?int $secondFactorAt): bool
    {
        if (! $user->isEmergency() || ! $user->isActive() || ! RoleModel::active()) {
            return false;
        }
        try {
            // eine Sitzung über Ident gehört nie zu einem Notfallkonto; der Core prüft das beim Entscheid nochmals
            return AccessSession::source($request) === AccessState::LOCAL
                && AccessCheck::decidePlatform(LocalClaim::forPlatform($user->id, $secondFactorAt), self::ABILITY)->allowed;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /** Beide bereit, mit zwei Funktionsadressen für die Meldungen? Voraussetzung für die Zuordnung der Schule (#432 R21). */
    public static function ready(): bool
    {
        return RoleModel::active() && EmergencyAccess::contactsReady() && array_filter(array_map(self::problem(...), EmergencyAccess::NUMBERS)) === [];
    }

    /** Warum ist dieses Notfallkonto nicht bereit? Der Core prüft das Konto, hier kommt die wirksame Rolle dazu. */
    public static function problem(int $number): ?string
    {
        $problem = EmergencyAccess::problem(new IdentAccounts, $number);
        if ($problem !== null) {
            return EmergencyAccess::describe($problem);
        }
        $user = self::find($number);

        return $user !== null && self::hasRole($user) ? null : 'ohne wirksame Rolle, bitte zurücksetzen';
    }

    /** @return array{status: 'ok'|'warning', text: string}|null für Administration › System; null ohne neues Rollenmodell */
    public static function check(): ?array
    {
        if (! RoleModel::active()) {
            return null;
        }
        if (! User::query()->whereNotNull('emergency_no')->exists()) {
            return ['status' => 'warning', 'text' => 'Keine eingerichtet. Nötig, bevor EduKSX-Ident die Schule führt.'];
        }
        $texts = [];
        foreach (EmergencyAccess::NUMBERS as $number) {
            $login = self::find($number)?->last_login_on;
            $texts[] = EmergencyAccess::label($number).': '.(self::problem($number) ?? 'bereit').($login !== null ? ', letzte Anmeldung am '.$login->format('d.m.Y') : '').'.';
        }
        // Hinweise des Core, die kein einzelnes Konto betreffen: Funktionsadressen, Protokoll, gescheiterte Meldungen
        $general = array_column(array_filter(EmergencyAccess::health(), fn (array $row): bool => $row[0] !== 'ok' && ! str_starts_with($row[1], 'Notfallkonto ')), 1);

        return ['status' => self::ready() && $general === [] ? 'ok' : 'warning', 'text' => implode(' ', [...$texts, ...$general])];
    }

    /** Der zweite Faktor steht durch die Datenbank fest. */
    private static function hasRole(User $user): bool
    {
        try {
            return RoleModel::active() && in_array(self::ROLE, array_column(LocalClaim::forPlatform($user->id)->entries, 'role'), true);
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }
}
