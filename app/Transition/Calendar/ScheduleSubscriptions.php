<?php

namespace App\Transition\Calendar;

use App\Access\AccountLog;
use App\Access\AccountRights;
use App\Models\CalendarSubscription;
use App\Models\User;
use App\Support\Organization;
use App\Testing\TestMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Persönliche Adresse, unter der Outlook oder Apple Kalender den Terminplan abholen (#667, Auflagen 1803–1806).
 *
 * - Zufällig, nur als Prüfwert gespeichert und nur direkt nach dem Erstellen sichtbar. Eine neue Adresse ersetzt die alte.
 * - Bei jedem Abruf zählt der heutige Stand des Kontos: benutzbar, mit `transition_rounds.read` und in den letzten
 *   {@see PAUSE_DAYS} Tagen mit diesem Recht angemeldet. Rollen aus EduKSX-Ident sind ohne Sitzung unbekannt; dort begrenzen
 *   Sperren und {@see renew()} den Zugriff.
 */
final class ScheduleSubscriptions
{
    /** So lange nach der letzten Anmeldung mit Leserecht liefert die Adresse Termine. */
    public const PAUSE_DAYS = 90;

    private const ABILITY = 'transition_rounds.read';

    private const TOKEN_LENGTH = 48;

    /** Neue Adresse erstellen; eine bestehende gilt ab sofort nicht mehr. Liefert den geheimen Teil, einmalig. */
    public static function create(User $user): string
    {
        $token = Str::random(self::TOKEN_LENGTH);
        DB::transaction(function () use ($user, $token): void {
            User::query()->whereKey($user->id)->lockForUpdate()->first();   // zwei Anfragen gleichzeitig
            CalendarSubscription::query()->where('user_id', $user->id)->delete();
            CalendarSubscription::query()->create(['user_id' => $user->id, 'token_hash' => self::hash($token), 'last_seen_on' => today()]);
            AccountLog::record('calendar_subscription.created', Organization::id(), ['user_id' => $user->id]);
        });

        return $token;
    }

    public static function end(User $user): void
    {
        DB::transaction(function () use ($user): void {
            if (CalendarSubscription::query()->where('user_id', $user->id)->delete() > 0) {
                AccountLog::record('calendar_subscription.ended', Organization::id(), ['user_id' => $user->id]);
            }
        });
    }

    public static function of(User $user): ?CalendarSubscription
    {
        return CalendarSubscription::query()->where('user_id', $user->id)->first();
    }

    /** Die Person arbeitet heute mit Leserecht; aufgerufen in ihrer eigenen Sitzung. */
    public static function renew(User $user): void
    {
        if (AccountRights::has($user, self::ABILITY)) {
            CalendarSubscription::query()->where('user_id', $user->id)->where('last_seen_on', '<', today()->toDateString())->update(['last_seen_on' => today()->toDateString()]);
        }
    }

    /** Gilt diese Adresse jetzt? */
    public static function allows(#[\SensitiveParameter] string $token): bool
    {
        $subscription = CalendarSubscription::query()->where('token_hash', self::hash($token))->first();
        $user = $subscription?->user;

        return $user instanceof User
            && $user->isInUse()
            && $subscription->last_seen_on->gte(today()->subDays(self::PAUSE_DAYS))
            && (! $user->is_test_persona || TestMode::enabled())
            && AccountRights::stillHas($user, AccountRights::has($user, self::ABILITY));
    }

    private static function hash(#[\SensitiveParameter] string $token): string
    {
        return hash('sha256', $token);
    }
}
