<?php

namespace App\Access\Ident;

use App\Access\AccessFunctions;
use App\Access\AccountAdministration;
use App\Access\AccountLog;
use App\Access\AccountRights;
use App\Access\RoleModel;
use App\Mail\AccountNoticeMail;
use App\Models\User;
use App\Testing\TestMode;
use Carbon\CarbonImmutable;
use EduKSX\Core\Access\DormantAssignments;
use EduKSX\Core\Access\LinkManagement;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Federation\FederationFailed;
use EduKSX\Core\Federation\IdentityLinks;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Verknüpfungen der Konten mit EduKSX-Ident (#430): anzeigen, lösen und nach dem Lösen durch die Verwaltung wieder
 * freigeben (#442, KONZEPT-ANMELDUNG §4a VK4). Angelegt werden sie nur im Ablauf des Core (FederatedLogin), nach
 * Passwort und zweitem Faktor. Auf der Kontoseite löst und gibt frei: LinkManagement des Core, mit den Regeln aus
 * {@see managementProblem()}.
 */
final class IdentLinks
{
    /** VK14, Auflage 1442 */
    public const RELEASE_BY_OTHER = 'Sie haben dieses Konto geändert oder behalten, darum gibt eine andere Person der Administration die neue Verknüpfung frei. Gibt es keine, geht es per Befehl mit Auftragsreferenz (registry:ident-freigeben).';

    /** VK5: kein anderer Weg zur Anmeldung */
    public const ONLY_LOGIN = 'Dieses Konto hat kein eigenes Passwort; die Verknüpfung mit EduKSX-Ident ist seine einzige Anmeldung. Umstellen geht nur auf dem Server, mit schriftlichem Auftrag der Schule (registry:ident-konto-umstellen).';

    /** Seite im Personenmenü zeigen: wenn die Anbindung an ist oder noch eine Verknüpfung, Sperre, ruhende Funktion oder Angabe zum Öffnen von Hand besteht (1380, 1472). */
    public static function visible(User $user): bool
    {
        return (IdentLogin::enabled() && ! $user->is_test_persona && (! $user->isPrimaryOffice() || RoleModel::withoutRealData())) || IdentityLinks::isLinked($user->id)
            || DB::table(IdentityLinks::BLOCKS)->where('account_id', $user->id)->exists()
            || (RoleModel::active() && DormantAssignments::of($user->id) !== []) || IdentReturn::hasTraces($user);
    }

    /**
     * Verknüpfungen des Kontos für die Person selbst, mit allen gespeicherten Angaben (Auskunft, Auflage 1303).
     *
     * @return list<array{issuer: string, subject: string, linked_at: string}>
     */
    public static function of(User $user): array
    {
        return array_values(DB::table(Federation::TABLE)->where('account_id', $user->id)->orderBy('linked_at')->get(['issuer', 'subject', 'linked_at'])
            ->map(fn (object $row): array => [
                'issuer' => (string) $row->issuer,
                'subject' => (string) $row->subject,
                'linked_at' => Carbon::parse((string) $row->linked_at)->toDateString(),
            ])->all());
    }

    /**
     * Hat die letzte Änderung am Konto die Verknüpfung überholt (Auflagen 1301, 1302)? Neue E-Mail-Adresse, zweiter
     * Faktor zurückgesetzt, Wechsel in die Primar-Verwaltung oder zurück, andere Gemeinde (#433). Damit löst die Administration auch die Verknüpfung
     * eines verlorenen Kontos bei Ident; bei geschützten Konten nur der Befehl mit Auftragsreferenz.
     */
    public static function outdated(User $user): bool
    {
        return $user->wasChanged('email')
            || ($user->wasChanged('two_factor_confirmed_at') && $user->two_factor_confirmed_at === null)
            || $user->wasChanged('sending_municipality_id')
            || ($user->wasChanged('role') && $user->isPrimaryOffice() !== in_array($user->getOriginal('role'), User::PRIMARY_OFFICE_ROLES, true));
    }

    /**
     * Stand der Verknüpfung, ohne Kennung aus Ident: beim eingerichteten Anbieter, bei ausgeschalteter Anbindung was noch
     * gespeichert ist.
     *
     * @return array{linked_at: string|null, blocked_at: string|null, released_until: string|null}
     */
    public static function state(User $user): array
    {
        $issuer = IdentLogin::enabled() ? Federation::provider(IdentLogin::PROVIDER)?->issuer : null;
        $rows = fn (string $table): QueryBuilder => DB::table($table)->where('account_id', $user->id)->when($issuer !== null, fn (QueryBuilder $q) => $q->where('issuer', $issuer));
        $linked = $rows(Federation::TABLE)->orderByDesc('linked_at')->value('linked_at');
        $block = $rows(IdentityLinks::BLOCKS)->orderByDesc('blocked_at')->first(['blocked_at', 'released_until', 'released_to_id']);
        $released = $block?->released_until !== null ? Carbon::parse((string) $block->released_until) : null;

        return [
            'linked_at' => is_string($linked) ? Carbon::parse($linked)->toDateString() : null,
            'blocked_at' => $block !== null ? Carbon::parse((string) $block->blocked_at)->toDateString() : null,
            // abgelaufen zählt wie nicht freigegeben
            'released_until' => $released?->isFuture() === true ? $released->format('d.m.Y, H:i') : null,
            // für ein anderes Konto freigegeben: Mit diesem lässt sich dann nicht verknüpfen (VK4 d, #477)
            'released_elsewhere' => $released?->isFuture() === true && $block->released_to_id !== null,
        ];
    }

    /**
     * Bis wann entsteht für eine gelöste Identität kein neues Konto? Für die Person selbst (Auskunft, VK4, 1455); null ohne Verweis.
     */
    public static function identityBlockedUntil(User $user): ?string
    {
        $until = array_filter(array_column(IdentityLinks::blocksOf($user->id), 'identity_until'));

        return $until === [] ? null : Carbon::parse(max($until))->toDateString();
    }

    /**
     * Ruhende Funktionen des Kontos für die eigene Seite (Auskunft, Auflage 1380).
     *
     * @return list<array{label: string, since: string, until: string|null}>
     */
    public static function dormant(User $user): array
    {
        return array_map(fn (array $row): array => [
            'label' => AccessFunctions::label((string) $row['role']),
            // gespeichert in UTC, der Tag gilt in Ortszeit
            'since' => Carbon::instance($row['dormant_at'])->setTimezone(config('app.timezone'))->toDateString(),
            // endet um Mitternacht Ortszeit; in UTC ist das noch der letzte gültige Tag
            'until' => $row['valid_until']?->format('Y-m-d'),
        ], DormantAssignments::of($user->id));
    }

    /**
     * Stand für die Kontoseite der Administration; null bei ausgeschalteter Anbindung und bei Konten, die sich nie mit
     * Ident anmelden, solange nichts gespeichert ist.
     *
     * @return array<string, mixed>|null
     */
    public static function managed(User $manager, User $target): ?array
    {
        $state = self::state($target);
        if (! IdentLogin::enabled() || ($target->is_test_persona && $state['linked_at'] === null && $state['blocked_at'] === null)) {
            return null;
        }

        $changed = in_array(strtolower($manager->id), array_map(strtolower(...), self::changedByIds($target)), true);

        $problem = self::managementProblem($manager, $target);

        return $state + [
            'problem' => $problem,
            'release_problem' => $changed ? self::RELEASE_BY_OTHER : null,
        ] + IdentReplacement::managed($manager, $target, $state['blocked_at'] !== null && $problem === null && ! $changed && $target->isActive());
    }

    /**
     * Warum darf diese Person die Verknüpfung des Kontos nicht lösen oder freigeben (VK6)? null = sie darf. Die frische
     * Bestätigung mit dem zweiten Faktor prüfen Route und Core.
     */
    public static function managementProblem(User $manager, User $target): ?string
    {
        return match (true) {
            ! AccountRights::has($manager, 'users.manage') => 'Dafür fehlt Ihnen das Recht.',
            $target->isIdentOnly() => self::ONLY_LOGIN,
            $manager->is($target) && $target->hasProtectedRights() => 'Eigenes, geschütztes Konto: Eine neue Verknüpfung gibt nur der Betrieb frei, per Befehl mit Auftragsreferenz (registry:ident-freigeben). Selbst lösen können Sie im Personenmenü.',
            $manager->is($target) => 'Beim eigenen Konto löst und gibt frei nur eine andere Person der Administration. Selbst lösen können Sie im Personenmenü.',
            $target->hasProtectedRights() => 'Geschütztes Konto: Verknüpfung lösen und freigeben nur per Befehl mit Auftragsreferenz (registry:konto-anlegen, registry:ident-freigeben).',
            IdentAbsence::pauses($target) => 'Der Zugang ruht nach dem Bestandsabgleich mit EduKSX-Ident. Bitte zuerst klären, ob das Konto dort noch besteht; ein weiterer Abgleich hebt die Ruhe auf oder bestätigt sie.',
            $target->ident_held === IdentHeld::DELETE => 'EduKSX-Ident hat dieses Konto als gelöscht gemeldet. Bitte zuerst unter «Löschen» entscheiden.',
            IdentReturn::lockedByIdent($target) => AccountAdministration::LOCKED_BY_IDENT,   // ohne Verknüpfung öffnete sie nie mehr
            default => TestMode::denial($manager, $target, 'two_factor'),
        };
    }

    /**
     * Neue Verknüpfung per Befehl freigeben, für geschützte (#442) und von der Administration geänderte Konten (1442); false, wenn nichts gesperrt ist. Sonst gilt
     * der Weg über die Kontoseite.
     *
     * @param  User|null  $person  erteilt den Auftrag und steht im Protokoll; null nur, wenn es keine solche Person gibt ({@see mandators()})
     *
     * @throws FederationFailed `release_by_other`, wenn diese Person das Konto geändert hat (VK14)
     */
    public static function releaseByCommand(User $user, ?User $person, string $reason): bool
    {
        $issuer = Federation::provider(IdentLogin::PROVIDER)?->issuer;
        $released = DB::transaction(function () use ($user, $person, $issuer, $reason): bool {
            if ($issuer === null || ! IdentityLinks::release($issuer, $user->id, CarbonImmutable::now()->addDays(LinkManagement::RELEASE_DAYS), $person->id ?? 'console')) {
                return false;
            }
            AccountLog::log('identity.relink_released', $user->organization_id, $person !== null ? new Actor('user', $person->id) : null, ['provider' => IdentLogin::PROVIDER, 'user_id' => $user->id, 'via' => 'command'], $reason);

            return true;
        });
        if ($released) {
            self::notify($user, 'released');
        }

        return $released;
    }

    /**
     * Wer auf dem Server den Auftrag zu diesem Konto erteilen kann (VK14): andere aktive Konten der Verwaltung Sek. Ob die Person dafür
     * zuständig ist, prüft der Betrieb am schriftlichen Auftrag: Funktionen aus Ident sind auf dem Server nicht bekannt.
     *
     * @return Builder<User>
     */
    public static function mandators(User $target): Builder
    {
        return AccountRights::staffAccounts()->inUse()->whereKeyNot($target->id);
    }

    /** Ist das Konto verknüpft oder eine neue Verknüpfung gesperrt? Dann nennt auch der Server, wer eine Änderung beauftragt (VK14). */
    public static function needsMandator(User $user): bool
    {
        return IdentityLinks::isLinked($user->id) || DB::table(IdentityLinks::BLOCKS)->where('account_id', $user->id)->exists();
    }

    /** Auf dem Server geändert: Wer es beauftragt hat, gibt die neue Verknüpfung nicht frei (VK14 a). In der Transaktion der Änderung. */
    public static function noteMandator(User $user, User $person): void
    {
        foreach (array_keys(IdentityLinks::blocks($user->id)) as $issuer) {
            IdentityLinks::block((string) $issuer, $user->id, $person->id, involved: [$person->id]);
        }
    }

    /**
     * Personen, die das Konto geändert haben, fallen für die Freigabe weg.
     *
     * @return Builder<User>
     */
    public static function releasers(User $target): Builder
    {
        return self::mandators($target)->whereKeyNot(self::changedByIds($target));
    }

    /** Erteilte Freigabe samt genanntem Konto und offenen Entscheiden zurücknehmen (#477); die Sperre bleibt. Auch wenn das Konto gesperrt wird (Auflage 1336). */
    public static function withdrawRelease(User $user): int
    {
        return IdentReplacement::withdraw($user);
    }

    /**
     * Person benachrichtigen (VK4), wenn die Verwaltung gelöst oder freigegeben hat.
     *
     * @param  'unlinked'|'released'  $change
     */
    public static function notify(User $user, string $change): void
    {
        Mail::to($user->email)->queue(new AccountNoticeMail($change === 'released' ? 'ident_released' : 'ident_unlinked_by_admin', $user->name));
    }

    /**
     * Alle Verknüpfungen des Kontos lösen, festhalten und der Person melden; ohne Verknüpfung geschieht nichts. Die
     * Sitzungen enden sofort (KONZEPT-ANMELDUNG §4a, VK5): alle des Kontos, weil gespeichert nicht erkennbar ist, welche
     * über Ident begonnen haben.
     *
     * Löst nicht die Person selbst, ist das Neuverknüpfen gesperrt, bis die Verwaltung es freigibt (VK4, Auflage 1335).
     * Eine bestehende Sperre bleibt in jedem Fall (Auflage 1336); eine schon erteilte Freigabe verfällt mit einer solchen
     * Änderung, weil sie für den Stand davor galt.
     *
     * Hat eine andere Person das Konto geändert, gibt sie die neue Verknüpfung nicht selbst frei (VK14, Auflage 1442); das gilt
     * auch, wenn nur noch die Sperre besteht. Ebenso, wer nach einer gemeldeten Löschung «Behalten» entscheidet (VK14 c).
     *
     * Ruht der Zugang nach dem Bestandsabgleich, wird das Konto dabei gesperrt.
     *
     * @param  Actor|null  $actor  null = Folge einer Änderung am Konto
     * @param  string|null  $via  Anlass fürs Protokoll; null = nach der handelnden Person
     * @param  string|null  $keepSession  laufende Sitzung der Person, wenn sie mit dem Passwort begonnen hat
     */
    public static function dissolve(User $user, ?Actor $actor = null, ?string $keepSession = null, ?string $via = null): bool
    {
        $own = $actor?->id === $user->id;
        $changedBy = match (true) {
            $actor === null => self::changedBy($user),
            in_array($via, ['kept', 'converted'], true) => $actor->id,   // «Behalten» und Umstellen sind Anlässe wie eine Änderung (VK14 a, c)
            default => null,
        };
        // Wer gelöst oder den Anlass gegeben hat, entscheidet später nicht (VK4 b); null = nicht bekannt, dann niemand aus der Administration
        $by = $changedBy ?? ($actor?->type === 'user' ? $actor->id : null);
        $involved = $by !== null ? [$by] : null;
        // Ohne Verknüpfung fragt der Bestandsabgleich nicht mehr nach und die Ruhe fiele weg (#431)
        $paused = ! $own && $via !== 'kept' && IdentAbsence::pauses($user);
        // alles oder nichts: Scheitert das Beenden der Sitzungen, bleibt die Verknüpfung (Auflage 1334)
        $dissolved = DB::transaction(function () use ($user, $actor, $keepSession, $via, $own, $paused, $changedBy, $involved): bool {
            // nicht IdentityLinks::forgetAccount(): das hebt auch die Sperre auf
            // zuerst: wartet auf ein gleichzeitiges Verknüpfen mit dieser Freigabe, dessen Zeile danach sichtbar ist
            $withdrawn = $own ? 0 : self::withdrawRelease($user);
            $links = DB::table(Federation::TABLE)->where('account_id', $user->id)->lockForUpdate()->get(['id', 'issuer', 'subject']);
            if ($changedBy !== null) {
                foreach (array_keys(IdentityLinks::blocks($user->id)) as $issuer) {
                    IdentityLinks::block((string) $issuer, $user->id, $changedBy, involved: $involved);
                }
            }
            $by = $actor ?? ($changedBy !== null ? new Actor('user', $changedBy) : Actor::system());
            $cause = array_filter(['cause' => match (true) {
                $actor === null => self::cause($user),
                $via === 'kept' => LinkManagement::KEPT,
                $via === 'converted' => LinkManagement::PASSWORD_LOGIN,
                default => null,
            }]);
            if ($links->isEmpty()) {
                if ($withdrawn > 0) {
                    AccountLog::log('identity.release_withdrawn', $user->organization_id, $by, ['provider' => IdentLogin::PROVIDER, 'user_id' => $user->id, 'via' => 'account_changed'] + $cause);
                }

                return false;
            }
            foreach ($links as $link) {
                IdentityLinks::drop((string) $link->id);   // meldet es dem Core, der Sperren aus Ident behält (Core #442)
                if (! $own) {
                    // mit der Identität: Sie passt danach nur noch zu diesem Konto, auch nach der Freigabe (VK4 a, 1444); gespeichert wird nur ein HMAC
                    IdentityLinks::block((string) $link->issuer, $user->id, $changedBy, (string) $link->subject, involved: $involved);
                }
            }
            if (IdentRoles::enabled()) {
                // Rechte in Ident unbekannt: Die Löschung braucht weiter eine zweite Person (Auflagen 1340, 1382)
                User::query()->whereKey($user->id)->toBase()->update(['protected_at' => now()]);
            }
            if ($paused && ! IdentAccounts::block($user->id)) {
                throw ValidationException::withMessages(['account' => 'Der Zugang ruht, und es ist das letzte Konto mit Administration. Bitte zuerst ein weiteres anlegen.']);
            }
            app(AccountAdministration::class)->endSessions($user, $keepSession);
            AccountLog::log('identity.unlinked', $user->organization_id, $by, [
                'provider' => IdentLogin::PROVIDER,
                'user_id' => $user->id,
                'via' => $via ?? ($actor === null ? 'account_changed' : 'self'),
            ] + $cause);

            return true;
        });
        if (! $dissolved) {
            return false;
        }
        // bei einer neuen E-Mail-Adresse an die bisherige, die noch zur verknüpften Person gehört
        Mail::to((string) $user->getOriginal('email'))->queue((new AccountNoticeMail($own ? 'ident_unlinked' : 'ident_unlinked_by_admin', $user->name))->afterCommit());

        return true;
    }

    /** Besteht eine Sperre, weil eine andere Person das Konto geändert hat (VK14)? */
    public static function changedByOther(User $user): bool
    {
        return self::changedByIds($user) !== [];
    }

    /** @return list<string> Konten der Personen, die das Konto seit der Sperre oder mit ihr geändert haben */
    private static function changedByIds(User $user): array
    {
        $lists = DB::table(IdentityLinks::BLOCKS)->where('account_id', $user->id)->whereNotNull('triggered_by_ids')->pluck('triggered_by_ids');

        return array_values(array_filter($lists->flatMap(fn (mixed $ids): array => (array) json_decode((string) $ids, true))->all(), is_string(...)));
    }

    /** Anlass fürs Protokoll (VK14); null = keine Änderung an diesem Modell */
    private static function cause(User $user): ?string
    {
        return match (true) {
            $user->wasChanged('email') => LinkManagement::EMAIL_CHANGED,
            $user->wasChanged('two_factor_confirmed_at') => LinkManagement::SECOND_FACTOR_RESET,
            $user->wasChanged('sending_municipality_id') => 'municipality_changed',
            $user->wasChanged('role') => 'primary_administration_changed',
            default => null,
        };
    }

    /** Andere angemeldete Person, die das Konto gerade ändert; null bei der Person selbst, auf dem Server und im Hintergrund. */
    private static function changedBy(User $user): ?string
    {
        $by = auth()->user();

        return $by instanceof User && ! $by->is($user) ? $by->id : null;
    }
}
