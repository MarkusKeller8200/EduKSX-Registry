<?php

namespace App\Access;

use App\Mail\AccountInvitationMail;
use App\Mail\AccountNoticeMail;
use App\Models\User;
use EduKSX\Core\Auth\LocalLogin;
use EduKSX\Core\Data\Actor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Konten der Verwaltung über die Administration (#43, KONZEPT-ADMIN AD6–AD8, Auflagen 84, 85; befristete Ausnahme W6
 * bis Ident). Regeln:
 * - nie die eigene Rolle ändern, sich nicht selbst sperren, eigene E-Mail und eigenen zweiten Faktor nicht hier;
 * - sensible Rollen nur über den Vier-Augen-Antrag (RoleRequests), nie direkt;
 * - geschützte Konten (sensible Rolle oder Administration): keine Änderung der E-Mail, kein Zurücksetzen von Passwort
 *   oder zweitem Faktor – nur per Befehl registry:konto-anlegen;
 * - nach E-Mail-Änderung und 2FA-Reset: Mail an die bisherige Adresse, alle Sitzungen der Person beenden;
 * - Sicherheitsprotokoll nur mit IDs und Rollennamen.
 */
final class AccountAdministration
{
    /** Neues Konto mit Einladungslink (kein Passwort im Klartext). Sensible Rollen nur über einen Antrag. */
    public function create(User $actor, string $name, string $email, string $role): User
    {
        if (in_array($role, User::SENSITIVE_ROLES, true)) {
            $this->deny('role', 'Diese Rolle wird nach dem Anlegen über einen Antrag mit zweiter Bestätigung vergeben.');
        }
        $user = User::query()->create([
            'name' => $name,
            'email' => Str::lower(trim($email)),
            'password' => self::unusablePassword(),
            'role' => $role,
        ]);
        LocalLogin::log('account.created', $user->organization_id, self::actor($actor), ['user_id' => $user->id, 'role' => $role]);
        $this->sendInvitation($user);

        return $user;
    }

    /** Einladung erneut senden: nur solange sich die Person noch nie angemeldet hat, nicht bei geschützten Konten. */
    public function resendInvitation(User $actor, User $target): void
    {
        $this->denySelf($actor, $target);
        $this->denyProtected($target, 'Bei diesem Konto kann die Administration kein Passwort zurücksetzen.');
        if ($target->last_login_on !== null) {
            $this->deny('invitation', 'Die Person hat sich schon angemeldet; die Einladung lässt sich nicht erneut senden.');
        }
        $target->forceFill(['password' => self::unusablePassword()])->save();
        LocalLogin::log('password.reset', $target->organization_id, self::actor($actor), ['user_id' => $target->id, 'via' => 'invitation']);
        $this->sendInvitation($target);
    }

    /** Name und E-Mail. E-Mail nicht bei geschützten Konten und nicht beim eigenen Konto. */
    public function update(User $actor, User $target, string $name, string $email): void
    {
        $email = Str::lower(trim($email));
        $previous = $target->email;
        if ($email !== $previous) {
            if ($actor->is($target)) {
                $this->deny('email', 'Die eigene E-Mail-Adresse ändert eine andere Person der Administration.');
            }
            $this->denyProtected($target, 'Bei diesem Konto ändert die Administration die E-Mail-Adresse nicht.', 'email');
        }
        $target->forceFill(['name' => $name, 'email' => $email])->save();
        if ($email !== $previous) {
            Mail::to($previous)->queue(new AccountNoticeMail('email_changed', $target->name));
            $this->endSessions($target);
            LocalLogin::log('account.email_changed', $target->organization_id, self::actor($actor), ['user_id' => $target->id]);
        }
    }

    /** Rolle direkt ändern – nur nicht sensible Rollen, nie die eigene. */
    public function changeRole(User $actor, User $target, string $role): void
    {
        $this->denySelf($actor, $target, 'role', 'Die eigene Rolle ändert eine andere Person der Administration.');
        if (in_array($role, User::SENSITIVE_ROLES, true)) {
            $this->deny('role', 'Diese Rolle wird über einen Antrag mit zweiter Bestätigung vergeben.');
        }
        $previous = $target->role;
        if ($previous === $role) {
            return;
        }
        $target->forceFill(['role' => $role])->save();
        RoleRequests::expireOpenFor($target);
        LocalLogin::log('roles.changed', $target->organization_id, self::actor($actor), ['user_id' => $target->id, 'from' => $previous, 'to' => $role]);
        Mail::to($target->email)->queue(new AccountNoticeMail('role_changed', $target->name, User::ROLE_LABELS[$role] ?? $role));
    }

    public function disable(User $actor, User $target): void
    {
        $this->denySelf($actor, $target, 'account', 'Das eigene Konto lässt sich nicht sperren.');
        if (! $target->isActive()) {
            return;
        }
        $target->forceFill(['disabled_at' => now()])->save();
        $this->endSessions($target);
        LocalLogin::log('account.disabled', $target->organization_id, self::actor($actor), ['user_id' => $target->id]);
        Mail::to($target->email)->queue(new AccountNoticeMail('disabled', $target->name));
    }

    public function enable(User $actor, User $target): void
    {
        $this->denySelf($actor, $target);
        if ($target->isActive()) {
            return;
        }
        $target->forceFill(['disabled_at' => null])->save();
        LocalLogin::log('account.enabled', $target->organization_id, self::actor($actor), ['user_id' => $target->id]);
    }

    /** Zweiten Faktor zurücksetzen: nicht bei geschützten Konten, nicht beim eigenen Konto. */
    public function resetTwoFactor(User $actor, User $target): void
    {
        $this->denySelf($actor, $target);
        $this->denyProtected($target, 'Bei diesem Konto setzt die Administration den zweiten Faktor nicht zurück.');
        $target->forceFill([
            'two_factor_secret' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_last_step' => null,
        ])->save();
        $this->endSessions($target);
        LocalLogin::log('mfa.reset', $target->organization_id, self::actor($actor), ['user_id' => $target->id]);
        Mail::to($target->email)->queue(new AccountNoticeMail('mfa_reset', $target->name));
    }

    /** Alle Sitzungen der Person beenden (Sitzungen in der Datenbank, SESSION_DRIVER=database). */
    public function endSessions(User $target): void
    {
        if (config('session.driver') === 'database') {
            DB::table((string) config('session.table', 'sessions'))->where('user_id', $target->id)->delete();
        }
    }

    /** Link zum Setzen des Passworts: signiert, befristet, nur einmal gültig (an den aktuellen Passwort-Hash gebunden). */
    public static function passwordLink(User $user): string
    {
        return URL::temporarySignedRoute('password.setup', now()->addHours(self::invitationHours()), [
            'user' => $user->id,
            'v' => self::passwordVersion($user),
        ]);
    }

    /** Kennung des aktuellen Passworts; ändert sich mit jedem neuen Passwort und macht alte Links ungültig. */
    public static function passwordVersion(User $user): string
    {
        return substr(hash('sha256', $user->password), 0, 32);
    }

    public static function actor(User $user): Actor
    {
        return new Actor('user', $user->id);
    }

    private function sendInvitation(User $user): void
    {
        $validUntil = now()->addHours(self::invitationHours())->timezone('Europe/Zurich')->format('d.m.Y, H:i');
        Mail::to($user->email)->queue(new AccountInvitationMail($user->name, self::passwordLink($user), $validUntil.' Uhr'));
    }

    private static function invitationHours(): int
    {
        return max(1, (int) config('registry.accounts.invitation_hours', 72));
    }

    /** Zufälliges Passwort, das niemand kennt: Anmelden erst nach dem Setzen über den Link. */
    private static function unusablePassword(): string
    {
        return Str::password(64);
    }

    private function denySelf(User $actor, User $target, string $field = 'account', string $message = 'Diese Aktion ist beim eigenen Konto nicht möglich.'): void
    {
        if ($actor->is($target)) {
            $this->deny($field, $message);
        }
    }

    private function denyProtected(User $target, string $message, string $field = 'account'): void
    {
        if ($target->isProtectedAccount()) {
            $this->deny($field, $message.' Dafür gibt es den Befehl registry:konto-anlegen mit Auftragsreferenz.');
        }
    }

    private function deny(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
