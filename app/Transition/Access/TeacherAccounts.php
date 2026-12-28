<?php

namespace App\Transition\Access;

use App\Access\AccessFunctions;
use App\Access\AccountAdministration;
use App\Access\AccountDeletion;
use App\Access\AccountLog;
use App\Access\Ident\IdentLogin;
use App\Access\RoleModel;
use App\Models\TransitionAssignmentBinding;
use App\Models\User;
use App\Support\Organization;
use App\Support\RegistrySettings;
use App\Testing\TestMode;
use App\Transition\TransitionReporting;
use App\Transition\TransitionTokens;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Federation\AccountNotice;
use EduKSX\Core\Federation\ModuleAssignment;
use EduKSX\Core\Http\Middleware\SessionTimeout;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Konto und Sitzung der abgebenden Klassenlehrperson über EduKSX-Ident (#510 Paket 6g, KONZEPT-IDENT UT12). Das Konto entsteht mit der ersten
 * Anmeldung, nur für eine bestätigte, noch unbenutzte Bindung, gibt für sich allein kein Recht und steht in keiner Auswahl der Schule.
 * Zugang gibt bei jeder Anfrage nur beides zusammen: das Token mit Übertritt und Klasse und die gültige Bindung in der Registry (Auflage 2119).
 */
final class TeacherAccounts
{
    public const RIGHT = 'transition_classes.write_own';

    /** Tage nach der letzten Anmeldung, bis ein Konto ohne Zugang gelöscht wird (UT12, BA8) */
    public const DAYS = 30;

    /** Bindungen seit der letzten Anmeldung zugeordnet */
    private const CLAIMED = 'transition.account_claimed';

    private const SEEN = 'transition.account_seen_at';

    private const CLASS_ID = 'transition.account_class_id';

    /** Nach dem Ausschalten und in Umgebungen ohne Freigabe gibt es keinen Zugang. */
    public static function active(): bool
    {
        return TransitionCodes::wanted() && TransitionReporting::allowed();
    }

    /** Hinweis vor dem Anlegen; null = kein Konto. */
    public static function notice(ModuleAssignment $assignment): ?AccountNotice
    {
        $url = RegistrySettings::privacyUrl();
        if ($url === null || ! self::expected($assignment)) {
            return null;
        }
        $contact = RegistrySettings::contact();

        return new AccountNotice(
            purpose: 'Die Sekundarschule führt mit der Registry den Übertritt. Sie bearbeiten dort die Übertrittsformulare Ihrer Klasse. Name und E-Mail-Adresse zeigen Ihnen, mit welchem Konto Sie angemeldet sind, und unterscheiden es von anderen. Wer etwas bearbeitet hat, hält die Registry mit der Kennung des Kontos fest.',
            visibleTo: 'Personen der Sekundarschule, die den Übertritt bearbeiten, soweit ihre Funktion es verlangt, und der technische Betrieb.',
            retention: 'Ihr Zugang endet mit dem Übertritt, spätestens Ende Juli. '.self::DAYS.' Tage nach Ihrer letzten Anmeldung löscht die Registry dann Ihr Konto. Nachweise zu Ihren Bearbeitungen bleiben ohne Ihren Namen, solange sie nötig sind. Ihre Schulgemeinde hat Sie zudem als Klassenlehrperson gemeldet; dieser Eintrag hat eine eigene Frist, auch dazu gibt die Schule Auskunft.',
            rights: 'Ihre gespeicherten Angaben sehen Sie nach der Anmeldung unter «Meine Angaben». Auskunft und Löschung verlangen Sie bei der zuständigen Stelle: '.$contact,
            correction: 'Name und Adresse stammen aus EduKSX-Ident und werden dort berichtigt. Zuständig für die Registry: '.$contact,
            privacyUrl: $url,
        );
    }

    /**
     * Konto anlegen, in der Transaktion des Core, der es gleich danach verknüpft. Auch für die Leitung einer abgebenden Gemeinde: Ihre Gemeinde
     * nennt erst das Token nach der Anmeldung, bis dahin ist es ein Konto ohne Recht ({@see LeadAccounts::claim()}).
     *
     * @param  array<string, ?string>  $profile
     */
    public static function create(#[\SensitiveParameter] array $profile, ModuleAssignment $assignment): ?User
    {
        $name = trim((string) ($profile['name'] ?? ''));
        $email = Str::lower(trim((string) ($profile['email'] ?? '')));
        $lead = LeadAccounts::expected($assignment);
        if (RegistrySettings::privacyUrl() === null || (! $lead && ! self::expected($assignment)) || $name === '' || mb_strlen($name) > 120) {
            return null;
        }
        if ($lead) {
            LeadAccounts::releaseAddress($email);
        }
        if (! self::usableEmail($email)) {
            return null;
        }
        $user = new User;
        $user->forceFill([
            'name' => $name,
            'email' => $email,
            'password' => AccountAdministration::unusablePassword(),
            'role' => User::TRANSITION_TEACHER,
            'ident_only_at' => now(),
        ])->save();
        AccountLog::log('account.created', $user->organization_id, Actor::system(), ['user_id' => $user->id, 'via' => IdentLogin::PROVIDER, 'area' => 'transition']);

        return $user;
    }

    /** Neue Anmeldung: Bindungen neu zuordnen, eine Sitzung mit Link endet. */
    public static function loggedIn(Request $request): void
    {
        $request->session()->forget([self::CLAIMED, self::CLASS_ID, TransitionSession::KEY, TransitionSession::PENDING]);
        $request->session()->put(self::SEEN, now()->getTimestamp());
    }

    /**
     * Erste Anfrage nach der Anmeldung: Bindungen aus dem Token dem Konto zuordnen. Das erste Mal muss die Kennung der Zuweisung stimmen. Hat
     * EduKSX-Ident sie seither ausgetauscht, gibt es keinen Zugang; die Rechteverwaltung bestätigt dann neu. Danach zählen Konto und Klasse.
     */
    public static function claim(Request $request, User $user): void
    {
        if ($request->session()->get(self::CLAIMED) === true || ! RoleModel::viaIdent($user)) {
            return;
        }
        $request->session()->put(self::CLAIMED, true);
        if (! self::active()) {
            return;
        }
        foreach (RoleModel::ownEntries($user, AccessFunctions::TEACHER_ROLE) as $entry) {
            $class = TransitionTokens::teacherClass($entry->scopes, $entry->validUntil);
            if ($class === null) {
                continue;
            }
            DB::transaction(function () use ($user, $entry, $class): void {
                $binding = TransitionAccesses::usable(TransitionAssignmentBinding::query())->whereNull('user_id')
                    ->where('transition_scope_class_id', $class->id)->where('assignment_id', strtolower($entry->assignment))->lockForUpdate()->first();
                if ($binding === null) {
                    return;
                }
                $binding->forceFill(['user_id' => $user->id])->save();
                User::query()->whereKey($user->id)->whereNull('transition_linked_on')->toBase()->update(['transition_linked_on' => today()->toDateString()]);
                SecurityLog::record('transition_access.teacher_linked', Organization::id(), ['id' => $binding->id, 'class_id' => $binding->transition_class_id,
                    'teacher_id' => $binding->transition_teacher_id, 'assignment_id' => $binding->assignment_id, 'user_id' => $user->id], actor: new Actor('user', $user->id));
            });
        }
        RoleModel::forgetView($user);
    }

    /** Angemeldet, hatte aber nie einen Zugang? Unabhängig von der Sitzung, in der das Konto entstand (Auflage 2135). */
    public static function discardable(Request $request, User $user): bool
    {
        return $request->session()->get(self::CLAIMED) === true && User::query()->whereKey($user->id)->whereNull('transition_linked_on')->exists()
            && ! TransitionAssignmentBinding::query()->where('user_id', $user->id)->exists();
    }

    /** Nichts aufbewahren. Die Sitzung beendet die aufrufende Stelle vorher. */
    public static function discard(User $user): bool
    {
        return AccountDeletion::delete($user, 'account.deleted', ['via' => 'transition_without_access'], Actor::system());
    }

    /** Leerlauf oder Höchstdauer wie bei der Sitzung mit einem Link (Auflage 7)? */
    public static function expired(Request $request): bool
    {
        $now = now()->getTimestamp();

        return $now - (int) $request->session()->get(self::SEEN, 0) > 60 * (int) config('registry.access.idle_minutes', 30)
            || $now - (int) $request->session()->get(SessionTimeout::STARTED, $now) > 60 * (int) config('registry.access.absolute_minutes', 240);
    }

    public static function seen(Request $request): void
    {
        $request->session()->put(self::SEEN, now()->getTimestamp());
    }

    /**
     * Zugänge dieser Sitzung, bei jeder Anfrage aus Token und Bindung; nach Klasse geordnet.
     *
     * @return Collection<int, TransitionAssignmentBinding>
     */
    public static function bindings(User $user): Collection
    {
        if (! self::active()) {
            return collect();
        }

        return RoleModel::teacherBindings($user)->sortBy(fn (TransitionAssignmentBinding $binding): string => $binding->transitionClass->name.$binding->id)->values();
    }

    /** Gewählte Klasse, sonst die erste. */
    public static function access(Request $request, User $user): ?TeacherAccess
    {
        $bindings = self::bindings($user);
        $binding = $bindings->firstWhere('transition_class_id', $request->session()->get(self::CLASS_ID)) ?? $bindings->first();

        return $binding === null ? null : TeacherAccess::byAccount($binding, $user);
    }

    public static function choose(Request $request, User $user, string $classId): bool
    {
        if (! self::bindings($user)->contains('transition_class_id', $classId)) {
            return false;
        }
        $request->session()->put(self::CLASS_ID, $classId);

        return true;
    }

    /** @return list<string> Klassen im Übertritt mit gültiger Bindung dieses Kontos */
    public static function boundClasses(User $user): array
    {
        return array_values(TransitionAccesses::usable(TransitionAssignmentBinding::query())->where('user_id', $user->id)->pluck('transition_scope_class_id')->all());
    }

    /**
     * Konto ohne Zugang löschen, 30 Tage nach der letzten Anmeldung, am Folgetag, wenn es nie einen hatte (Fenster vor «Weiter» geschlossen).
     * Gesperrte Bindungen nach dem Zurückspielen zählen als Zugang.
     */
    public static function prune(): int
    {
        $count = 0;
        $before = today()->subDays(self::DAYS)->toDateString();
        $due = fn (): Builder => User::query()->where('organization_id', Organization::id())->transitionTeachers()
            ->whereNotIn('id', TransitionAssignmentBinding::query()->whereNotNull('user_id')->select('user_id'))
            ->where(fn (Builder $q) => $q->where(fn (Builder $q) => $q->whereNull('transition_linked_on')->where('created_at', '<', now()->subDay()))->orWhere('last_login_on', '<', $before)->orWhere(fn (Builder $q) => $q->whereNull('last_login_on')->where('created_at', '<', $before)));
        foreach ($due()->orderBy('id')->get() as $user) {
            $count += AccountDeletion::delete($user, 'account.deleted', ['via' => 'transition_ended'], Actor::system()) ? 1 : 0;
        }

        return $count;
    }

    /** Genau die Rolle der abgebenden Lehrperson, und es wartet eine Bindung? Die Klasse kennt der Core erst nach der Anmeldung ({@see claim()}). */
    private static function expected(ModuleAssignment $assignment): bool
    {
        return strtolower((string) $assignment->organizationId) === strtolower(Organization::id())
            && array_values(array_unique($assignment->roles)) === [AccessFunctions::TEACHER_ROLE] && $assignment->platformRoles === []
            && self::active()
            && TransitionAccesses::usable(TransitionAssignmentBinding::query())->whereNull('user_id')->exists();
    }

    /** Die Adresse kommt aus EduKSX-Ident und gehört zur abgebenden Gemeinde: keine Prüfung gegen die Domains der Schule. */
    private static function usableEmail(string $email): bool
    {
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false && mb_strlen($email) <= 254 && ! TestMode::inPersonaDomain($email)
            && ! User::query()->whereRaw('lower(email) = ?', [$email])->exists();
    }
}
