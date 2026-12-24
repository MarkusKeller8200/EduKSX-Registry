<?php

namespace App\Access\Ident;

use App\Access\AccountErasure;
use App\Access\AccountRights;
use App\Access\EmergencyAccounts;
use App\Models\User;
use App\Support\Organization;
use App\Transition\TransitionReporting;
use EduKSX\Core\Access\AccessState;
use EduKSX\Core\Access\IdentTransitions;
use EduKSX\Core\Access\ManifestRelease;
use EduKSX\Core\Events\IdentAccountEvents;
use EduKSX\Core\Events\IdentAccountStatusClient;
use EduKSX\Core\Events\IdentReconciliation;
use EduKSX\Core\Federation\FederatedSessions;
use EduKSX\Core\Federation\Federation;
use Illuminate\Support\Facades\DB;

/** Zustand der Anbindung an EduKSX-Ident für Administration › System (#430): nur Status und Zahlen, nie Werte. */
final class IdentStatus
{
    /** @return list<array{name: string, status: 'ok'|'warning'|'error', text: string}> */
    public static function checks(): array
    {
        $on = Federation::enabled();
        $links = DB::table(Federation::TABLE)->exists();

        $checks = [
            ['name' => 'Anmeldung', ...self::login($on)],
            ['name' => 'Sperren und Löschungen', ...self::events($on, $links)],
        ];
        if (FederatedSessions::enabled()) {
            $checks[] = ['name' => 'Abmeldung durch EduKSX-Ident', ...self::ok('eingeschaltet; ob Meldungen ankommen, zeigt das Sicherheitsprotokoll')];
        }
        if (config(IdentRoles::SWITCH.'.enabled') === true) {
            $checks[] = ['name' => 'Rollen und zweiter Faktor', ...self::roles()];
        }
        $issuer = config('eduksx.federation.providers.'.IdentLogin::PROVIDER.'.issuer');
        if ($on && DB::table(Federation::TABLE)->where('issuer', '!=', rtrim(trim((string) $issuer), '/'))->exists()) {
            $checks[] = ['name' => 'Verknüpfungen', ...self::error('Es bestehen Verknüpfungen mit einem anderen Aussteller: Für diese Konten wirken Sperren und Löschungen nicht. EDUKSX_IDENT_ISSUER prüfen.')];
        }
        if (($emergency = EmergencyAccounts::check()) !== null) {
            $checks[] = ['name' => 'Notfallkonten', ...$emergency];
        }
        if (IdentNewAccounts::wanted()) {
            $problems = IdentNewAccounts::problems();
            $checks[] = ['name' => 'Neue Konten', ...($problems === [] ? self::ok('eingeschaltet') : self::warning('Eingeschaltet, aber es entstehen keine Konten. Grund: '.implode(' ', $problems)))];
        }
        $only = User::query()->whereNotNull('ident_only_at')->whereNull('disabled_at')->count();
        if ($only > 0) {
            $checks[] = ['name' => 'Konten ohne Passwort', ...(IdentRoles::loginOpen() ? self::ok("Konten: {$only}. Sie melden sich nur über EduKSX-Ident an.")
                : self::error("Konten: {$only}. Sie melden sich nur über EduKSX-Ident an und haben zurzeit keinen Zugang. Einzeln umstellen: registry:ident-konto-umstellen."))];
        }
        $overdue = AccountRights::staffAccounts()->whereNotNull('disabled_at')->get()->filter(AccountErasure::isOverdue(...))->count() + IdentAbsence::overdue();
        if ($overdue > 0) {
            $checks[] = ['name' => 'Gesperrte Konten aus EduKSX-Ident', ...self::warning('Konten: '.$overdue.'. Prüfung überfällig ('.AccountErasure::REVIEW_DAYS.' Tage nach der Sperre, '.AccountErasure::KEPT_MONTHS.' Monate nach «Behalten»); die Schule muss die Löschung prüfen.')];
        }
        $held = IdentHeld::open();
        $deleted = array_keys($held, IdentHeld::DELETE, true);
        $active = $deleted === [] ? 0 : User::query()->whereIn('id', $deleted)->whereNull('disabled_at')->count();
        if ($active > 0) {
            $checks[] = ['name' => 'Gelöscht, hier noch aktiv', ...self::error("Konten: {$active}. In EduKSX-Ident gelöscht, in der Registry aber noch aktiv. Unter Benutzer sperren; ist es das letzte Konto mit Administration, zuerst ein weiteres anlegen.")];
        }
        if (count($deleted) > $active) {
            $checks[] = ['name' => 'Gemeldete Löschungen', ...self::warning('Konten: '.(count($deleted) - $active).'. In EduKSX-Ident gelöscht, in der Registry gesperrt und nicht gelöscht. Unter Benutzer sind sie bezeichnet; dort entscheidet die Schule, ob ein Konto gelöscht oder behalten wird (löschen frühestens '.AccountErasure::days().' Tage nach der Sperre).')];
        }
        if (in_array(IdentHeld::LOCK, $held, true)) {
            $checks[] = ['name' => 'Zurückgehaltene Sperren', ...self::error('EduKSX-Ident hat das letzte Konto mit Administration als gesperrt gemeldet, hier blieb es aktiv. Ein weiteres Konto mit Administration anlegen und dieses unter Benutzer sperren; danach lässt es sich bei Bedarf wieder entsperren.')];
        }

        if (($reconciliation = self::reconciliation()) !== null) {
            $checks[] = ['name' => 'Bestandsabgleich', ...$reconciliation];
        }
        if (($transitions = self::transitions()) !== null) {
            $checks[] = ['name' => 'Meldung der Übertritte', ...$transitions];
        }

        return $checks;
    }

    /**
     * Nur Anmeldung und Rollen, ohne Angaben zu Konten: für die Seite der Notfallkonten (#432 R21).
     *
     * @return list<array{name: string, status: 'ok'|'warning'|'error', text: string}>
     */
    public static function connection(): array
    {
        $checks = [['name' => 'Anmeldung mit EduKSX-Ident', ...self::login(Federation::enabled())]];
        if (config(IdentRoles::SWITCH.'.enabled') === true) {
            $checks[] = ['name' => 'Rollen und zweiter Faktor', ...self::roles()];
        }

        return $checks;
    }

    /** @return array{status: 'ok'|'warning'|'error', text: string} */
    private static function login(bool $on): array
    {
        if (config(IdentConnection::INVALID) === true) {
            return self::error('Ungültig eingerichtet und darum ausgeschaltet: Aussteller (https-Adresse) und Client-ID prüfen.');
        }
        if (! $on) {
            return count(Organization::tenants()) > 1 ? self::ok('ausgeschaltet; mit mehreren Schulen in einer Datenbank nicht möglich') : self::ok('ausgeschaltet');
        }
        if (! IdentLogin::hasSecret()) {
            return self::warning('Es fehlt: EDUKSX_FEDERATION_IDENT_SECRET.');
        }

        return IdentAccountEvents::misconfiguration() === null
            ? self::ok('eingeschaltet')
            : self::error('Ungültig eingerichtet: Aussteller (https-Adresse) und Client-ID prüfen.');
    }

    /** @return array{status: 'ok'|'warning'|'error', text: string} */
    private static function roles(): array
    {
        $problems = IdentRoles::problems();
        if ($problems !== []) {
            // ohne Wirkung heisst: Verknüpfte Konten haben keine Rechte, andere ihre lokalen (Auflage 1384)
            return self::error('Eingeschaltet, aber ohne Wirkung; verknüpfte Konten haben keine Rechte. Grund: '.implode(' ', $problems));
        }
        $since = IdentTransitions::ledSince(Organization::id());
        if ($since === null) {
            return self::warning('Eingeschaltet. Anmelden über EduKSX-Ident geht erst, wenn der Betrieb die Schule zuordnet. '
                .(IdentHandover::confirmation() === null ? 'Die Bestätigung des Organisations-Admins fehlt.' : 'Die Bestätigung des Organisations-Admins liegt vor.'));
        }
        if (AccessState::isStale(Organization::id(), AccessState::IDENT)) {
            return self::error('Der Sperrstand aus EduKSX-Ident ist veraltet: Rechte auf besonders geschützte Daten sind bis zum nächsten Abgleich verweigert.');
        }
        $released = AccessState::released(Organization::id());
        if ($released === null) {
            return self::error('Kein freigegebener Stand der Rechte aus EduKSX-Ident: Weder Rollen von dort noch die übrigen lokalen Funktionen geben Rechte. Die Schule gibt die Rechte der Registry in EduKSX-Ident frei; danach folgt der nächste Abgleich.');
        }
        // Rechte der Plattform gibt nicht die Schule frei; Ident nennt sie in ihrem Stand nicht
        $manifest = (array) config('eduksx.access');
        $own = fn (string $ability): bool => ($manifest['abilities'][$ability]['context'] ?? null) !== 'platform';
        $pending = 0;
        foreach (ManifestRelease::pending($manifest, $released) as $role => $abilities) {
            $pending += str_starts_with($role, '@') ? 0 : count(array_filter($abilities, $own));
        }
        if ($pending > 0) {
            return self::warning("In EduKSX-Ident noch nicht freigegeben und darum ohne Wirkung: {$pending} ".($pending === 1 ? 'Recht einer Rolle' : 'Rechte von Rollen').'. Die Schule gibt sie dort frei.');
        }

        return self::ok('eingeschaltet; EduKSX-Ident führt die Schule seit '.$since->setTimezone('Europe/Zurich')->format('d.m.Y'));
    }

    /**
     * Letzter Abgleich und ruhende Konten (#431). Die Texte des Core sprechen vom Betrieb; hier stehen nur die Fälle, in denen
     * die Schule oder der Betrieb etwas tun muss.
     *
     * @return array{status: 'ok'|'warning'|'error', text: string}|null
     */
    private static function reconciliation(): ?array
    {
        if (! IdentAccountEvents::enabled() && ! IdentReconciliation::enabled()) {
            return null;
        }
        if (! IdentReconciliation::enabled()) {
            return self::warning('Ausgeschaltet: Verpasste Löschungen und Entzüge aus EduKSX-Ident werden nicht nachgeholt (EDUKSX_IDENT_RECONCILIATION).'.(IdentAbsence::open() === [] ? '' : ' Weiter ruhende Konten: '.count(IdentAbsence::open()).'.'));
        }
        if (IdentReconciliation::misconfiguration() !== null || IdentAccountStatusClient::tokenSource() !== 'own') {
            return self::error('Unvollständig eingerichtet: Adresse und eigenes Token prüfen (EDUKSX_IDENT_URL, EDUKSX_IDENT_RECONCILIATION_TOKEN).');
        }
        if (IdentReconciliation::restorePending()) {
            return self::error('Nach dem Zurückspielen einer Sicherung steht der erste Abgleich noch aus. Bis dahin ist die Anmeldung über EduKSX-Ident gesperrt.');
        }
        if (! IdentRoles::leads()) {
            return self::ok('eingerichtet; fragt nach, sobald EduKSX-Ident die Schule führt');
        }
        $last = IdentReconciliation::lastSuccess();
        if ($last === null) {
            return self::warning('Noch kein erfolgreicher Lauf.');
        }
        $paused = count(IdentAbsence::open());
        $text = 'Letzter erfolgreicher Lauf: '.$last->setTimezone('Europe/Zurich')->format('d.m.Y H:i').'. Ruhende Konten: '.$paused.'.';
        if ($last->lessThan(now()->subDays(IdentReconciliation::ESCALATE_DAYS))) {
            return self::error($text.' Seit mehr als '.IdentReconciliation::ESCALATE_DAYS.' Tagen gelang keiner; bitte dem Betrieb melden.');
        }
        if (IdentReconciliation::holds() !== []) {
            return self::warning($text.' Ungewöhnlich viele Abweichungen: Weitere Schritte sind angehalten, bis der Betrieb sie mit der Schule geklärt hat.');
        }
        if ($last->lessThan(now()->subDays(IdentReconciliation::WARN_DAYS))) {
            return self::warning($text.' Seit mehr als '.IdentReconciliation::WARN_DAYS.' Tagen gelang keiner.');
        }

        return self::ok($text);
    }

    /**
     * Meldung der Übertritte (#510, UT8): ausstehende Abschlüsse zählen auch bei ausgeschaltetem Schalter. Nur Zahlen, keine Einschulung.
     *
     * @return array{status: 'ok'|'warning'|'error', text: string}|null
     */
    private static function transitions(): ?array
    {
        ['pending' => $pending, 'overdue' => $overdue] = TransitionReporting::counts();
        if (! TransitionReporting::wanted() && $pending === 0) {
            return null;
        }
        $problems = TransitionReporting::wanted() ? TransitionReporting::problems() : [];
        $texts = $problems === [] ? [] : ['Eingeschaltet, aber ohne Wirkung: Neue Übertritte werden nicht gemeldet. Grund: '.implode(' ', $problems)];
        if ($pending > 0) {
            $texts[] = "Abschluss in EduKSX-Ident steht noch aus: {$pending}. In der Registry sind die bisherigen Zugänge schon beendet.";
        }
        if ($overdue > 0) {
            $texts[] = 'Davon seit mindestens '.TransitionReporting::OVERDUE_DAYS." Tagen: {$overdue}. Bitte dem Betrieb melden.";
        }

        return match (true) {
            $overdue > 0 => self::error(implode(' ', $texts)),
            $texts !== [] => self::warning(implode(' ', $texts)),
            default => self::ok('eingeschaltet'),
        };
    }

    /** @return array{status: 'ok'|'warning'|'error', text: string} */
    private static function events(bool $on, bool $links): array
    {
        if (! $on) {
            return $links
                ? self::error('Es bestehen Verknüpfungen, aber die Anbindung ist ausgeschaltet: Sperren und Löschungen werden abgewiesen.')
                : self::ok('ausgeschaltet');
        }

        return config('eduksx.events.keys', []) !== [] && config('eduksx.events.sources', []) !== []
            ? self::ok('eingeschaltet')
            : self::warning('Kommen nicht an: EDUKSX_EVENTS_KEYS und EDUKSX_EVENTS_SOURCES setzen.');
    }

    /** @return array{status: 'ok', text: string} */
    private static function ok(string $text): array
    {
        return ['status' => 'ok', 'text' => $text];
    }

    /** @return array{status: 'warning', text: string} */
    private static function warning(string $text): array
    {
        return ['status' => 'warning', 'text' => $text];
    }

    /** @return array{status: 'error', text: string} */
    private static function error(string $text): array
    {
        return ['status' => 'error', 'text' => $text];
    }
}
