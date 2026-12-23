<?php

namespace App\Access;

use App\Mail\EmergencyAccountMail;
use App\Models\User;
use Carbon\CarbonImmutable;
use EduKSX\Core\Access\AccessCheck;
use EduKSX\Core\Access\AccessSession;
use EduKSX\Core\Access\AccessState;
use EduKSX\Core\Access\EmergencyRole;
use EduKSX\Core\Access\LocalClaim;
use EduKSX\Core\Access\PlatformAssignments;
use EduKSX\Core\Access\PlatformClaim;
use EduKSX\Core\Access\RoleClaim;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Module;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use LogicException;
use Throwable;

/**
 * Zwei Notfallkonten für den Ausfall von EduKSX-Ident (#432 R21, Plan 432 Abschnitt 9; Architektur KONZEPT-ANMELDUNG
 * NK1–NK6, KONZEPT-ROLLEN MX10). Sie gehören keiner Person, sehen nur den Zustand der Anbindung und haben nie Rechte der
 * Schule. Nur `registry:notfallkonto` legt sie an, setzt sie zurück, sperrt und entfernt sie.
 *
 * Das eine Recht gibt die feste Plattformrolle des Core. Zurücksetzen und Sperren entziehen sie zuerst: Mit
 * eingerichtetem Ruheregister bringt eine Sicherung frühere Zugangsdaten nur ohne Recht zurück (N12).
 */
final class EmergencyAccounts
{
    /** `users.role` und Plattformrolle im Manifest. */
    public const ROLE = 'emergency';

    /** Einziges Recht: Zustand der Anbindung ansehen und Erreichbarkeit prüfen. */
    public const ABILITY = 'ident_connection.read';

    public const NUMBERS = [1, 2];

    /** Ereignisse mit eigenem Eintrag und eigener Meldung. */
    public const EVENTS = ['created', 'reset', 'locked', 'removed', 'login', 'code_failed'];

    /** Endung des Anmeldenamens; reserviert, dorthin geht nie eine Mail. */
    private const LOGIN_DOMAIN = 'notfall.invalid';

    /** Meldung zu falschen Codes höchstens einmal je Stunde und Konto. */
    private const FAILED_NOTICE_SECONDS = 3600;

    public static function find(int $number): ?User
    {
        return User::query()->where('emergency_no', $number)->first();
    }

    /** Zufällig, damit ihn niemand errät und durch Fehlversuche sperrt (N2). */
    public static function loginName(int $number): string
    {
        return 'notfall-'.$number.'-'.Str::lower(Str::random(10)).'@'.self::LOGIN_DOMAIN;
    }

    /** @return list<string> Funktionsadressen für die Meldungen */
    public static function noticeAddresses(): array
    {
        $raw = config('registry.emergency_notice');
        $addresses = array_map(fn (string $address): string => Str::lower(trim($address)), explode(',', is_string($raw) ? $raw : ''));

        return array_values(array_unique(array_filter($addresses, fn (string $address): bool => filter_var($address, FILTER_VALIDATE_EMAIL) !== false)));
    }

    /** @return list<string> Gründe, aus denen sich kein Konto anlegen oder zurücksetzen lässt */
    public static function problems(): array
    {
        return array_values(array_filter([
            RoleModel::active() ? null : 'Notfallkonten gibt es nur im neuen Rollenmodell (REGISTRY_ACCESS_CORE=ein und umgeschaltet).',
            count(self::noticeAddresses()) >= 2 ? null : 'REGISTRY_EMERGENCY_NOTICE braucht zwei verschiedene Funktionsadressen, mit Komma getrennt.',
            ...EmergencyRole::problems(),
        ]));
    }

    /**
     * Anlegen oder zurücksetzen, nachdem der erste Code aus der App stimmt.
     *
     * @param  array{login: string, password: string, secret: string, step: int}  $access
     */
    public static function store(int $number, #[\SensitiveParameter] array $access, string $reference): User
    {
        if (! in_array($number, self::NUMBERS, true) || self::problems() !== []) {
            throw new LogicException('Notfallkonto: Voraussetzungen fehlen.');
        }

        return DB::transaction(function () use ($number, $access, $reference): User {
            $user = User::query()->where('emergency_no', $number)->lockForUpdate()->first();
            $event = $user === null ? 'created' : 'reset';
            if ($user !== null) {
                self::withdraw($user, $reference);
            }
            $user ??= new User;
            $user->forceFill([
                'name' => self::label($number),
                'email' => $access['login'],
                'password' => $access['password'],
                'role' => self::ROLE,
                'emergency_no' => $number,
                'two_factor_secret' => $access['secret'],
                'two_factor_confirmed_at' => now(),
                'two_factor_recovery_codes' => null,   // Rückweg ist der Befehl auf dem Server
                'two_factor_last_step' => $access['step'],
                'disabled_at' => null,
            ])->save();
            app(AccountAdministration::class)->endSessions($user);
            EmergencyRole::set($user->id, $reference);
            self::record($user, $event, $reference);

            return $user;
        });
    }

    /**
     * Sperren geht immer, auch nach dem Rückweg im Rollenmodell. Die Rolle wird danach entzogen, soweit der Core es zulässt.
     *
     * @return bool false: Die Rolle besteht weiter; sie wirkt nicht, solange das Konto gesperrt ist
     */
    public static function lock(User $user, string $reference): bool
    {
        DB::transaction(function () use ($user, $reference): void {
            $user->forceFill(['disabled_at' => now()])->save();
            app(AccountAdministration::class)->endSessions($user);
            self::record($user, 'locked', $reference);
        });
        try {
            self::withdraw($user, $reference);

            return true;
        } catch (Throwable $e) {
            report($e);
            AccountLog::record('emergency_account.role_kept', $user->organization_id, ['user_id' => $user->id, 'number' => $user->emergency_no], $reference);

            return false;
        }
    }

    /** Löschen, nur im neuen Rollenmodell: Die Rolle endet zuerst, sonst bliebe sie ohne Konto zurück. */
    public static function remove(User $user, string $reference): void
    {
        DB::transaction(function () use ($user, $reference): void {
            self::withdraw($user, $reference);
            self::notify($user, 'removed');
            AccountDeletion::delete($user, 'emergency_account.removed', ['number' => $user->emergency_no], reference: $reference);
        });
    }

    /** Anmeldung mit richtigem Code: zuerst der Eintrag, dann die Meldung (N8, N9). */
    public static function loggedIn(User $user): void
    {
        self::record($user, 'login', actor: new Actor('user', $user->id));
    }

    /** Passwort richtig, Code falsch: Der Umschlag könnte geöffnet sein. */
    public static function codeFailed(User $user): void
    {
        if (Cache::add('registry.emergency.failed.'.$user->id, true, self::FAILED_NOTICE_SECONDS)) {
            self::record($user, 'code_failed', actor: new Actor('user', $user->id));
        }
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
                && AccessCheck::decidePlatform(self::claim($user, $secondFactorAt), self::ABILITY)->allowed;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /**
     * Claim aus der festen Rolle, wie LocalClaim::forPlatform(). Dort scheitert er: Die Rolle gilt bis 2999, der Claim
     * erlaubt höchstens 12 Monate (EduKSX-Core #481). Bis das behoben ist, nennt er ein Ende in einem Tag.
     */
    private static function claim(User $user, ?int $secondFactorAt = null): PlatformClaim
    {
        $now = CarbonImmutable::now('UTC');
        $entries = array_map(fn (array $entry): array => [
            'role' => $entry['role'], 'assignment' => $entry['id'], 'valid_until' => $now->addDay()->min($entry['valid_until'])->format('Y-m-d\TH:i:s\Z'),
        ], array_values(array_filter(PlatformAssignments::effective($user->id), fn (array $entry): bool => $entry['role'] === self::ROLE)));
        $claims = [
            'iss' => LocalClaim::ISSUER, 'sub' => $user->id, 'aud' => Module::key(), 'iat' => $now->getTimestamp(), 'exp' => $now->getTimestamp() + RoleClaim::MAX_LIFETIME,
            'eduksx_platform' => [
                'version' => AccessState::configurationVersion(AccessState::PLATFORM, AccessState::LOCAL) ?? LocalClaim::VERSION,
                'actor' => RoleClaim::PERSON,
                'modules' => [Module::key() => $entries],
            ],
        ];
        if ($secondFactorAt !== null) {
            $claims += ['auth_time' => $secondFactorAt, 'amr' => ['mfa']];
        }

        return PlatformClaim::read($claims, Module::key(), Module::key(), $now);
    }

    /** Aktiv und mit wirksamer Rolle? Zweiter Faktor steht durch die Datenbank fest. */
    public static function isReady(User $user): bool
    {
        try {
            return $user->isEmergency() && $user->isActive() && RoleModel::active() && self::claim($user)->entries !== [];
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /** Beide bereit? Voraussetzung für die Zuordnung der Schule (#432 R21). */
    public static function ready(): bool
    {
        return User::query()->whereNotNull('emergency_no')->get()->filter(self::isReady(...))->count() === count(self::NUMBERS);
    }

    /** @return array{status: 'ok'|'warning', text: string}|null für Administration › System; null ohne neues Rollenmodell */
    public static function check(): ?array
    {
        if (! RoleModel::active()) {
            return null;
        }
        $users = User::query()->whereNotNull('emergency_no')->orderBy('emergency_no')->get();
        if ($users->isEmpty()) {
            return ['status' => 'warning', 'text' => 'Keine eingerichtet. Nötig, bevor EduKSX-Ident die Schule führt.'];
        }
        $texts = $users->map(fn (User $user): string => $user->name.': '.(self::isReady($user) ? 'bereit' : 'nicht bereit, zurücksetzen')
            .($user->last_login_on !== null ? ', letzte Anmeldung am '.$user->last_login_on->format('d.m.Y') : ', nie angemeldet'));
        $notice = count(self::noticeAddresses()) >= 2;

        return ['status' => self::ready() && $notice ? 'ok' : 'warning',
            'text' => $texts->implode('. ').'.'.($users->count() < count(self::NUMBERS) ? ' Das zweite Konto fehlt.' : '')
                .($notice ? '' : ' Für die Meldungen fehlen zwei Funktionsadressen (REGISTRY_EMERGENCY_NOTICE).')];
    }

    public static function label(int $number): string
    {
        return 'Notfallkonto '.$number;
    }

    /** Meldung nicht eingereiht, nicht zugestellt oder nur an eine Adresse. */
    public static function noticeFailed(int $number, string $event, ?string $organizationId): void
    {
        AccountLog::record('emergency_account.notice_failed', $organizationId, ['number' => $number, 'event' => $event]);
    }

    private static function withdraw(User $user, string $reference): void
    {
        $assigned = DB::table(PlatformAssignments::TABLE)->where('subject', $user->id)->where('tier', EmergencyRole::TIER)
            ->whereIn('state', [PlatformAssignments::ACTIVE, PlatformAssignments::SUSPENDED])->exists();
        if ($assigned) {
            EmergencyRole::remove($user->id, $reference);
        }
    }

    private static function record(User $user, string $event, ?string $reference = null, ?Actor $actor = null): void
    {
        AccountLog::record('emergency_account.'.$event, $user->organization_id, ['user_id' => $user->id, 'number' => $user->emergency_no], $reference, $actor);
        self::notify($user, $event);
    }

    /** Ein Fehler hält nichts auf: Im Notfall ist vielleicht auch der Versand gestört. Er steht im Sicherheitsprotokoll. */
    private static function notify(User $user, string $event): void
    {
        $number = (int) $user->emergency_no;
        $at = now();
        $organization = $user->organization_id;
        DB::afterCommit(function () use ($number, $event, $at, $organization): void {
            try {
                $addresses = self::noticeAddresses();
                foreach ($addresses as $address) {
                    Mail::to($address)->queue(new EmergencyAccountMail($event, $number, $at->toIso8601String()));
                }
                $failed = count($addresses) < 2;   // eine allein genügt nicht (NK5)
            } catch (Throwable $e) {
                report($e);
                $failed = true;
            }
            if ($failed) {
                self::noticeFailed($number, $event, $organization);
            }
        });
    }
}
