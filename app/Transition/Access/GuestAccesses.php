<?php

namespace App\Transition\Access;

use App\Models\AccessLink;
use App\Models\ParentAccess;
use App\Models\TransitionClass;
use App\Support\Organization;
use App\Transition\Parents\Access\LoginWithoutLetter;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use EduKSX\Core\Access\GuestAccess;
use EduKSX\Core\Access\GuestSession;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Bindeglied zum Zugang ohne Konto aus eduksx/core (#440, KONZEPT-ROLLEN E38, E44, E70, E71, E103): Link, Codes, Fehlversuche, Sperre,
 * Ablauf und Sitzung führt {@see GuestAccess}. Fachliches bleibt in der Registry: wer zu welcher Klasse oder welchem Kind, bestätigte
 * Adresse, Vermerke, Widerruf. Der Core kennt diese Regeln nicht; die Dienste prüfen sie vor jedem Schritt und bei jeder Anfrage.
 *
 * - Im Core stehen nur Zweck, Rolle, eine UUID (Klasse oder Kind), die Einschulung als Grundlage, Hashes und Zeiten; nie Name oder Adresse.
 * - `token_hash` bzw. `link_token_hash` der Registry ist derselbe Hash wie im Core; er findet den Eintrag zum Link ({@see hash()}).
 * - `locked_at`, Fehlversuche und `last_used_at` der Registry sind nur ein Spiegel für die Anzeige ({@see mirror()}) und öffnen nie etwas.
 */
final class GuestAccesses
{
    public const TEACHER = 'transition.teacher';

    public const PARENT = 'transition.parent';

    /** Längste Laufzeit in Tagen (E44): Der Core weist Längeres ab */
    public const MAX_DAYS = GuestAccess::MAX_DAYS;

    public static function hash(#[\SensitiveParameter] string $token): string
    {
        return hash('sha256', $token);
    }

    /** @return array{id: string, token: string} */
    public static function issueTeacher(TransitionClass $class, CarbonInterface $expires, ?Actor $actor = null): array
    {
        return GuestAccess::issue(Organization::id(), self::TEACHER, 'transition.teacher', ['transition_class' => $class->id],
            self::capped($expires), 'uebertritt:'.$class->transition_round_id, GuestAccess::MAIL, codeOnDemand: true, actor: $actor);
    }

    /**
     * Zugang der Eltern für die längste Laufzeit; wie lange der Link gilt, entscheidet die Registry (`link_expires_at`). Codes auf
     * Anforderung nur für Personen ohne Brief (RO21 c).
     *
     * @return array{id: string, token: string}
     */
    public static function issueParent(ParentAccess $access, ?Actor $actor = null): array
    {
        return GuestAccess::issue(Organization::id(), self::PARENT, 'parent.guardian', ['pupil' => $access->transition_student_id],
            self::capped(now()->addDays(self::MAX_DAYS)), 'uebertritt:'.$access->student->transition_round_id, GuestAccess::MAIL,
            codeOnDemand: LoginWithoutLetter::applies($access), actor: $actor);
    }

    /** Endet der Zugang im Core später als jetzt, nicht widerrufen? Dann sein Ablauf, sonst null. */
    public static function expires(?string $id): ?CarbonImmutable
    {
        $row = self::row($id);
        $expires = $row === null || $row->revoked_at !== null ? null : self::local((string) $row->expires_at);

        return $expires?->isFuture() ? $expires : null;
    }

    /**
     * Laufende Sitzung des Core für genau diesen Eintrag; null = sie gilt nicht (mehr).
     */
    public static function session(?string $sessionId, ParentAccess|AccessLink $access): ?GuestSession
    {
        $session = $sessionId !== null && $access->guest_access_id !== null ? GuestAccess::session($sessionId, $access->organization_id) : null;

        return $session !== null && $session->accessId === $access->guest_access_id
            && $session->purpose === ($access instanceof AccessLink ? self::TEACHER : self::PARENT) ? $session : null;
    }

    /** Stand der Sperre und der Fehlversuche aus dem Core für die Anzeige übernehmen; gibt zurück, ob der Zugang eben gesperrt wurde. */
    public static function mirror(ParentAccess|AccessLink $access): bool
    {
        return DB::transaction(function () use ($access): bool {
            $access->newQuery()->whereKey($access->id)->lockForUpdate()->value('id');
            $access->refresh();
            $row = self::row($access->guest_access_id);
            if ($row === null) {
                return false;
            }
            $time = fn (?string $at): ?CarbonImmutable => $at === null ? null : self::local($at);
            $lockedNow = $access->locked_at === null && $row->locked_at !== null;
            $access->forceFill([
                // eine Sperre hebt nur die Verwaltung auf ({@see unlock()}), nie der Spiegel
                'locked_at' => $access->locked_at ?? $time($row->locked_at),
                $access instanceof AccessLink ? 'failed_code_attempts' : 'failed_attempts' => (int) $row->failed_attempts,
                'last_used_at' => $time($row->last_used_at) ?? $access->last_used_at,
            ])->save();

            return $lockedNow;
        }, 3);
    }

    /**
     * Beginn der Sitzungen, die der Core noch kennt (er löscht beendete nach 30 Tagen), für die Auskunft.
     *
     * @return list<CarbonImmutable>
     */
    public static function logins(ParentAccess|AccessLink $access): array
    {
        return $access->guest_access_id === null ? [] : array_values(DB::table('guest_access_sessions')->where('guest_access_id', $access->guest_access_id)
            ->orderBy('started_at')->pluck('started_at')->map(fn ($at): CarbonImmutable => CarbonImmutable::parse((string) $at, 'UTC'))->all());
    }

    /** Fehlversuche laut Core, um «falscher Code» von «Drossel» zu unterscheiden. */
    public static function failures(?string $id): int
    {
        return (int) (self::row($id)->failed_attempts ?? 0);
    }

    public static function locked(?string $id): bool
    {
        return (self::row($id)->locked_at ?? null) !== null;
    }

    /** Lässt sich der letzte Einmalcode dieser Anmeldung noch einlösen? Nicht, wenn inzwischen ein anderes Gerät einen neuen angefordert hat. */
    public static function awaits(?string $id, #[\SensitiveParameter] string $challenge): bool
    {
        return $id !== null && DB::table('guest_access_codes')->where('guest_access_id', $id)->whereNull('consumed_at')
            ->where('attempts', '<', GuestAccess::setting(self::PARENT, 'code_attempts', 5))
            ->where('challenge_hash', hash('sha256', $challenge))->where('expires_at', '>', CarbonImmutable::now('UTC')->format('Y-m-d H:i:s'))->exists();
    }

    /** In den letzten 24 Stunden so viele Einmalcodes verschickt, dass der Core keinen mehr ausstellt? */
    public static function dailyLimitReached(?string $id, string $table = 'guest_access_codes'): bool
    {
        return $id !== null && DB::table($table)->where('guest_access_id', $id)
            ->when($table === 'guest_access_codes', fn ($q) => $q->where('reusable', false))
            ->where('created_at', '>', CarbonImmutable::now('UTC')->subDay()->format('Y-m-d H:i:s'))->count() >= (int) config('eduksx.guest_access.codes_per_day', 10);
    }

    public static function revoke(?string $id, ?Actor $actor = null): void
    {
        if ($id !== null) {
            GuestAccess::revoke(Organization::id(), $id, $actor);
        }
    }

    public static function unlock(?string $id, ?Actor $actor = null): void
    {
        if ($id !== null) {
            GuestAccess::unlock(Organization::id(), $id, $actor);
        }
    }

    /** Löschen mit dem Eintrag der Registry, samt Codes und Sitzungen. */
    public static function forget(?string $id): void
    {
        if ($id !== null) {
            GuestAccess::forget(Organization::id(), $id);
        }
    }

    /**
     * Zugänge zu Einträgen löschen, die mit Klasse, Person oder Kind über Fremdschlüssel verschwinden: vor dem Löschen aufrufen.
     *
     * @param  iterable<ParentAccess|AccessLink>  $accesses
     */
    public static function forgetMany(iterable $accesses): void
    {
        foreach ($accesses as $access) {
            self::forget($access->guest_access_id);
        }
    }

    /**
     * Netz für den täglichen Lauf: Zugänge dieser Schule ohne Eintrag in der Registry löschen. Eben ausgestellte bleiben (ihr Eintrag
     * steht vielleicht noch in einer offenen Transaktion).
     */
    public static function sweep(): int
    {
        $ids = DB::table('guest_accesses')->where('organization_id', Organization::id())->whereIn('purpose', [self::TEACHER, self::PARENT])
            ->where('created_at', '<', CarbonImmutable::now('UTC')->subHour()->format('Y-m-d H:i:s'))->whereNull('revoked_at')
            ->whereNotIn('id', AccessLink::query()->whereNotNull('guest_access_id')->select('guest_access_id'))
            ->whereNotIn('id', ParentAccess::query()->whereNotNull('guest_access_id')->select('guest_access_id'))
            ->pluck('id');
        foreach ($ids as $id) {
            self::forget((string) $id);
        }
        if ($ids->isNotEmpty()) {
            SecurityLog::record('access.orphans_deleted', Organization::id(), ['count' => $ids->count()]);
        }

        return $ids->count();
    }

    /** Zeit aus dem Core (UTC) in der Zeitzone der Registry: Eloquent speichert sie ohne Umrechnung. */
    private static function local(string $at): CarbonImmutable
    {
        return CarbonImmutable::parse($at, 'UTC')->setTimezone((string) config('app.timezone'));
    }

    private static function row(?string $id): ?stdClass
    {
        $row = $id === null ? null : DB::table('guest_accesses')->where('id', $id)->where('organization_id', Organization::id())
            ->first(['expires_at', 'revoked_at', 'locked_at', 'failed_attempts', 'last_used_at']);

        return $row instanceof stdClass ? $row : null;
    }

    private static function capped(CarbonInterface $expires): CarbonImmutable
    {
        return CarbonImmutable::instance($expires)->utc()->min(CarbonImmutable::now('UTC')->addDays(self::MAX_DAYS));
    }
}
