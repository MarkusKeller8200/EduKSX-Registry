<?php

namespace App\Access\Ident;

use App\Access\AccessFunctions;
use App\Access\AccountLog;
use App\Access\AuditHoldArea;
use App\Access\EmergencyAccounts;
use App\Access\RoleModel;
use App\Access\RoleRequests;
use App\Mail\IdentHandoverMail;
use App\Models\User;
use App\Support\Organization;
use Carbon\CarbonImmutable;
use EduKSX\Core\Access\AccessAdmin;
use EduKSX\Core\Access\AccessState;
use EduKSX\Core\Access\Assignments;
use EduKSX\Core\Access\AuditHolds;
use EduKSX\Core\Access\DormantAssignments;
use EduKSX\Core\Access\IdentAccessClient;
use EduKSX\Core\Access\IdentAccessFailed;
use EduKSX\Core\Access\IdentTransitions;
use EduKSX\Core\Data\Actor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use LogicException;

/**
 * Die Schule EduKSX-Ident zuordnen und den Weg zurück (#433, Plan 433 Abschnitt 3; Architektur KONZEPT-ROLLEN MX9, MX19).
 *
 * Der Organisations-Admin prüft auf der Seite, wer seine Rolle verliert, und bestätigt die Anzahl. Ausgeführt wird auf dem
 * Server ({@see execute()}). Danach vergibt nur noch Ident die Funktionen; lokale ruhen und leben nie von selbst wieder auf.
 */
final class IdentHandover
{
    /** Gültigkeit der Bestätigung in Tagen */
    public const DAYS = 7;

    /** Bestätigung in `settings`: Zeitpunkt, Anzahl, Prüfwert der Liste, Geschäftsnummer; die Person steht in `updated_by_id`. */
    private const KEY = 'access.ident_handover';

    /** Gibt es die Seite? Solange die Anmeldung mit Ident an ist und Ident die Schule nicht führt (Z1, Z8). */
    public static function open(): bool
    {
        return IdentLogin::enabled() && RoleModel::active() && RoleModel::withoutRealData() && ! self::led();
    }

    /** Nur mit eigener, wirksamer Funktion «Organisations-Admin» (MX19). Den zweiten Faktor prüft die Route. */
    public static function allows(User $user): bool
    {
        return self::open() && AuditHoldArea::eligible($user) && AccessAdmin::available()
            && array_any(Assignments::effective(Organization::id(), $user->id), fn ($assignment): bool => $assignment->functionRole === Assignments::ORG_ADMIN);
    }

    /**
     * Konten mit einer Funktion, aber ohne Verknüpfung: Sie verlieren ihre Rechte. Nur für die prüfende Person.
     *
     * @return list<array{name: string, municipality: string|null, functions: list<string>}>
     */
    public static function losing(): array
    {
        $open = IdentTransitions::withoutIdent(Organization::id());
        $users = User::query()->with('municipality')->whereKey(array_keys($open))->get()->keyBy('id');
        $rows = array_map(fn (string $id, array $functions): array => [
            'name' => $users->get($id)->name ?? 'Konto nicht mehr vorhanden',
            'municipality' => $users->get($id)?->municipality?->name,
            'functions' => array_map(AccessFunctions::label(...), $functions),
        ], array_keys($open), array_values($open));
        usort($rows, fn (array $a, array $b): int => [$a['municipality'] ?? '', $a['name']] <=> [$b['municipality'] ?? '', $b['name']]);

        return $rows;
    }

    /** @return bool false: Die Anzahl stimmt nicht mehr */
    public static function confirm(User $user, int $count, string $reference): bool
    {
        return DB::transaction(function () use ($user, $count, $reference): bool {
            $open = IdentTransitions::withoutIdent(Organization::id());
            if ($count !== count($open)) {
                return false;
            }
            DB::table('settings')->updateOrInsert(['key' => self::KEY], [
                'value' => json_encode(['at' => now()->toIso8601String(), 'count' => $count, 'list' => self::digest($open), 'reference' => $reference], JSON_THROW_ON_ERROR),
                'updated_by_id' => $user->id, 'updated_at' => now(),
            ]);
            AccountLog::record('access.ident_handover.confirmed', Organization::id(), ['accounts_without_ident' => $count], $reference, new Actor('user', $user->id));

            return true;
        });
    }

    public static function withdraw(User $user): void
    {
        DB::transaction(function () use ($user): void {
            if (DB::table('settings')->where('key', self::KEY)->delete() > 0) {
                AccountLog::record('access.ident_handover.withdrawn', Organization::id(), [], null, new Actor('user', $user->id));
            }
        });
    }

    /**
     * Gültige Bestätigung einer Person, deren Konto noch aktiv und deren Funktion nicht entzogen ist. `current`: Die Liste
     * ist noch dieselbe, nicht nur gleich lang.
     *
     * @return array{by: string, count: int, reference: string, until: CarbonImmutable, current: bool}|null
     */
    public static function confirmation(): ?array
    {
        $row = DB::table('settings')->where('key', self::KEY)->first(['value', 'updated_by_id']);
        $value = $row === null ? null : json_decode((string) $row->value, true);
        if ($row === null || ! is_array($value) || ! is_string($value['at'] ?? null) || ! is_int($value['count'] ?? null) || ! is_string($value['list'] ?? null) || ! is_string($value['reference'] ?? null)) {
            return null;
        }
        $until = CarbonImmutable::parse($value['at'])->addDays(self::DAYS);
        $by = $row->updated_by_id === null ? null : User::query()->find($row->updated_by_id);

        return $until->isPast() || ! $by instanceof User || ! $by->isActive() || ! self::stillAdmin($by) ? null : [
            'by' => $by->id, 'count' => $value['count'], 'reference' => $value['reference'], 'until' => $until,
            'current' => hash_equals($value['list'], self::digest(IdentTransitions::withoutIdent(Organization::id()))),
        ];
    }

    /** Ruhen zählt nicht: Mit Rollen aus Ident ruht die lokale Funktion der bestätigenden Person schon vor dem Ausführen. */
    private static function stillAdmin(User $user): bool
    {
        return DB::table('access_assignments')->where('organization_id', Organization::id())->where('subject', $user->id)->where('function_role', Assignments::ORG_ADMIN)
            ->where('state', Assignments::ACTIVE)->where(fn ($query) => $query->whereNull('valid_until')->orWhere('valid_until', '>', now()))->exists();
    }

    /**
     * Prüfwert der Liste, ohne Kennung lesbar zu machen: Tauscht jemand den Platz mit jemand anderem, gilt die Bestätigung nicht.
     *
     * @param  array<string, list<string>>  $open
     */
    private static function digest(array $open): string
    {
        ksort($open);

        return hash('sha256', json_encode($open, JSON_THROW_ON_ERROR));
    }

    /** Abgelaufene Bestätigung löschen; täglich. */
    public static function prune(): void
    {
        if (self::confirmation() === null) {
            DB::table('settings')->where('key', self::KEY)->delete();
        }
    }

    /**
     * Was dem Zuordnen im Weg steht (Z4), ohne den Schalter {@see switchedOff()}: so lässt es sich vorher prüfen. Ohne
     * Netzaufruf; ob Ident die Schule kennt, prüft {@see execute()}.
     *
     * @return list<string>
     */
    public static function problems(?string $reference = null): array
    {
        if (self::led()) {
            return ['EduKSX-Ident führt die Schule schon.'];
        }
        $confirmation = self::confirmation();

        return array_values(array_filter([
            ...(self::switchedOff() ? [] : IdentRoles::problems()),
            self::unconfirmed() ? 'Es gibt schon einen Stand aus EduKSX-Ident, aber keine Zuordnung. Bitte zuerst registry:ident-zuordnung aufheben ausführen.' : null,
            IdentLogin::enabled() ? null : 'Die Anmeldung mit EduKSX-Ident ist ausgeschaltet.',
            RoleModel::active() ? null : 'Das neue Rollenmodell gilt noch nicht.',
            $confirmation === null ? 'Es fehlt eine gültige Bestätigung des Organisations-Admins (Administration › Benutzer › Zuordnung zu Ident, '.self::DAYS.' Tage gültig).' : null,
            $confirmation !== null && $reference !== null && $confirmation['reference'] !== $reference ? 'Die Geschäftsnummer stimmt nicht mit der Bestätigung überein.' : null,
            $confirmation !== null && ! $confirmation['current'] ? 'Die Liste der Konten ohne Verknüpfung hat sich seit der Bestätigung geändert. Der Organisations-Admin muss neu prüfen und bestätigen (Ablauf: DEPLOY.md).' : null,
            EmergencyAccounts::problems() === [] && EmergencyAccounts::ready() ? null : 'Es braucht zwei bereite Notfallkonten (registry:notfallkonto status).',
            DB::table(AuditHolds::TABLE)->where('state', 'open')->exists() ? 'Es gibt offene Anträge auf einen Halt. Bitte zuerst entscheiden.' : null,
            RoleRequests::schoolHeadAddress() === null ? 'Die Funktionsadresse der Schulleitung fehlt (Administration › Einstellungen).' : null,
            self::sessionProblem(),
        ]));
    }

    /** Ist der Schalter noch aus? Vor der Bestätigung muss er es sein, sonst kommt der verknüpfte Organisations-Admin nicht hinein. */
    public static function switchedOff(): bool
    {
        return config(IdentRoles::SWITCH.'.enabled') !== true;
    }

    /** Sitzungen lassen sich nur in der Datenbank beenden (Z5). */
    public static function sessionProblem(): ?string
    {
        return config('session.driver') === 'database' ? null : 'Die Sitzungen lassen sich nicht beenden (SESSION_DRIVER=database).';
    }

    /**
     * Zuordnen: Protokoll und Mitteilung in derselben Transaktion. Danach beendet der Befehl zuerst alle Sitzungen und holt
     * dann den Sperrstand ({@see fetchState()}). Lokale Funktionen verknüpfter Konten ruhen sofort, damit sie der Rückweg
     * nicht wieder belebt (MX6).
     *
     * @return int Anzahl sofort ruhender Zuweisungen
     *
     * @throws LogicException|IdentAccessFailed
     */
    public static function execute(string $reference): int
    {
        if (self::switchedOff()) {
            throw new LogicException('Rollen aus EduKSX-Ident sind nicht eingeschaltet (REGISTRY_IDENT_ROLES).');
        }
        if (($problems = self::problems($reference)) !== []) {
            throw new LogicException(implode("\n", $problems));
        }
        // Ident erreichbar, Token gültig, Schule dort bekannt und Rechte freigegeben?
        if (! is_string(IdentAccessClient::state(Organization::id())['configuration_version'] ?? null)) {
            throw new LogicException('In EduKSX-Ident sind die Rechte der Registry für diese Schule noch nicht freigegeben.');
        }

        return DB::transaction(function () use ($reference): int {
            DB::table('settings')->where('key', self::KEY)->lockForUpdate()->first();
            $confirmation = self::confirmation();
            if ($confirmation === null || $confirmation['reference'] !== $reference || ! $confirmation['current']) {
                throw new LogicException('Die Bestätigung gilt nicht mehr. Es wurde nichts geändert.');
            }
            $rested = IdentTransitions::lead(Organization::id(), null, $confirmation['count']);   // prüft die Anzahl nochmals
            $rested += DormantAssignments::run()['rested'];
            AccountLog::record('access.ident_handover.executed', Organization::id(), ['user_id' => $confirmation['by'], 'accounts_without_ident' => $confirmation['count']], $reference);
            DB::table('settings')->where('key', self::KEY)->delete();
            self::notify('led', $reference);

            return $rested;
        });
    }

    /** Sperrstand anlegen und gleich holen; bis dahin sind Rechte auf besonders geschützte Daten verweigert. */
    public static function fetchState(): bool
    {
        AccessState::track(Organization::id());

        return AccessState::sync(Organization::id(), true);
    }

    /**
     * Zuordnung aufheben; auch ohne Verbindung zu Ident und bei unvollständiger Einrichtung (Z7).
     *
     * @return bool false: Die Funktionsadresse der Schulleitung fehlt, sie erhielt keine Mitteilung
     */
    public static function release(string $reference): bool
    {
        if (! self::led() && ! self::unconfirmed()) {
            throw new LogicException('EduKSX-Ident führt die Schule nicht. Es gibt nichts aufzuheben.');
        }

        return DB::transaction(function () use ($reference): bool {
            $notify = RoleRequests::schoolHeadAddress() !== null;
            IdentTransitions::release(Organization::id());
            User::query()->where(fn (Builder $q) => $q->whereNotNull('ident_login_due_on')->orWhereNotNull('reopening_requested_at')->orWhereNotNull('ident_hold_only_on'))
                ->update(['ident_login_due_on' => null, 'ident_hold_only_on' => null, 'ident_login_paused_days' => IdentReturn::pausedAfterEnd(), 'ident_login_paused_on' => null, 'reopening_requested_at' => null, 'reopening_requested_by_id' => null, 'reopening_reason' => null]);   // ohne Ident gilt die Frist nicht (1469); «Behalten» samt Grund sowie Zahl und Merkmal der Öffnungen bleiben (1472)
            AccountLog::record('access.ident_handover.released', Organization::id(), ['notified' => $notify ? 1 : 0], $reference);
            if ($notify) {
                self::notify('released', $reference);
            }

            return $notify;
        });
    }

    public static function led(): bool
    {
        return IdentTransitions::ledSince(Organization::id()) !== null;
    }

    /** Ein Stand aus Ident, ohne dass die Schule je zugeordnet war: Der nächste Lauf des Core ordnete sie sonst zu. */
    private static function unconfirmed(): bool
    {
        return AccessState::known(Organization::id(), AccessState::IDENT) && IdentTransitions::startedAt(Organization::id()) === null;
    }

    /** @param  'led'|'released'  $kind */
    private static function notify(string $kind, string $reference): void
    {
        Mail::to((string) RoleRequests::schoolHeadAddress())->queue(new IdentHandoverMail($kind, $reference));
    }
}
