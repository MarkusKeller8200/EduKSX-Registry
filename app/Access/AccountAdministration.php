<?php

namespace App\Access;

use App\Access\Ident\IdentHeld;
use App\Access\Ident\IdentLinks;
use App\Access\Ident\IdentReplacement;
use App\Access\Ident\IdentReturn;
use App\Access\Ident\IdentRoles;
use App\Auth\TwoFactor;
use App\Mail\AccountConfirmationMail;
use App\Mail\AccountInvitationMail;
use App\Mail\AccountNoticeMail;
use App\Mail\RoleRequestMail;
use App\Models\PrimaryOfficeProfile;
use App\Models\SendingMunicipality;
use App\Models\User;
use App\Support\RegistrySettings;
use App\Testing\TestMode;
use App\Transition\Access\LeadAccounts;
use App\Transition\Access\TeacherEmailDomains;
use EduKSX\Core\Accounts\AccountManagement;
use EduKSX\Core\Accounts\AccountRights as CoreAccountRights;
use EduKSX\Core\Accounts\FactorReset;
use EduKSX\Core\Accounts\RequestCheck;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Konten der Verwaltung über die Administration (#43, KONZEPT-ADMIN AD6–AD8, Auflagen 84, 85; befristete Ausnahme W6
 * bis Ident). Regeln:
 * - nie die eigene Rolle ändern, sich nicht selbst sperren, eigene E-Mail und eigenen zweiten Faktor nicht hier;
 * - Administration und sensible Rollen (User::ESCALATING_ROLES) nur über den Vier-Augen-Antrag (RoleRequests), nie
 *   direkt; herabstufen ist direkt erlaubt, danach bleibt das Konto registry.accounts.downgrade_protection_hours
 *   geschützt, und beim Entzug einer sensiblen Rolle erhält die Schulleitung eine Mitteilung;
 * - das letzte aktive Konto mit Administration wird weder gesperrt noch herabgestuft;
 * - geschützte Konten: keine Änderung der E-Mail, kein Zurücksetzen des Passworts – nur per Befehl
 *   registry:konto-anlegen; den zweiten Faktor setzen zwei Personen zurück, bei der Verwaltung nur der Server ({@see AccountRank}, #532);
 * - E-Mail-Adressen nur aus den erlaubten Domains (Administration › Einstellungen «Erlaubte Domains der Schule», #320; leer = alle);
 * - eine geänderte E-Mail-Adresse muss die Person bestätigen, vorher ist das Konto zu (#593);
 * - Adresse nur bei eingerichtetem zweitem Faktor ändern, und diesen danach EMAIL_CHANGE_DAYS Tage nicht und später nur zu zweit
 *   zurücksetzen ({@see RegistryAccounts::resetNeedsTwo()}, #606);
 * - nach E-Mail-Änderung und 2FA-Reset: Mail an die bisherige Adresse, alle Sitzungen der Person beenden;
 * - wird die Person gesperrt oder verliert sie users.manage, verfallen ihre offenen Anträge;
 * - Sicherheitsprotokoll nur mit IDs und Rollennamen.
 */
final class AccountAdministration
{
    /** So lange nach einer Adressänderung bleibt der zweite Faktor (#593, Auflage 1643). */
    public const EMAIL_CHANGE_DAYS = 7;

    /** Sperren und Entsperrungen je handelnder Person innert 24 Stunden */
    private const LOCKS_PER_DAY = 50;

    private const NOT_HERE = 'Neue Konten entstehen hier nicht mehr: Die Schule führt Personen und Funktionen in EduKSX-Ident.';

    /** {@see IdentReturn} */
    public const RETURN_BY_LOGIN = 'Dieses Konto ist gesperrt, weil die Funktion in EduKSX-Ident weggefallen ist oder das Konto lange nicht benutzt wurde. Es öffnet sich nur, wenn sich die Person mit einer gültigen Funktion über EduKSX-Ident anmeldet oder EduKSX-Ident eine weggefallene Funktion wieder meldet.';

    public const AFTER_RESET = 'Sie haben den zweiten Faktor dieses Kontos vor Kurzem zurückgesetzt. Adresse und Passwort ändert so lange eine andere Person.';

    /** ZF9: nie von Hand */
    public const LOCKED_BY_IDENT = 'EduKSX-Ident hat dieses Konto gesperrt. Von Hand lässt es sich hier nicht öffnen: Sobald die Sperre dort aufgehoben ist, öffnet es sich mit der nächsten Anmeldung der Person über EduKSX-Ident.';

    /** VK4 a, #477 */
    public const REPLACED = 'Die Person hat ein neues Konto erhalten; dieses öffnet niemand mehr. Bitte unter «Löschen» entscheiden.';

    /** {@see IdentReturn::exhausted()} */
    public const NO_REOPENING = 'Dieses Konto wurde nach langer Nichtbenutzung schon ein letztes Mal geöffnet, und die Person hat sich nicht rechtzeitig angemeldet. Von Hand lässt es sich nicht mehr öffnen, ausser einmal nach Prüfung durch zwei Personen, wenn die Verknüpfung fehlte oder die Schule das Konto gesperrt hatte. Sonst bitte unter «Löschen» entscheiden. Die fehlende Anmeldung allein ist kein Grund für die Löschung.';

    /**
     * Neues Konto mit Einladungslink (kein Passwort im Klartext). Administration und sensible Rollen nur über einen Antrag.
     *
     * @param  string|null  $initialPassword  direkt anlegen (#593): Startpasswort statt Einladung; aktiv erst nach der Bestätigung der Adresse
     */
    public function create(User $actor, string $name, string $email, string $role, #[\SensitiveParameter] ?string $initialPassword = null): User
    {
        if (IdentRoles::leads()) {
            $this->deny('email', self::NOT_HERE);
        }
        if (RoleModel::active()) {
            $role = 'reader';   // ohne Wirkung: Rechte gibt nur eine Zuweisung (#322 M20)
        }
        if (in_array($role, User::ESCALATING_ROLES, true)) {
            $this->deny('role', 'Diese Rolle wird nach dem Anlegen über einen Antrag mit zweiter Bestätigung vergeben.');
        }
        if (! in_array($role, User::STAFF_ROLES, true)) {
            $this->deny('role', 'Konten der Schulverwaltung einer Primarschulgemeinde entstehen über die Einladung unter «Schulgemeinde».');
        }
        $email = Str::lower(trim($email));
        $this->denyForeignDomain($email);
        $this->denyTestMode($actor, null, 'create', $email);
        $user = new User;
        $user->forceFill([
            'name' => $name,
            'email' => $email,
            'password' => $initialPassword ?? self::unusablePassword(),
            'email_unconfirmed_since' => $initialPassword !== null ? now() : null,
            'role' => $role,
            'created_by_id' => $actor->id,
        ])->save();
        AccountLog::log('account.created', $user->organization_id, self::actor($actor), ['user_id' => $user->id, 'role' => $role] + ($initialPassword !== null ? ['via' => 'direct'] : []));
        if ($initialPassword !== null) {
            $this->sendConfirmation($user);
        } else {
            $this->sendInvitation($user);
        }

        return $user;
    }

    /**
     * Konto der Schulverwaltung einer Primarschulgemeinde (#111, Entscheid Markus 2026-12-08, Auflage 253): nur über
     * die Einladung der Sek. Adresse nur in der Domain (oder einer Subdomain) der Funktionsadresse der Gemeinde, nie bei
     * einer Freemail-Domain. Besteht ein aktives Konto derselben Gemeinde mit dieser Adresse, wird es verwendet; ein
     * Konto einer anderen Gemeinde oder der Sek mit dieser Adresse wird abgelehnt. Gibt das Konto zurück und ob es neu
     * ist; die Einladungsmail versendet der Aufrufer (MunicipalityDeliveries), damit sie den Lieferauftrag nennt.
     *
     * @return array{0: User, 1: bool, 2: User|null} Konto, neu angelegt, ersetztes Konto: zuletzt {@see eraseReplaced()} aufrufen
     */
    public function primaryOffice(User $actor, SendingMunicipality $municipality, string $name, string $email): array
    {
        $email = $this->primaryOfficeEmail($actor, $municipality, $email);
        $existing = User::query()->whereRaw('lower(email) = ?', [$email])->first();
        if ($existing instanceof User) {
            if (! $existing->isPrimaryOffice() || $existing->sending_municipality_id !== $municipality->id) {
                $this->deny('email', 'Diese Adresse gehört zu einem anderen Konto. Bitte eine andere Adresse verwenden.');
            }
            if (PrimaryStaff::isPending($existing)) {
                $this->deny('email', 'Diese Person wartet auf Bestätigung. Bitte zuerst in der Liste der Schulgemeinde bestätigen.');
            }
            if ($existing->primary_access_paused_at !== null) {
                // ausgesetzter Zugang der Schulgemeinde (1630): Die nächste Person erhält ein neues Konto mit derselben Adresse. So gehen
                // weder Rechte noch Protokoll noch Verweise («geliefert durch», «eingeladen») auf sie über (#616)
                if (IdentRoles::leads()) {
                    $this->deny('email', self::NOT_HERE);   // MX19
                }
                IdentReplacement::releaseAddress($existing->id, $email);

                return [$this->newPrimaryOffice($actor, $municipality, $name, $email, 'delivery_invitation'), true, $existing];
            }
            if (! $existing->isActive()) {
                $this->deny('email', 'Das Konto mit dieser Adresse ist gesperrt. Es lässt sich in der Administration entsperren.');
            }
            // für einen neuen Übertritt eingeladen: Eine Ankündigung zum bisherigen gilt nicht mehr
            $existing->forceFill(['primary_access_ends_on' => null, 'primary_access_end' => null])->save();

            return [$existing, false, null];
        }

        return [$this->newPrimaryOffice($actor, $municipality, $name, $email, 'delivery_invitation'), true, null];
    }

    /**
     * Ersetztes Konto der Schulgemeinde löschen, als letzter Schritt der Transaktion: Den Eintrag im Löschregister nimmt ein Zurückrollen
     * nicht zurück ({@see AccountDeletion}). Ist die Bearbeitung eingeschränkt (#506), bleibt es ausgesetzt und ohne Adresse stehen, bis
     * der tägliche Lauf es löscht ({@see PrimaryAccountCategory}).
     */
    public function eraseReplaced(User $actor, User $replaced): void
    {
        AccountDeletion::delete($replaced, 'primary_staff.replaced', ['via' => 'delivery_invitation'], self::actor($actor));
    }

    /**
     * Konto der Schulverwaltung einer Primarschulgemeinde direkt anlegen (#593), auch ohne Lieferauftrag: gleiche Regeln
     * zu Adresse und Admin wie bei der Einladung, aber nie für eine schon bekannte Adresse (Auflage 1642).
     */
    public function createPrimaryOffice(User $actor, SendingMunicipality $municipality, string $name, string $email, #[\SensitiveParameter] string $initialPassword): User
    {
        $email = $this->primaryOfficeEmail($actor, $municipality, $email);
        if (User::query()->whereRaw('lower(email) = ?', [$email])->whereNotNull('primary_access_paused_at')->exists()) {
            $this->deny('email', 'Der Zugang mit dieser Adresse ist ausgesetzt. Die Einladung zum Lieferauftrag legt ein neues Konto an.');
        }
        if (User::query()->whereRaw('lower(email) = ?', [$email])->exists()) {
            $this->deny('email', 'Für diese E-Mail-Adresse besteht schon ein Konto.');
        }
        $user = DB::transaction(fn (): User => $this->newPrimaryOffice($actor, $municipality, $name, $email, 'direct', $initialPassword));
        $this->sendConfirmation($user);

        return $user;
    }

    /** Geprüfte Adresse für ein Konto der Gemeinde. */
    private function primaryOfficeEmail(User $actor, SendingMunicipality $municipality, string $email): string
    {
        $email = Str::lower(trim($email));
        $this->denyTestMode($actor, null, 'create', $email);
        if ($municipality->archived_at !== null) {
            $this->deny('email', 'Die Schulgemeinde ist archiviert.');
        }
        if (self::primaryDomain($municipality) === null) {
            $this->deny('email', 'Bitte zuerst die Domain der Schulgemeinde (keine Freemail-Domain) unter «Vorbereitung und Planung» › Schulgemeinde eintragen.');
        }
        if (! self::isAllowedPrimaryEmail($municipality, $email)) {
            $this->deny('email', 'Bitte eine Adresse der Schule bzw. Schulgemeinde verwenden (Domain der Schulgemeinde, keine private Adresse).');
        }

        return $email;
    }

    private function newPrimaryOffice(User $actor, SendingMunicipality $municipality, string $name, string $email, string $via, #[\SensitiveParameter] ?string $initialPassword = null): User
    {
        if (IdentRoles::leads()) {
            $this->deny('email', self::NOT_HERE);   // MX19: keine Ausnahme für Primar-Konten
        }
        // erste Person ohne aktiven Admin der Gemeinde wird Admin (#159 Teil A); die Sek lädt ein, also bestätigt
        $role = PrimaryStaff::hasActiveAdmin($municipality) ? User::PRIMARY_OFFICE : User::PRIMARY_OFFICE_ADMIN;
        $user = new User;
        $user->forceFill([
            'name' => $name,
            'email' => $email,
            'password' => $initialPassword ?? self::unusablePassword(),
            'email_unconfirmed_since' => $initialPassword !== null ? now() : null,
            'role' => $role,
            'sending_municipality_id' => $municipality->id,
            'created_by_id' => $actor->id,
        ])->save();
        $profile = new PrimaryOfficeProfile;
        $profile->forceFill([
            'user_id' => $user->id,
            'requested_by_id' => $actor->id,
            'confirmed_at' => now(),
            'confirmed_by_id' => $actor->id,
        ])->save();
        AccountLog::log('account.created', $user->organization_id, self::actor($actor), [
            'user_id' => $user->id, 'role' => $role, 'municipality_id' => $municipality->id, 'via' => $via,
        ]);

        return $user;
    }

    /** Freemail-Domains: nie Funktionsadresse einer Gemeinde und nie Adresse einer Primar-Verwaltung (Auflagen 170, 253). */
    public const FREEMAIL_DOMAINS = [
        'gmail.com', 'googlemail.com', 'outlook.com', 'hotmail.com', 'hotmail.ch', 'live.com', 'msn.com', 'yahoo.com',
        'yahoo.de', 'icloud.com', 'me.com', 'gmx.ch', 'gmx.net', 'gmx.de', 'web.de', 'bluewin.ch', 'hispeed.ch',
        'sunrise.ch', 'proton.me', 'protonmail.com', 'protonmail.ch', 'yahoo.ch', 'outlook.de', 'outlook.ch', 'gmx.at',
        't-online.de', 'bluemail.ch', 'swissonline.ch', 'aol.com', 'mail.ch',
    ];

    /** Adresse in der Domain (oder Subdomain) der Funktionsadresse der Gemeinde; ohne Funktionsadresse nie. */
    public static function isAllowedPrimaryEmail(SendingMunicipality $municipality, string $email): bool
    {
        $allowed = self::primaryDomain($municipality);
        $domain = TeacherEmailDomains::domain($email);
        if ($allowed === null || $domain === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }

        return $domain === $allowed || str_ends_with($domain, '.'.$allowed);
    }

    /**
     * Domain für Konten der Gemeinde: das Feld «Domain» (#158), sonst wie bisher die Domain der Funktionsadresse; nie
     * eine Freemail-Domain.
     */
    public static function primaryDomain(SendingMunicipality $municipality): ?string
    {
        $domain = $municipality->domain !== null && $municipality->domain !== ''
            ? strtolower($municipality->domain)
            : ($municipality->contact_email !== null ? TeacherEmailDomains::domain($municipality->contact_email) : '');
        if ($domain === '' || in_array($domain, self::FREEMAIL_DOMAINS, true)) {
            return null;
        }

        return $domain;
    }

    /**
     * Einladung erneut senden: nur solange sich die Person noch nie angemeldet hat, nicht bei geschützten Konten.
     *
     * @param  RequestCheck|null  $check  wie die Anfrage geprüft wurde ({@see requestChecked()})
     */
    public function resendInvitation(Request $request, User $target, ?RequestCheck $check = null): void
    {
        $actor = self::acting($request);
        $this->denyTestMode($actor, $target, 'invitation');
        $this->denySelf($actor, $target);
        $this->denyIdentOnly($target, 'invitation');
        $this->denyProtected($target, 'Bei diesem Konto kann die Administration kein Passwort zurücksetzen.');
        if (PrimaryStaff::isPending($target)) {
            $this->deny('invitation', 'Die Person wartet auf Bestätigung durch die Schulverwaltung Sek (Schulgemeinde).');
        }
        $this->denyAfterReset($actor, $target, 'invitation');
        if ($target->last_login_on !== null) {
            $this->deny('invitation', 'Die Person hat sich schon angemeldet; die Einladung lässt sich nicht erneut senden.');
        }
        $this->requestChecked($request, $target, $check);
        // ersetzt ein Startpasswort: Der Link belegt die Adresse ebenso
        $target->forceFill(['password' => self::unusablePassword(), 'email_unconfirmed_since' => null])->save();
        AccountLog::log('password.reset', $target->organization_id, self::actor($actor), ['user_id' => $target->id, 'via' => 'invitation']);
        $this->sendInvitation($target);
    }

    /** Link zum Bestätigen der Adresse erneut senden (#593), auch nach dem Entsperren; ein Startpasswort bleibt. */
    public function resendConfirmation(User $actor, User $target): void
    {
        $this->denyTestMode($actor, $target, 'invitation');
        $this->denySelf($actor, $target);
        $this->denyProtected($target, 'Bei diesem Konto sendet die Administration keinen Link.');
        if (! $target->isUnconfirmed()) {
            $this->deny('invitation', 'Die E-Mail-Adresse dieses Kontos ist schon bestätigt.');
        }
        if (! $target->isActive()) {
            $this->deny('invitation', 'Das Konto ist gesperrt.');
        }
        AccountLog::log('account.confirmation_sent', $target->organization_id, self::actor($actor), ['user_id' => $target->id]);
        $this->sendConfirmation($target);
    }

    /** Vor einer Einladung mit Passwort-Link: Das Startpasswort gilt nicht mehr, der Link belegt die Adresse (#593). */
    public static function replaceInitialPassword(User $user): void
    {
        if ($user->isUnconfirmed() && $user->last_login_on === null) {
            $user->forceFill(['password' => self::unusablePassword(), 'email_unconfirmed_since' => null])->save();
        }
    }

    /**
     * Name und E-Mail. E-Mail nicht bei geschützten Konten und nicht beim eigenen Konto.
     *
     * @param  RequestCheck|null  $check  wie die Anfrage zu einer neuen Adresse geprüft wurde ({@see requestChecked()})
     */
    public function update(Request $request, User $target, string $name, string $email, ?RequestCheck $check = null): void
    {
        $actor = self::acting($request);
        $email = Str::lower(trim($email));
        $previous = $target->email;
        $this->denyTestMode($actor, $target, $email !== $previous ? 'email' : 'change', $email);
        if ($email !== $previous) {
            if ($actor->is($target)) {
                $this->deny('email', 'Die eigene E-Mail-Adresse ändert eine andere Person der Administration.');
            }
            $this->denyIdentOnly($target, 'email');
            if (IdentReturn::lockedByIdent($target)) {
                $this->deny('email', self::LOCKED_BY_IDENT);   // eine neue Adresse löste die Verknüpfung, die es dafür braucht
            }
            $this->denyProtected($target, 'Bei diesem Konto ändert die Administration die E-Mail-Adresse nicht.', 'email');
            $this->denyAfterReset($actor, $target, 'email');
            if ($target->isPrimaryOffice()) {
                // Primar-Verwaltung (#111, Auflage 253): nur Adressen der eigenen Gemeinde
                if ($target->municipality === null || ! self::isAllowedPrimaryEmail($target->municipality, $email)) {
                    $this->deny('email', 'Bitte eine Adresse in der Domain der Funktionsadresse der Schulgemeinde verwenden.');
                }
            } else {
                $this->denyForeignDomain($email);
            }
            $this->requestChecked($request, $target, $check);
        }
        // das Speichern löst auch die Verknüpfung mit Ident: alles oder nichts (EduKSX-Architektur VK14)
        // Die neue Adresse muss bestätigt werden (#593, Auflage 1643): Bis dahin ist das Konto zu und das bisherige Passwort ungültig.
        // Ein Startpasswort bleibt, sein Konto ist ohnehin noch nicht bestätigt; eine offene Einladung geht neu an die neue Adresse
        [$initial, $notice] = DB::transaction(function () use ($actor, $target, $name, $email, $previous): array {
            // gesperrt neu lesen: Die Person kann gleichzeitig bestätigen
            $target->setRawAttributes(User::query()->lockForUpdate()->findOrFail($target->id)->getAttributes(), true);
            if ($target->email !== $previous) {
                $this->deny('email', 'Die E-Mail-Adresse hat sich inzwischen geändert. Bitte die Seite neu laden.');
            }
            $used = $target->last_login_on !== null;
            $initial = $target->isUnconfirmed() && ! $used;
            if ($email !== $previous && $used && ! $target->hasTwoFactor()) {
                // sonst genügte der Link an die neue Adresse für das ganze Konto (Auflage 1643)
                $this->deny('email', 'Die Person hat keinen zweiten Faktor eingerichtet. Sie meldet sich zuerst mit der bisherigen Adresse an und richtet ihn ein.');
            }
            // sonst hat niemand die alte Adresse bestätigt (z. B. Tippfehler): keine Mitteilung dorthin (Auflage 1647)
            $notice = $target->noticeEmail();
            $target->forceFill(['name' => $name, 'email' => $email] + ($email === $previous || $initial ? [] : [
                'password' => self::unusablePassword(),
                'email_unconfirmed_since' => $used ? now() : null,
                'confirmed_email' => $used ? $notice : null,
                'email_changed_at' => $used ? now() : null,
            ]))->save();
            if ($email !== $previous) {
                $this->endSessions($target);
                AccountLog::log('account.email_changed', $target->organization_id, self::actor($actor), ['user_id' => $target->id]);
            }

            return [$initial, $notice];
        });
        if ($email === $previous) {
            return;
        }
        if ($target->isActive() && ! PrimaryStaff::isPending($target)) {
            $target->last_login_on === null && ! $initial ? $this->sendInvitation($target) : $this->sendConfirmation($target);
        }
        if ($notice !== null) {
            Mail::to($notice)->queue(new AccountNoticeMail('email_changed', $target->name));
        }
    }

    /**
     * Rolle direkt ändern – nie zu Administration oder einer sensiblen Rolle, nie die eigene. Herabstufen eines
     * geschützten Kontos ist erlaubt; danach Schutzfrist und beim Entzug einer sensiblen Rolle Mitteilung an die
     * Schulleitung.
     */
    public function changeRole(User $actor, User $target, string $role): void
    {
        if (RoleModel::active()) {
            $this->deny('role', RoleModel::moved($target));
        }
        $this->denyTestMode($actor, $target, 'change');
        $this->denySelf($actor, $target, 'role', 'Die eigene Rolle ändert eine andere Person der Administration.');
        if (in_array($role, User::ESCALATING_ROLES, true)) {
            $this->deny('role', 'Diese Rolle wird über einen Antrag mit zweiter Bestätigung vergeben.');
        }
        if ($target->isUnconfirmed()) {
            $this->deny('role', RoleRequests::UNCONFIRMED);
        }
        // Primar-Verwaltung (#111, Auflage 253): weder hin noch weg – an eine Gemeinde gebunden, nur über die Einladung
        if (in_array($role, User::PRIMARY_OFFICE_ROLES, true) || $target->isPrimaryOffice()) {
            $this->deny('role', 'Die Rolle der Schulverwaltung einer Primarschulgemeinde ändert sich nicht; das Konto entsteht über die Einladung unter «Schulgemeinde».');
        }
        // Super-Testperson (Auflage 412): Rolle fest, weder hin noch weg; zurücksetzen nur über den Testmodus
        if ($role === User::TEST_ALL || $target->role === User::TEST_ALL) {
            $this->deny('role', 'Testmodus: Die Testperson «Alle Rollen» behält ihre Rolle.');
        }
        $previous = $target->role;
        if ($previous === $role && ! RoleModel::dormant($target)) {
            return;
        }
        $changes = ['role' => $role, 'role_changed_at' => now()];
        if (in_array($previous, User::ESCALATING_ROLES, true)) {
            $changes['protected_until'] = now()->addHours(max(1, (int) config('registry.accounts.downgrade_protection_hours', 24)));
        }
        // nur Prüfung und Änderung unter Sperre; Anträge, Protokoll und Mails folgen danach
        DB::transaction(function () use ($target, $previous, $changes): void {
            if ($previous === 'admin') {
                $this->denyLastAdmin($target, 'role', 'Das letzte aktive Konto mit Administration lässt sich nicht herabstufen.');
            }
            // gleichzeitig bestätigter Rollenantrag: nicht mit der alten Rolle weiterrechnen (#436, Auflage 1340)
            if (User::query()->whereKey($target->id)->lockForUpdate()->value('role') !== $previous) {
                $this->deny('role', 'Die Rolle hat sich inzwischen geändert. Bitte die Seite neu laden.');
            }
            $target->forceFill($changes)->save();
        });
        RoleRequests::expireOpenFor($target);
        if ($previous === 'admin') {
            RoleRequests::expireRequestedBy($target);
        }
        AccountLog::log('roles.changed', $target->organization_id, self::actor($actor), ['user_id' => $target->id, 'from' => $previous, 'to' => $role]);
        Mail::to($target->email)->queue(new AccountNoticeMail('role_changed', $target->name, User::ROLE_LABELS[$role] ?? $role));
        $schoolHead = RoleRequests::schoolHeadAddress();
        if (in_array($previous, User::SENSITIVE_ROLES, true) && $schoolHead !== null && $schoolHead !== $target->email) {
            Mail::to($schoolHead)->queue(new RoleRequestMail('revoked', $target->name, User::ROLE_LABELS[$previous], ''));
        }
    }

    /**
     * Sperren mit Grund aus fester Liste (#532, ZF9). Ein offenes Konto sperrt der Core; hat es schon die Registry gesperrt, nimmt
     * die Schule deren Grund weg.
     *
     * @param  string  $cause  Schlüssel aus {@see RegistryAccounts::CAUSES}
     */
    public function disable(Request $request, User $target, string $cause): void
    {
        $actor = self::acting($request);
        $this->denyTestMode($actor, $target, 'change');
        $this->denySelf($actor, $target, 'account', 'Das eigene Konto lässt sich nicht sperren.');
        $this->limit($actor);
        // nur Prüfung und Änderung unter Sperre; Anträge, Protokoll und Mails folgen danach
        $previous = null;
        $overdue = false;
        $disabled = DB::transaction(function () use ($request, $actor, $target, $cause, &$previous, &$overdue): bool {
            self::lockAdministrators($target->id);   // zuerst, in fester Reihenfolge
            // neu lesen: Eine Sperre oder Rückkehr über Ident kann dazwischenkommen
            $target->setRawAttributes(User::query()->lockForUpdate()->findOrFail($target->id)->getAttributes(), true);
            $previous = $target->lock_reason;
            $overdue = IdentReturn::overdue($target) || IdentReturn::exhausted($target);   // auch wenn Ident oder die Registry schon sperrte
            if (! $target->isActive() && $previous === null && ($target->lock_cause !== null || ! IdentReturn::lockedByIdent($target))) {
                return false;   // schon von der Schule gesperrt
            }
            if ($previous === IdentReturn::REPLACED) {
                return false;   // bleibt ersetzt: Ohne den Grund liesse es sich wieder öffnen (1484)
            }
            // vor der Sperre: Sie nimmt Rechte weg
            $by = $cause === 'suspected_misuse' && AccountRank::of($target) >= AccountRank::PROTECTED ? $actor->id : null;
            if ($target->isActive()) {
                $this->core($request)->lock($request, $target->id, $cause);
                $target->refresh();
            } else {
                $this->authorize($actor, $cause);
                // Die Sperre der Schule überdauert eine neue Anmeldung; der Beginn einer bestehenden Sperre bleibt (Fristen)
                $target->forceFill(['lock_reason' => null, 'lock_cause' => $cause, 'ident_ended_at' => null] + IdentReturn::keepsDeadline($target))->save();
                // wie der Core: Daran erkennt er beim Entsperren, wer gesperrt hat (ZF9)
                SecurityLog::step('accounts.locked', ['type' => 'account', 'id' => $target->id], 'ok', $target->organization_id, ['cause' => $cause], null, self::actor($actor));
            }

            return $target->forceFill(['locked_by_id' => $by])->save();
        });
        if (! $disabled) {
            return;
        }
        $this->endSessions($target);
        RoleRequests::expireRequestedBy($target);
        // ohne Grund: Er steht am Konto und, wenn der Core gesperrt hat, in dessen Eintrag `accounts.locked`; nie in der Mitteilung
        AccountLog::log('account.disabled', $target->organization_id, self::actor($actor), ['user_id' => $target->id] + ($previous !== null ? ['previous_lock_reason' => $previous] : []) + ($overdue ? ['overdue' => true] : []));
        self::notify($target, new AccountNoticeMail('disabled', $target->name));
    }

    /**
     * Entsperren über den Core (#532).
     *
     * @param  bool  $lastConfirmed  Die Kontoverwaltung hat bestätigt, dass es das letzte Öffnen von Hand ist (#481, 1472)
     * @param  RequestCheck|null  $check  wie die Anfrage geprüft wurde; bei einem geschützten Konto Pflicht (ZF11)
     */
    public function enable(Request $request, User $target, bool $lastConfirmed = false, ?RequestCheck $check = null): void
    {
        $actor = self::acting($request);
        $this->denyTestMode($actor, $target, 'change');
        $this->denySelf($actor, $target);
        if ($target->isActive()) {
            return;
        }
        // wartet auf Bestätigung (#159 Teil A): entsperren nur über «Bestätigen» auf Schulgemeinde
        if (PrimaryStaff::isPending($target)) {
            $this->deny('account', 'Die Person wartet auf Bestätigung durch die Schulverwaltung Sek (Schulgemeinde).');
        }
        if ($target->primary_access_paused_at !== null) {
            $this->deny('account', 'Der Zugang ist nach dem Übertritt ausgesetzt. Die Einladung zum nächsten Lieferauftrag legt ein neues Konto an.');
        }
        $this->limit($actor);
        $reopening = DB::transaction(function () use ($request, $actor, $target, $lastConfirmed, $check): ?array {
            // gesperrt neu lesen: Ein gleichzeitig gestellter Antrag auf Löschung fällt mit weg (#436)
            $target->setRawAttributes(User::query()->lockForUpdate()->findOrFail($target->id)->getAttributes(), true);
            if ($target->lock_reason === IdentReturn::REPLACED && ! LeadAccounts::correctable($target)) {
                $this->deny('account', self::REPLACED);
            }
            // sonst öffnete es ohne Frist, und «Behalten» käme zu spät (GR11, #484)
            if ($target->ident_held === IdentHeld::DELETE) {
                $this->deny('account', 'EduKSX-Ident hat dieses Konto als gelöscht gemeldet. Bitte zuerst unter «Löschen» entscheiden.');
            }
            if (IdentReturn::exhausted($target)) {
                $this->deny('account', self::NO_REOPENING);
            }
            if (IdentReturn::onlyByLogin($target) && ! IdentReturn::reopenable($target)) {
                $this->deny('account', self::returnByLogin($target).(IdentRoles::enabled() ? '' : ' Zurzeit geht auch das nicht: Rollen aus EduKSX-Ident sind nicht wirksam (Administration › System).'));
            }
            if (($problem = self::unlockProblem($actor, $target)) !== null) {
                $this->deny('account', $problem);
            }
            // ohne belegte Funktion geöffnet: Es gilt wieder eine Frist bis zur Anmeldung (1469)
            $reopening = IdentReturn::reopening($target);
            if ($reopening !== null && $reopening['last'] && ! $lastConfirmed) {
                $this->deny('account', 'Die Person hat sich lange nicht angemeldet: Es wäre das letzte Öffnen von Hand. Bitte die Seite neu laden und das bestätigen.');
            }
            $this->core($request)->unlock($request, $target->id, $check);
            $target->refresh();

            return $reopening;
        });
        $due = $reopening['due'] ?? null;
        $last = $reopening['last'] ?? false;
        AccountLog::log('account.enabled', $target->organization_id, self::actor($actor), ['user_id' => $target->id] + ($due !== null ? ['login_due_on' => $due->toDateString(), 'reopening' => $target->ident_reopened_count] : []) + ($last ? ['last_reopening' => true] : []));
        if ($target->isUnconfirmed()) {
            // «Sie können sich wieder anmelden» stimmt noch nicht: zuerst die Adresse bestätigen (#593)
            AccountLog::log('account.confirmation_sent', $target->organization_id, self::actor($actor), ['user_id' => $target->id]);
            $this->sendConfirmation($target);

            return;
        }
        Mail::to($target->email)->queue($due !== null ? new AccountNoticeMail($target->ident_reviewed_reopening ? 'ident_reopened_reviewed' : ($last ? 'ident_reopened_last' : 'ident_reopened'), $target->name, dueOn: $due->format('d.m.Y')) : new AccountNoticeMail('enabled', $target->name));
    }

    /**
     * Nach einem Sicherheitsvorfall entsperrt ein geschütztes Konto nur eine andere Person als jene, die es gesperrt hat (ZF9). Steht sie
     * nicht mehr fest, entsperrt der Betrieb. Nennt weder Rang noch Grund.
     */
    public static function unlockProblem(User $actor, User $target): ?string
    {
        if ($target->isActive() || $target->lock_cause !== 'suspected_misuse') {
            return null;
        }

        return match (true) {
            $target->locked_by_id === $actor->id => 'Diese Sperre hebt eine andere Person der Benutzerverwaltung auf.',
            $target->locked_by_id === null && AccountRank::of($target) >= AccountRank::PROTECTED => 'Diese Sperre hebt nur der Betrieb auf dem Server auf (registry:konto-anlegen --entsperren).',
            default => null,
        };
    }

    /**
     * Zweiten Faktor zurücksetzen (#532, ZF1 bis ZF10): Die Person erhält einen Link und richtet ihn selbst neu ein. Bei einem geschützten
     * Konto und nach einer geänderten Adresse (#606) bestätigt eine zweite Person ({@see confirmReset()}); Konten der Verwaltung gehen nur auf dem Server.
     *
     * @param  RequestCheck|null  $check  wie die Anfrage geprüft wurde; bei einem geschützten Konto Pflicht (ZF11)
     * @return array{status: 'pending'|'issued', code: string|null} Den Code zeigt die Seite einmal; er wird persönlich übergeben
     */
    public function resetTwoFactor(Request $request, User $target, bool $withCode, ?RequestCheck $check = null): array
    {
        $actor = self::acting($request);
        $this->denyTestMode($actor, $target, 'two_factor');
        $this->denySelf($actor, $target);
        $this->denyIdentOnly($target);
        $this->denyRecentAddress($target);
        // vor dem Core: Seine Meldung nennt das Verhältnis der Rechte (ZF8)
        if (AccountRank::of($target) > AccountRank::PROTECTED) {
            $this->deny('account', 'Das geht hier nicht. Bitte an den Betrieb wenden.');
        }
        $result = $this->core($request)->resetFactor($request, $target->id, $withCode, $check);
        if ($result['status'] === 'issued') {
            $this->factorReset($actor, $target);
        } else {
            AccountLog::log('mfa.reset_requested', $target->organization_id, self::actor($actor), ['user_id' => $target->id]);
        }

        return $result;
    }

    /** Als zweite Person bestätigen, immer mit Code (ZF10). Es gelten auch die Regeln der Registry für Schritte zu zweit. */
    public function confirmReset(Request $request, FactorReset $reset): string
    {
        $actor = self::acting($request);
        $target = User::query()->findOrFail($reset->account_id);
        $this->denyTestMode($actor, $target, 'two_factor');
        $this->denyRecentAddress($target);
        if (($reason = self::confirmResetProblem($actor, $target, $reset)) !== null) {
            $this->deny('account', $reason);
        }
        $code = DB::transaction(function () use ($request, $reset, $target): string {
            $requester = User::query()->find($reset->requested_by_id);
            $code = $this->core($request)->confirmReset($request, $reset->id)['code'];
            if ($requester !== null) {
                IdentLinks::noteMandator($target, $requester);   // auch die erste Person gibt eine neue Verknüpfung nicht frei (VK14)
            }

            return $code;
        });
        $this->factorReset($actor, $target);

        return $code;
    }

    /** Weshalb diese Person nicht als zweite bestätigt; null = möglich. */
    public static function confirmResetProblem(User $actor, User $target, FactorReset $reset): ?string
    {
        // Wer die Adresse geändert hat, erhielte sonst den Code und je nach Adresse auch den Link (#606)
        if (RegistryAccounts::factorPredatesAddress($target) && DB::table(SecurityLog::table())->where('action', 'account.email_changed')->where('actor_id', $actor->id)
            ->where('erasable_value', strtolower($target->id))->exists()) {
            return 'Sie haben die E-Mail-Adresse dieses Kontos geändert. Bitte bestätigt eine andere Person.';
        }

        return AssignmentApproval::managerBlockReason($actor, (string) $reset->requested_by_id);
    }

    /** Ablehnen oder als erste Person zurückziehen. */
    public function rejectReset(Request $request, FactorReset $reset): void
    {
        $this->core($request)->rejectReset($request, $reset->id);
    }

    /** Die Mail mit dem Link an die Person verschickt der Core. */
    private function factorReset(User $actor, User $target): void
    {
        $target->refresh();
        AccountLog::log('mfa.reset', $target->organization_id, self::actor($actor), ['user_id' => $target->id]);
    }

    /** Neue Adresse und neuer zweiter Faktor zusammen ergäben das ganze Konto (#593, Auflage 1643). */
    private function denyRecentAddress(User $target): void
    {
        if ($target->isUnconfirmed() || $target->email_changed_at?->gt(now()->subDays(self::EMAIL_CHANGE_DAYS)) === true) {
            $this->deny('account', 'Die E-Mail-Adresse wurde erst vor kurzem geändert. Der zweite Faktor lässt sich erst '.self::EMAIL_CHANGE_DAYS.' Tage danach und nur zu zweit zurücksetzen, und nur, wenn die Person die Adresse bestätigt hat. Bis dahin helfen ihre Wiederherstellungscodes.');
        }
    }

    /**
     * Vor einer neuen Adresse oder einem neuen Passwort durch die Kontoverwaltung (ZF11, #1048): Ab Rang 2 hält der Core fest, wie die
     * Anfrage geprüft wurde. Geschützte Konten kommen gar nicht so weit; es geht um Konten wie jene der Sachbearbeitung.
     */
    private function requestChecked(Request $request, User $target, ?RequestCheck $check): void
    {
        if (! RegistryAccounts::needsRequestCheck($target)) {
            return;
        }
        if (AccountRank::of($target) >= AccountRank::PROTECTED) {
            $this->core($request)->requestChecked($request, $target->id, $check);

            return;
        }
        // Rang 1, aber nach dem Rückweg von Ident oder mit einer neuen Adresse: Der Core verlangt hier nichts
        if ($check === null) {
            $this->deny('check', 'Bitte angeben, wie Sie die Anfrage geprüft haben.');
        }
        AccountLog::record('accounts.request_checked', $target->organization_id, ['user_id' => $target->id, 'check' => $check->value], actor: self::actor(self::acting($request)));
    }

    /** Der Core prüft Recht und frische Bestätigung selbst; ihren Zeitpunkt kennt die Sitzung der Registry. */
    private function core(Request $request): AccountManagement
    {
        if (! IdentRoles::session($request)) {
            TwoFactor::shareWithCore($request);
        }

        return app(AccountManagement::class);
    }

    private static function acting(Request $request): User
    {
        $user = $request->user();

        return $user instanceof User ? $user : throw new AuthorizationException;
    }

    /** Für den Schritt, den der Core nicht kennt: ein schon gesperrtes Konto dauerhaft sperren. */
    private function authorize(User $actor, string $cause): void
    {
        if (! isset(RegistryAccounts::CAUSES[$cause])) {
            $this->deny('reason', 'Bitte einen Grund wählen.');
        }
        Gate::forUser($actor)->authorize(CoreAccountRights::LOCK);
    }

    /** Zahl der Sperren und Entsperrungen je handelnder Person (ZF7, ZF9) */
    private function limit(User $actor): void
    {
        $key = 'registry.account-locks.'.$actor->id;
        if (RateLimiter::tooManyAttempts($key, self::LOCKS_PER_DAY)) {
            AccountLog::log('account.lock_limited', $actor->organization_id, self::actor($actor), ['limit' => self::LOCKS_PER_DAY]);
            $this->deny('account', 'Zu viele Sperren und Entsperrungen innert 24 Stunden. Bitte später oder durch eine andere Person.');
        }
        RateLimiter::hit($key, 86400);
    }

    /** Warum sich das Konto nur mit einer Anmeldung öffnet. */
    public static function returnByLogin(User $target): string
    {
        return IdentReturn::lockedByIdent($target) ? self::LOCKED_BY_IDENT : self::RETURN_BY_LOGIN;
    }

    /**
     * Alle Sitzungen der Person beenden (Sitzungen in der Datenbank, SESSION_DRIVER=database).
     *
     * @param  string|null  $except  diese Sitzung bleibt
     */
    public function endSessions(User $target, ?string $except = null): void
    {
        if (config('session.driver') === 'database') {
            DB::table((string) config('session.table', 'sessions'))->where('user_id', $target->id)
                ->when($except !== null, fn (Builder $q) => $q->where('id', '!=', $except))->delete();
        }
    }

    /**
     * Link zum Setzen des Passworts: signiert, befristet, nur einmal gültig (an den aktuellen Passwort-Hash und die
     * E-Mail-Adresse gebunden).
     */
    public static function passwordLink(User $user): string
    {
        return URL::temporarySignedRoute('password.setup', now()->addHours(self::invitationHours($user)), [
            'user' => $user->id,
            'v' => self::passwordVersion($user),
        ]);
    }

    /**
     * Kennung aus aktuellem Passwort-Hash und E-Mail-Adresse; ändert sich mit jedem neuen Passwort und jeder neuen
     * Adresse und macht alte Links ungültig.
     */
    public static function passwordVersion(User $user): string
    {
        return substr(hash('sha256', $user->password."\0".Str::lower($user->email)), 0, 32);
    }

    /** @return list<string> erlaubte Domains der dienstlichen E-Mail-Adressen (Administration › Einstellungen, #320); leer = alle */
    public static function allowedDomains(): array
    {
        return RegistrySettings::allowedDomains();
    }

    /** Liegt die Adresse in einer erlaubten Domain (exakt, ohne Subdomains)? Ohne Liste ist jede Domain erlaubt. */
    public static function isAllowedEmail(string $email): bool
    {
        $domains = self::allowedDomains();

        return $domains === [] || in_array(Str::lower(Str::afterLast($email, '@')), $domains, true);
    }

    public static function actor(User $user): Actor
    {
        return new Actor('user', $user->id);
    }

    /** Mitteilung an die Person, nie an eine Adresse, die niemand bestätigt hat (#593, Auflage 1647). */
    public static function notify(User $user, AccountNoticeMail $mail): void
    {
        $address = $user->noticeEmail();
        if ($address !== null) {
            Mail::to($address)->queue($mail);
        }
    }

    private function sendConfirmation(User $user): void
    {
        if ($user->last_login_on !== null) {
            // Adresse geändert: ohne Startpasswort, der Link setzt das neue Passwort
            Mail::to($user->email)->queue(new AccountConfirmationMail($user->name, self::passwordLink($user), self::linkValidUntil($user), changed: true));

            return;
        }
        $link = URL::temporarySignedRoute('account.confirm', now()->addHours(self::invitationHours($user)), ['user' => $user->id, 'v' => self::passwordVersion($user)]);
        Mail::to($user->email)->queue(new AccountConfirmationMail($user->name, $link, self::linkValidUntil($user)));
    }

    private function sendInvitation(User $user): void
    {
        Mail::to($user->email)->queue(self::invitationMail($user));
    }

    /** Einladungsmail mit Link zum Setzen des Passworts; für die Primar-Verwaltung mit Gemeinde und Lieferauftrag (#111). */
    public static function invitationMail(User $user, ?string $roundName = null, ?string $dueOn = null, ?string $subject = null, ?string $text = null): AccountInvitationMail
    {
        return new AccountInvitationMail(
            $user->name, self::passwordLink($user), self::linkValidUntil($user),
            $user->isPrimaryOffice() ? $user->municipality?->name : null, $roundName, $dueOn, $subject, $text,
        );
    }

    /**
     * Gültigkeit eines Links in Stunden: 14 Tage für Konten, die sich noch nie angemeldet haben und zur Schulverwaltung
     * Primar gehören oder ihre E-Mail-Adresse bestätigen müssen (#734, Entscheid Markus 28.12.2026). Sonst 72 Stunden,
     * auch beim Zurücksetzen und bei einer neuen Adresse eines benutzten Kontos.
     */
    public static function invitationHours(User $user): int
    {
        $long = $user->last_login_on === null && ($user->isPrimaryOffice() || $user->isUnconfirmed());

        return self::hours($long ? 'first_invitation_hours' : 'invitation_hours');
    }

    /** Längste Gültigkeit eines Links: Wer offene Links sucht (PasswordLinks), muss so weit zurückschauen. */
    public static function longestInvitationHours(): int
    {
        return max(self::hours('invitation_hours'), self::hours('first_invitation_hours'));
    }

    private static function hours(string $key): int
    {
        return max(1, (int) config('registry.accounts.'.$key, 72));
    }

    /** Gültig bis (Text für Mails) eines jetzt erstellten Links aus passwordLink. */
    public static function linkValidUntil(User $user): string
    {
        return now()->addHours(self::invitationHours($user))->timezone('Europe/Zurich')->format('d.m.Y, H:i').' Uhr';
    }

    /** Zufälliges Passwort, das niemand kennt: Anmelden erst nach dem Setzen über den Link. */
    public static function unusablePassword(): string
    {
        return Str::password(64);
    }

    private function denySelf(User $actor, User $target, string $field = 'account', string $message = 'Diese Aktion ist beim eigenen Konto nicht möglich.'): void
    {
        if ($actor->is($target)) {
            $this->deny($field, $message);
        }
    }

    private function denyForeignDomain(string $email): void
    {
        if (! self::isAllowedEmail($email)) {
            $this->deny('email', 'Diese E-Mail-Domain ist nicht erlaubt. Erlaubt: '.implode(', ', self::allowedDomains()).'.');
        }
    }

    private function denyLastAdmin(User $target, string $field, string $message): void
    {
        // im neuen Modell zählt der letzte Organisations-Admin; sein Ausfall wird gemeldet (Core E69)
        if (! RoleModel::active() && ! self::hasOtherAdministrator(self::lockAdministrators($target->id), $target)) {
            $this->deny($field, $message);
        }
    }

    /**
     * Alle Konten mit Administration und das betroffene in fester Reihenfolge sperren, in einer Transaktion: Zwei
     * Änderungen zugleich, auch eine Meldung aus Ident (#430), nehmen nie beide letzten Konten weg.
     *
     * @return Collection<int, User>
     */
    public static function lockAdministrators(string $accountId): Collection
    {
        return User::query()->where(fn ($q) => $q->where('role', 'admin')->orWhere('id', $accountId))->orderBy('id')->lockForUpdate()->get();
    }

    /**
     * Bleibt ohne dieses Konto ein aktives mit Administration?
     *
     * @param  Collection<int, User>  $locked  aus lockAdministrators
     */
    public static function hasOtherAdministrator(Collection $locked, User $user): bool
    {
        return $locked->contains(fn (User $other): bool => $other->role === 'admin' && ! RoleModel::dormant($other) && $other->isActive() && ! $other->is($user));
    }

    /** Ohne eigenes Passwort (#432 C2 N4): weder Passwort noch zweiter Faktor noch Adresse */
    private function denyIdentOnly(User $target, string $field = 'account'): void
    {
        if ($target->isIdentOnly()) {
            $this->deny($field, IdentLinks::ONLY_LOGIN);
        }
    }

    /** Wer den zweiten Faktor zurückgesetzt hat, bekommt nicht auch noch Adresse oder Passwort (ZF6, ZF10) */
    private function denyAfterReset(User $actor, User $target, string $field): void
    {
        if (! RegistryAccounts::mayChangeCredentials($actor, $target)) {
            $this->deny($field, self::AFTER_RESET);
        }
    }

    private function denyProtected(User $target, string $message, string $field = 'account'): void
    {
        if ($target->isProtectedAccount()) {
            $this->deny($field, $message.' Dafür gibt es den Befehl registry:konto-anlegen mit Auftragsreferenz.');
        }
    }

    /** Testmodus (Auflagen 108, 109): Testpersonen nur auf Testpersonen, reservierte Domain nur für Testpersonen. */
    private function denyTestMode(User $actor, ?User $target, string $action, ?string $email = null): void
    {
        $message = TestMode::denial($actor, $target, $action);
        if ($message !== null) {
            $this->deny('account', $message);
        }
        if ($email !== null && TestMode::inPersonaDomain($email) && ($target === null || ! TestMode::isPersona($target) || $email !== $target->email)) {
            $this->deny('email', 'Diese Domain ist für Testpersonen reserviert.');
        }
    }

    private function deny(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
