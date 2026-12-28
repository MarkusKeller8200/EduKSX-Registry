<?php

namespace App\Transition\Access;

use App\Access\AccessFunctions;
use App\Access\AccountAdministration;
use App\Access\AccountDeletion;
use App\Access\AccountLog;
use App\Access\Ident\IdentReplacement;
use App\Access\Ident\IdentReturn;
use App\Access\RoleModel;
use App\Mail\AccountNoticeMail;
use App\Models\TransitionAssignmentBinding;
use App\Models\TransitionLeadBinding;
use App\Models\TransitionLeadInvitation;
use App\Models\TransitionScopeMunicipality;
use App\Models\User;
use App\Support\Organization;
use App\Support\RegistrySettings;
use App\Transition\TransitionTokens;
use Carbon\CarbonImmutable;
use Closure;
use EduKSX\Core\Access\ClaimEntry;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Data\DataChanges;
use EduKSX\Core\Data\DataClasses;
use EduKSX\Core\Federation\AccountNotice;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Federation\ModuleAssignment;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Konto der Leitung einer abgebenden Schulgemeinde über EduKSX-Ident (#510 Paket 6h, UT6, UT12): Es entsteht mit der ersten Anmeldung, nur für
 * eine bestätigte, noch unbenutzte Bindung. Wer schon ein verknüpftes Konto der Gemeinde hat, behält es. Ein bisheriges Konto mit eigenem
 * Passwort sperrt die Registry mit der Übernahme, damit nie beide zugleich gelten (Auflage 1545).
 */
final class LeadAccounts
{
    /** Rolle, die nur die Leitung und nur aus EduKSX-Ident erhält */
    public const ROLE = 'primary_proposer';

    private const CLAIMED = 'transition.lead_claimed';

    /** Hinweis vor dem Anlegen; null = kein Konto. */
    public static function notice(ModuleAssignment $assignment): ?AccountNotice
    {
        $url = RegistrySettings::privacyUrl();
        if ($url === null || ! self::expected($assignment)) {
            return null;
        }
        $contact = RegistrySettings::contact();

        return new AccountNotice(
            purpose: 'Die Sekundarschule führt mit der Registry den Übertritt. Sie melden dort die Kinder, Klassen und Klassenlehrpersonen Ihrer Schulgemeinde. Ein bisheriges Konto in der Registry hat die Schule mit der Bestätigung Ihres Zugangs gesperrt. Ihr Name zeigt der Sekundarschule, wer für die Gemeinde zuständig ist und wer etwas bearbeitet hat. Die E-Mail-Adresse braucht sie für Mitteilungen zum Übertritt.',
            visibleTo: 'Personen der Sekundarschule, die den Übertritt bearbeiten oder Konten verwalten, soweit ihre Funktion es verlangt, weitere Personen mit einem Konto Ihrer Schulgemeinde und der technische Betrieb.',
            retention: 'Ihr Zugang endet mit dem Übertritt, spätestens Ende Juli. '.TeacherAccounts::DAYS.' Tage nach Ihrer letzten Anmeldung löscht die Registry dann Ihr Konto. Nachweise zu Ihren Bearbeitungen bleiben ohne Ihren Namen, solange sie nötig sind.',
            rights: 'Auskunft und Löschung verlangen Sie bei der zuständigen Stelle: '.$contact,
            correction: 'Name und Adresse stammen aus EduKSX-Ident und werden dort berichtigt. Zuständig für die Registry: '.$contact,
            privacyUrl: $url,
        );
    }

    /** Die Rolle der Leitung, nichts von der Sekundarschule, und es wartet eine Bindung? Die Gemeinde kennt der Core erst nach der Anmeldung. */
    public static function expected(ModuleAssignment $assignment): bool
    {
        return strtolower((string) $assignment->organizationId) === strtolower(Organization::id())
            && in_array(self::ROLE, $assignment->roles, true) && $assignment->platformRoles === []
            && array_diff($assignment->roles, [...AccessFunctions::PRIMARY_ROLES, AccessFunctions::TEACHER_ROLE]) === []
            && TeacherAccounts::active()
            && TransitionAccesses::usable(TransitionLeadBinding::query())->whereNull('user_id')->exists();
    }

    /** Neue Anmeldung: Bindung neu zuordnen. */
    public static function loggedIn(Request $request): void
    {
        $request->session()->forget(self::CLAIMED);
    }

    /**
     * Erste Anfrage nach der Anmeldung: Bindung aus dem Token dem Konto zuordnen. Zuweisung, Übertritt und Gemeinde müssen genau stimmen, und das
     * Konto gehört schon zu dieser Gemeinde oder ist eben erst ohne Gemeinde entstanden; dann wird es jetzt zum Konto der Gemeinde.
     *
     * @return bool true, wenn das Konto damit ein Konto der Gemeinde wurde
     */
    public static function claim(Request $request, User $user): bool
    {
        if ($request->session()->get(self::CLAIMED) === true || ! RoleModel::viaIdent($user)) {
            return false;
        }
        $request->session()->put(self::CLAIMED, true);
        if (! TeacherAccounts::active()) {
            return false;
        }
        $became = false;
        foreach (RoleModel::ownEntries($user, self::ROLE) as $entry) {
            $became = DB::transaction(fn (): bool => self::link($user, $entry)) || $became;
        }
        RoleModel::forgetView($user);

        return $became;
    }

    private static function link(User $user, ClaimEntry $entry): bool
    {
        $binding = TransitionAccesses::usable(TransitionLeadBinding::query())->whereNull('user_id')->where('assignment_id', strtolower($entry->assignment))->lockForUpdate()->first();
        $municipality = $binding?->municipality?->municipality;
        if ($binding === null || $municipality === null || $municipality->archived_at !== null || TransitionTokens::round($entry->scopes, $municipality, $entry->validUntil) === null) {
            return false;
        }
        // wer als Klassenlehrperson schon einen Zugang hat, bleibt dabei: Ein Konto hat genau eine Funktion im Übertritt
        $new = $user->isTransitionTeacher();
        if ($new ? TransitionAssignmentBinding::query()->where('user_id', $user->id)->exists() : $user->sending_municipality_id !== $municipality->id) {
            return false;
        }
        if ($new) {
            self::become($user, $municipality->id);
        }
        // auch bei einem schon früher verknüpften Konto: Seither gilt die Funktion der Leitung nur noch mit Bindung ({@see RoleModel})
        User::query()->whereKey($user->id)->whereNull('transition_linked_on')->toBase()->update(['transition_linked_on' => today()->toDateString()]);
        $binding->forceFill(['user_id' => $user->id])->save();
        SecurityLog::record('transition_access.lead_linked', Organization::id(), ['id' => $binding->id, 'municipality_id' => $municipality->id,
            'assignment_id' => $binding->assignment_id, 'user_id' => $user->id], actor: new Actor('user', $user->id));

        return $new;
    }

    /**
     * Das eben entstandene Konto wird zu dem der Gemeinde. Am Modell vorbei: Ein Wechsel von Rolle oder Gemeinde löste sonst die Verknüpfung, mit
     * der sich die Person gerade angemeldet hat, und ein eigenes Passwort hat sie nicht.
     */
    private static function become(User $user, string $municipalityId): void
    {
        $new = ['role' => User::PRIMARY_OFFICE, 'sending_municipality_id' => $municipalityId];
        $changes = array_map(fn (string $field): array => ['old' => $user->getAttribute($field), 'new' => $new[$field]], array_combine(array_keys($new), array_keys($new)));
        User::query()->whereKey($user->id)->toBase()->update($new + ['updated_at' => now()]);
        DataChanges::write('users', $user->id, 'updated', DataClasses::filterChanges('users', $changes), $user->organization_id);
        $user->refresh();
    }

    /**
     * Kennungen der Gemeinden im Übertritt, für die dieses Konto eine gültige Bindung hat, bei jeder Anfrage neu gelesen (Auflage 2119).
     *
     * @return list<string>
     */
    public static function boundMunicipalities(User $user): array
    {
        return array_values(TransitionScopeMunicipality::query()->whereIn('id', TransitionAccesses::usable(TransitionLeadBinding::query())->where('user_id', $user->id)
            ->select('transition_scope_municipality_id'))->pluck('reference')->all());
    }

    /**
     * Bisherige Konten der Gemeinde mit eigenem Passwort. Verknüpfte bleiben: Ihre Rollen kommen ohnehin nur aus EduKSX-Ident.
     *
     * @return Builder<User>
     */
    public static function local(string $municipalityId): Builder
    {
        return User::query()->where('sending_municipality_id', $municipalityId)->whereNull('ident_only_at')
            ->whereNotExists(fn ($q) => $q->from(Federation::TABLE)->whereRaw('account_id = cast(users.id as varchar)'));
    }

    /**
     * Konten, unter denen die Rechteverwaltung das bisherige der eingeladenen Person nennt; nach Name geordnet. Auch gesperrte, sonst liesse sich ein
     * solches später neben dem neuen wieder öffnen.
     *
     * @return Collection<int, User>
     */
    public static function candidates(string $municipalityId): Collection
    {
        return self::local($municipalityId)->where(fn (Builder $q) => $q->whereNull('lock_reason')->orWhere('lock_reason', '!=', IdentReturn::REPLACED))->orderBy('name')->orderBy('id')->get();
    }

    /**
     * Mit der Übernahme, in derselben Transaktion: das genannte Konto und jedes mit der eingeladenen Adresse sperren (Auflage 1545). Dieses gibt
     * seine Adresse frei und bleibt damit zu; jenes mit anderer Adresse lässt sich nach einer falschen Angabe wieder öffnen ({@see correctable()}).
     *
     * @return list<string> IDs der gesperrten Konten
     */
    public static function retireLocal(TransitionLeadInvitation $invitation, string $municipalityId): array
    {
        $by = $invitation->verified_by_id === null ? Actor::system() : new Actor('user', $invitation->verified_by_id);
        $old = self::local($municipalityId)->where(fn (Builder $q) => $q->where('id', $invitation->replaces_user_id)->orWhereRaw('lower(email) = ?', [$invitation->email]))
            ->orderBy('id')->lockForUpdate()->get();
        foreach ($old as $user) {
            $same = mb_strtolower($user->email) === $invitation->email;
            // immer ab heute: Mit der Sperre beginnt die Frist bis zum Löschen. War der Zugang ausgesetzt, bleibt er es bei einer anderen Adresse:
            // Verwechselt ersetzt ihn nur die nächste Einladung, wie zuvor
            $user->forceFill(['disabled_at' => now(), 'lock_reason' => IdentReturn::REPLACED] + ($same ? ['primary_access_paused_at' => null] : []))->save();
            app(AccountAdministration::class)->endSessions($user);
            AccountLog::log('account.disabled', $user->organization_id, $by, ['user_id' => $user->id, 'via' => 'transition', 'lock_reason' => IdentReturn::REPLACED]);
            if ($same) {
                IdentReplacement::releaseAddress($user->id, $invitation->email);
            } else {
                // so fällt eine falsche Angabe auf, solange sie sich noch berichtigen lässt
                DB::afterCommit(fn () => AccountAdministration::notify($user, new AccountNoticeMail('primary_replaced', $user->name, dueOn: self::erasedOn($user)?->format('d.m.Y'))));
            }
        }

        return array_values($old->map(fn (User $user): string => $user->id)->all());
    }

    /** Tag, ab dem die Registry ein ersetztes Konto löscht; sonst null. */
    public static function erasedOn(User $user): ?CarbonImmutable
    {
        return self::isReplaced($user) && $user->isPrimaryOffice() && $user->disabled_at !== null ? CarbonImmutable::instance($user->disabled_at)->addDays(TeacherAccounts::DAYS + 1)->startOfDay() : null;
    }

    /**
     * Falsch genannt: Ein ersetztes Konto mit eigener Adresse öffnet die Kontoverwaltung wieder, solange es besteht. Hat das neue Konto die Adresse
     * übernommen, gehört es sicher derselben Person und bleibt zu.
     */
    public static function correctable(User $user): bool
    {
        return self::isReplaced($user) && $user->isPrimaryOffice() && $user->primary_access_paused_at === null && ! $user->isIdentOnly() && ! IdentReplacement::isReleasedAddress($user->email);
    }

    /** Mit einer früheren Übernahme gesperrt: Die Person kann mit ihrem Konto bei EduKSX-Ident wieder eingeladen werden. */
    public static function isReplaced(User $user): bool
    {
        return ! $user->isActive() && $user->lock_reason === IdentReturn::REPLACED;
    }

    /** Meldet sich die Leitung mit der Adresse eines ersetzten Kontos an, gibt dieses sie frei; sie ist je Schule eindeutig. */
    public static function releaseAddress(string $email): void
    {
        $old = User::query()->whereNotNull('sending_municipality_id')->where('lock_reason', IdentReturn::REPLACED)->whereRaw('lower(email) = ?', [$email])->lockForUpdate()->first();
        if ($old !== null) {
            IdentReplacement::releaseAddress($old->id, $email);
        }
    }

    /**
     * Konto ohne Zugang löschen, 30 Tage nach der letzten Anmeldung (UT12), nur wenn es mit einem Zugang im Übertritt entstanden ist. Ein bei der
     * Übernahme ersetztes ebenso lange nach der Sperre, auch wenn EduKSX-Ident die Schule führt (Auflage 2145).
     */
    public static function prune(): int
    {
        $ended = fn (): Builder => User::query()->where('organization_id', Organization::id())->whereNotNull('sending_municipality_id')->whereNotNull('ident_only_at')->whereNotNull('transition_linked_on')
            ->whereNotIn('id', TransitionLeadBinding::query()->whereNotNull('user_id')->select('user_id'))
            ->where('last_login_on', '<', today()->subDays(TeacherAccounts::DAYS)->toDateString());
        $replaced = fn (): Builder => User::query()->where('organization_id', Organization::id())->whereNotNull('sending_municipality_id')->where('lock_reason', IdentReturn::REPLACED)
            ->where('disabled_at', '<', today()->subDays(TeacherAccounts::DAYS));

        return self::erase($ended, 'transition_ended') + self::erase($replaced, 'transition_replaced');
    }

    /** @param  Closure(): Builder<User>  $due */
    private static function erase(Closure $due, string $via): int
    {
        $count = 0;
        foreach ($due()->orderBy('id')->pluck('id') as $id) {
            $count += DB::transaction(function () use ($due, $id, $via): int {
                // unter Sperre erneut geprüft: Es kann eben angemeldet oder wieder geöffnet sein
                $user = $due()->whereKey($id)->lockForUpdate()->first();

                return $user instanceof User && AccountDeletion::delete($user, 'account.deleted', ['via' => $via], Actor::system()) ? 1 : 0;
            });
        }

        return $count;
    }
}
