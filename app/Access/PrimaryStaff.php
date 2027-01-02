<?php

namespace App\Access;

use App\Access\Ident\IdentRoles;
use App\Mail\AccountNoticeMail;
use App\Mail\PrimaryPasswordResetMail;
use App\Mail\PrimaryStaffPendingMail;
use App\Models\PrimaryOfficeProfile;
use App\Models\SendingMunicipality;
use App\Models\User;
use App\Support\RegistrySettings;
use App\Testing\TestMode;
use App\Transition\Delivery\MunicipalityDeliveries;
use Closure;
use EduKSX\Core\Accounts\AccountManagement;
use EduKSX\Core\Accounts\RequestCheck;
use EduKSX\Core\Data\Actor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Personen der Schulverwaltung einer Primarschulgemeinde (#159 Teil A, Auflagen 430–436).
 *
 * Primar-Admin (Recht primary_staff.manage), immer nur in der Gemeinde des eigenen Kontos
 * (MunicipalityDeliveries::municipalityOf, nie aus der Anfrage):
 * - neue Person nur mit Adresse in der Domain der Gemeinde; das Konto entsteht gesperrt und «wartet auf Bestätigung»,
 *   ohne Mail an die Person; die Funktionsadresse der Sek erhält eine Mitteilung ohne Namen;
 * - bearbeiten: Vorname, Name, Funktion, Ansprechperson für, Telefon direkt, Notiz – nie E-Mail, Rolle oder Gemeinde;
 * - Passwort zurücksetzen: nur bestätigte, aktive Konten der eigenen Gemeinde, nicht das eigene; der zweite Faktor
 *   bleibt, entsperrt wird nichts (Auflage 433).
 *
 * Schulverwaltung Sek (Recht primary_offices.invite): bestätigen (entsperrt, Einladung mit Passwort-Link), ablehnen
 * (Konto und Profil löschen), Admin setzen und entziehen.
 *
 * Sicherheitsereignisse nur mit IDs und geänderten Feldnamen, nie mit Werten oder der Notiz (Auflagen 431, 434).
 */
final class PrimaryStaff
{
    /** Unbestätigte Konten werden nach so vielen Tagen gelöscht (Auflage 436). */
    public const PENDING_DAYS = 30;

    public function __construct(private readonly AccountAdministration $accounts) {}

    /** Wartet das Konto auf die Bestätigung durch die Sek? Konten ohne Profil (z. B. Testpersonen) gelten als bestätigt. */
    public static function isPending(User $user): bool
    {
        if (! $user->isPrimaryOffice()) {
            return false;
        }
        $profile = $user->primaryProfile;

        return $profile instanceof PrimaryOfficeProfile && ! $profile->isConfirmed();
    }

    /** Hat die Gemeinde ein aktives Konto mit Admin? Ohne bestätigte Adresse zählt es nicht (#593, Auflage 1641). */
    public static function hasActiveAdmin(SendingMunicipality $municipality): bool
    {
        return AccountRights::primaryAdministrators()
            ->where('sending_municipality_id', $municipality->id)->whereNull('disabled_at')->whereNull('email_unconfirmed_since')->exists();
    }

    /**
     * Neue Person durch den Primar-Admin: gesperrt, wartet auf Bestätigung, keine Mail an die Person.
     *
     * @param  array<string, string|null>  $data  Profilfelder (PrimaryOfficeProfile::EDITABLE) und email
     */
    public function create(User $actor, array $data): User
    {
        $municipality = $this->municipalityOfAdmin($actor);
        $email = Str::lower(trim((string) ($data['email'] ?? '')));
        $this->denyTestMode($actor, null, $email);
        if (IdentRoles::leads()) {
            $this->deny('email', IdentRoles::GRANTED_THERE);   // auch keine Primar-Konten (MX19)
        }
        if (! AccountAdministration::isAllowedPrimaryEmail($municipality, $email)) {
            $this->deny('email', 'Bitte eine Adresse in der Domain Ihrer Schulgemeinde verwenden (keine private Adresse).');
        }
        if (User::query()->whereRaw('lower(email) = ?', [$email])->exists()) {
            $this->deny('email', 'Für diese Adresse besteht schon ein Konto.');
        }
        $fields = self::fields($data);

        return DB::transaction(function () use ($actor, $municipality, $email, $fields): User {
            $user = new User;
            $user->forceFill([
                'name' => self::fullName($fields),
                'email' => $email,
                'password' => AccountAdministration::unusablePassword(),
                'role' => User::PRIMARY_OFFICE,
                'sending_municipality_id' => $municipality->id,
                'created_by_id' => $actor->id,
                'disabled_at' => now(),
            ])->save();
            $profile = new PrimaryOfficeProfile($fields);
            $profile->forceFill(['user_id' => $user->id, 'requested_by_id' => $actor->id])->save();
            AccountLog::record('primary_staff.created', $user->organization_id, [
                'user_id' => $user->id, 'municipality_id' => $municipality->id,
            ], actor: self::actor($actor));
            $office = RegistrySettings::officeEmail();
            if ($office !== '') {
                // erst nach dem Commit: bei einem Rollback keine Mitteilung
                $mail = new PrimaryStaffPendingMail($municipality->name, route('verwaltung.schulen.index').'#gemeinde-'.$municipality->id);
                DB::afterCommit(fn () => Mail::to($office)->queue($mail));
            }

            return $user;
        });
    }

    /**
     * Angaben einer Person der eigenen Gemeinde ändern (nie E-Mail, Rolle oder Gemeinde; Auflage 432).
     *
     * @param  array<string, string|null>  $data
     */
    public function update(User $actor, User $target, array $data, mixed $lockVersion = null): void
    {
        $this->denyForeign($actor, $target);
        $this->denyTestMode($actor, $target);
        $profile = $target->primaryProfile ?? $this->newProfile($target);
        $profile->assertLockVersion($lockVersion);
        $fields = self::fields($data);
        DB::transaction(function () use ($actor, $target, $profile, $fields): void {
            // zuerst das Konto sperren, wie beim Bestätigen und Löschen (sonst gegenseitiges Warten möglich)
            User::query()->whereKey($target->id)->lockForUpdate()->first();
            $profile->fill($fields);
            $changed = array_keys($profile->getDirty());
            $profile->save();
            $name = self::fullName($fields);
            if ($target->name !== $name) {
                $target->forceFill(['name' => $name])->save();
            }
            if ($changed !== []) {
                AccountLog::record('primary_staff.updated', $target->organization_id, [
                    'user_id' => $target->id, 'municipality_id' => $target->sending_municipality_id, 'fields' => $changed,
                ], actor: self::actor($actor));
            }
        });
    }

    /**
     * Passwort zurücksetzen (Auflage 433): Link per Mail, zweiter Faktor bleibt, Sitzungen enden. Bei einem geschützten Konto, etwa einer
     * weiteren Administration der Gemeinde, mit der Angabe, wie die Anfrage geprüft wurde (ZF11). Die Prüfung des Core
     * ({@see AccountManagement::requestChecked()}) verlangt ein Recht der Kontoverwaltung, das es hier nicht gibt.
     */
    public function resetPassword(User $actor, User $target, ?RequestCheck $check = null): void
    {
        $municipality = $this->denyForeign($actor, $target);
        if ($actor->is($target)) {
            $this->deny('account', 'Das eigene Passwort ändern Sie über «Passwort vergessen» bzw. eine andere Person Ihrer Schulverwaltung.');
        }
        $this->denyTestMode($actor, $target, null, 'invitation');
        if (! $target->isActive() || self::isPending($target)) {
            $this->deny('account', 'Nur bei bestätigten, aktiven Konten möglich.');
        }
        if ($target->isUnconfirmed()) {
            $this->deny('account', 'Die Person hat ihre E-Mail-Adresse noch nicht bestätigt. Die Sekundarschule kann die Bestätigung erneut senden.');
        }
        if (! RegistryAccounts::mayChangeCredentials($actor, $target)) {
            $this->deny('account', AccountAdministration::AFTER_RESET);
        }
        $checked = RegistryAccounts::needsRequestCheck($target);
        if ($checked && $check === null) {
            $this->deny('check', 'Bitte angeben, wie Sie die Anfrage geprüft haben.');
        }
        $target->forceFill(['password' => AccountAdministration::unusablePassword()])->save();
        $this->accounts->endSessions($target);
        AccountLog::record('primary_staff.password_reset', $target->organization_id, [
            'user_id' => $target->id, 'municipality_id' => $municipality->id, ...($checked ? ['check' => $check->value] : []),
        ], actor: self::actor($actor));
        Mail::to($target->email)->queue((new PrimaryPasswordResetMail(
            $target->name, $municipality->name, AccountAdministration::passwordLink($target), AccountAdministration::linkValidUntil($target),
        ))->signedBy($municipality));
    }

    /**
     * Sek bestätigt eine wartende Person: entsperren, Einladung mit Link zum Setzen des Passworts. Der Status zählt erst
     * nach der Sperre des Kontos, damit gleichzeitiges Bestätigen und Ablehnen nicht beide wirken (#417).
     */
    public function confirm(User $actor, User $target): void
    {
        $this->denyTestMode($actor, $target);
        if (IdentRoles::leads()) {
            $this->deny('email', IdentRoles::GRANTED_THERE);   // auch keine Primar-Konten (MX19)
        }
        DB::transaction(function () use ($actor, $target): void {
            $locked = User::query()->lockForUpdate()->find($target->id);
            if (! $locked instanceof User) {
                $this->denyDeleted();
            }
            $this->denyNotPending($locked);
            $locked->forceFill(['disabled_at' => null, 'password' => AccountAdministration::unusablePassword()])->save();
            $locked->primaryProfile?->forceFill(['confirmed_at' => now(), 'confirmed_by_id' => $actor->id])->save();
            AccountLog::record('primary_staff.confirmed', $locked->organization_id, [
                'user_id' => $locked->id, 'municipality_id' => $locked->sending_municipality_id,
            ], actor: self::actor($actor));
            // Link zum Passwort erst nach dem Commit (bei einem Rollback keine Einladung)
            $mail = AccountAdministration::invitationMail($locked);
            DB::afterCommit(fn () => Mail::to($locked->email)->queue($mail));
        });
    }

    /** Sek lehnt eine wartende Person ab: Konto und Profil löschen (nie angemeldet); Status wie bei confirm(). */
    public function reject(User $actor, User $target): void
    {
        $this->denyTestMode($actor, $target);
        $deleted = AccountDeletion::delete($target, 'primary_staff.rejected', ['municipality_id' => $target->sending_municipality_id],
            self::actor($actor), $this->denyNotPending(...));
        if (! $deleted) {
            if (User::query()->whereKey($target->id)->exists()) {
                $this->deny('account', AccountDeletion::WAITS);
            }
            $this->denyDeleted();
        }
    }

    /** Sek setzt bzw. entzieht «Admin» (Auflage 432); nur bestätigte Konten der Primar-Verwaltung. */
    public function setAdmin(User $actor, User $target, bool $admin): void
    {
        $this->denyTestMode($actor, $target);
        if (! $target->isPrimaryOffice() || $target->sending_municipality_id === null) {
            abort(404);
        }
        if (self::isPending($target)) {
            $this->deny('account', 'Die Person wartet noch auf Bestätigung.');
        }
        if ($admin && $target->isUnconfirmed()) {
            $this->deny('account', 'Die Person hat ihre E-Mail-Adresse noch nicht bestätigt.');
        }
        if (RoleModel::active()) {
            $this->deny('account', RoleModel::moved());
        }
        $role = $admin ? User::PRIMARY_OFFICE_ADMIN : User::PRIMARY_OFFICE;
        if ($target->role === $role && ! RoleModel::dormant($target)) {
            return;
        }
        $target->forceFill(['role' => $role, 'role_changed_at' => now()])->save();
        AccountLog::record($admin ? 'primary_staff.admin_granted' : 'primary_staff.admin_revoked', $target->organization_id, [
            'user_id' => $target->id, 'municipality_id' => $target->sending_municipality_id,
        ], actor: self::actor($actor));
        AccountAdministration::notify($target, new AccountNoticeMail('role_changed', $target->name, User::ROLE_LABELS[$role]));
    }

    /**
     * Unbestätigte Konten nach PENDING_DAYS löschen (Auflage 436). Die Bedingungen gelten nochmals nach der Sperre des
     * Kontos; ein Fehler bei einem Konto hält die übrigen nicht auf (#417).
     *
     * @return array{deleted: int, failed: int}
     */
    public static function purgePending(): array
    {
        $limit = now()->subDays(self::PENDING_DAYS);
        // je Schule über den Zeitplan (eachTenant): nur die aktuelle Organisation

        return self::purge(fn (): Builder => AccountRights::primaryOffices()->whereNull('last_login_on')
            ->whereHas('primaryProfile', fn (Builder $q) => $q->whereNull('confirmed_at')->where('created_at', '<', $limit)), 'primary_staff.expired');
    }

    /**
     * @param  Closure(): Builder<User>  $due
     * @return array{deleted: int, failed: int}
     */
    private static function purge(Closure $due, string $action): array
    {
        $deleted = 0;
        $failed = 0;
        foreach ($due()->pluck('id') as $id) {
            try {
                // mit Sperre neu gelesen: inzwischen bestätigte oder gelöschte Konten fallen hier weg
                $deleted += DB::transaction(function () use ($due, $id, $action): int {
                    $user = User::query()->lockForUpdate()->find($id);

                    if (! $user instanceof User || ! $due()->whereKey($id)->exists()) {
                        return 0;
                    }
                    if (! AccountDeletion::delete($user, $action)) {
                        PrimaryAccessEnd::lock($user);   // eingeschränkt (#506): Der Link bestätigt nach der Frist nichts mehr

                        return 0;
                    }

                    return 1;
                });
            } catch (Throwable $e) {
                // nur die Art des Fehlers: Die Meldung kann Angaben des Kontos enthalten
                Log::error('registry.primary_staff.purge_failed', ['exception' => $e::class]);
                $failed++;
            }
        }

        return ['deleted' => $deleted, 'failed' => $failed];
    }

    /**
     * Direkt angelegte Konten (#593), deren Adresse nach 30 Tagen seit der Anlage niemand bestätigt hat, löschen
     * (Auflage 1646), Verwaltung Sek und Primar. Erneutes Senden verlängert die Frist nicht; gesperrte bleiben.
     *
     * @return array{deleted: int, failed: int}
     */
    public static function purgeUnconfirmed(): array
    {
        $limit = now()->subDays(self::PENDING_DAYS);

        return self::purge(fn (): Builder => User::query()->personal()->whereNull('last_login_on')->whereNull('disabled_at')
            ->where('email_unconfirmed_since', '<', $limit), 'account.unconfirmed_expired');
    }

    /** Gemeinde des Primar-Admins; ohne aktive Gemeinde kein Zugriff. */
    public function municipalityOfAdmin(User $actor): SendingMunicipality
    {
        $municipality = MunicipalityDeliveries::municipalityOf($actor);
        if ($municipality === null || ! $actor->isPrimaryOfficeAdmin()) {
            abort(403);
        }

        return $municipality;
    }

    /** Ziel muss zur Gemeinde des Primar-Admins gehören (BOLA, Auflage 432); sonst 404. */
    private function denyForeign(User $actor, User $target): SendingMunicipality
    {
        $municipality = $this->municipalityOfAdmin($actor);
        if (! $target->isPrimaryOffice() || $target->sending_municipality_id !== $municipality->id
            || $target->organization_id !== $actor->organization_id) {
            abort(404);
        }

        return $municipality;
    }

    private function denyNotPending(User $target): void
    {
        if (! $target->isPrimaryOffice()) {
            abort(404);
        }
        if (! self::isPending($target)) {
            $this->deny('account', 'Die Person wartet nicht auf Bestätigung.');
        }
    }

    private function denyDeleted(): never
    {
        $this->deny('account', 'Das Konto wurde inzwischen gelöscht. Bitte die Seite neu laden.');
    }

    private function newProfile(User $target): PrimaryOfficeProfile
    {
        $profile = new PrimaryOfficeProfile;
        $profile->forceFill(['user_id' => $target->id, 'confirmed_at' => $target->created_at ?? now()]);

        return $profile;
    }

    /**
     * @param  array<string, string|null>  $data
     * @return array<string, string|null>
     */
    private static function fields(array $data): array
    {
        $fields = [];
        foreach (PrimaryOfficeProfile::EDITABLE as $key) {
            $value = isset($data[$key]) ? trim((string) $data[$key]) : '';
            $fields[$key] = $value !== '' ? $value : null;
        }

        return $fields;
    }

    /** @param  array<string, string|null>  $fields */
    private static function fullName(array $fields): string
    {
        return trim(($fields['given_name'] ?? '').' '.($fields['family_name'] ?? ''));
    }

    private function denyTestMode(User $actor, ?User $target, ?string $email = null, string $action = 'change'): void
    {
        $message = TestMode::denial($actor, $target, $action);
        if ($message !== null) {
            $this->deny('account', $message);
        }
        if ($email !== null && TestMode::inPersonaDomain($email)) {
            $this->deny('email', 'Diese Domain ist für Testpersonen reserviert.');
        }
    }

    private static function actor(User $user): Actor
    {
        return new Actor('user', $user->id);
    }

    private function deny(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
