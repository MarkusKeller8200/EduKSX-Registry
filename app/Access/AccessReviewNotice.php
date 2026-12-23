<?php

namespace App\Access;

use App\Mail\AccessReviewMail;
use App\Models\User;
use App\Support\Organization;
use App\Testing\TestMode;
use Carbon\CarbonImmutable;
use EduKSX\Core\Access\AccessState;
use EduKSX\Core\Access\AssignmentReviewOverdue;
use EduKSX\Core\Access\AssignmentReviewsDue;
use EduKSX\Core\Access\Assignments;
use EduKSX\Core\Access\LastOrgAdminSuspended;
use EduKSX\Core\Security\SecurityHoldOverdue;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

/**
 * Fällige Überprüfungen von Zuweisungen und Halten per Mail melden (#425, Plan 322 M16). Der Core löst die Ereignisse in
 * seinem täglichen Lauf aus; hier steht, wer sie erhält und wie oft.
 *
 * - Mail ohne Kennung, Namen und Geschäftsnummer.
 * - Offene Überprüfungen meldet der Core täglich: höchstens eine Mail je Woche. Die übrigen Ereignisse löst er je Vorgang einmal
 *   aus, darum geht jedes hinaus.
 * - Hat niemand die zuständige Funktion, geht sie an die Funktionsadresse der Schulleitung.
 * - Lässt sich eine Mail nicht einreihen oder fehlt jede Adresse, steht das im Log. Beim Halt versucht es der Core mit dem
 *   nächsten Lauf wieder, bei Zuweisungen holt es die Registry täglich nach ({@see retry()}, Auflage 1360).
 */
final class AccessReviewNotice
{
    private const CONTROL = ['board.president', 'governance.security_officer', 'governance.data_protection_officer'];

    private const DAYS = 7;

    /** Vermerk in `settings`: Anlässe, deren Mail nicht hinausging. Ohne Kennung. */
    private const PENDING = 'access.review_notices_pending';

    private const RETRY_DAYS = 30;

    public static function register(): void
    {
        Event::listen(fn (AssignmentReviewsDue $event) => self::send('reviews_due', $event->organizationId, [Assignments::ORG_ADMIN], [
            'anzahl' => (string) $event->count,
            'frist' => CarbonImmutable::instance($event->deadline)->setTimezone('Europe/Zurich')->format('d.m.Y'),
        ]));
        Event::listen(fn (AssignmentReviewOverdue $event) => self::once($event->escalated ? 'review_escalated' : 'review_overdue', $event->organizationId));
        Event::listen(fn (LastOrgAdminSuspended $event) => self::once('last_admin_suspended', $event->organizationId));
        Event::listen(function (SecurityHoldOverdue $event): void {
            if (! self::send('hold_overdue', $event->organizationId, self::CONTROL)) {
                throw new RuntimeException('Überfälliger Halt: Mail nicht eingereiht.');   // der Core wiederholt
            }
        });
    }

    /**
     * Nicht verschickte Mitteilungen nachholen, höchstens 30 Tage lang. Hat wieder jemand die Verwaltung der Zuweisungen, entfällt
     * die Meldung dazu.
     *
     * @return array{sent: int, open: int}
     */
    public static function retry(): array
    {
        $sent = 0;
        $open = [];
        foreach (self::pending() as $kind => $since) {
            if ($kind === 'last_admin_suspended' && AccessFunctions::holders(Assignments::ORG_ADMIN) !== []) {
                continue;
            }
            if ($since < now()->subDays(self::RETRY_DAYS)->toDateString()) {
                Log::error('registry.access_review_notice.given_up', ['kind' => $kind]);

                continue;
            }
            self::send($kind, Organization::id(), self::CONTROL) ? $sent++ : $open[$kind] = $since;
        }
        self::keep($open);

        return ['sent' => $sent, 'open' => count($open)];
    }

    /** Ereignis, das der Core nur einmal auslöst: Geht die Mail nicht hinaus, vormerken. */
    private static function once(string $kind, string $organizationId): void
    {
        if (self::send($kind, $organizationId, self::CONTROL)) {
            return;
        }
        try {
            self::keep([$kind => now()->toDateString()] + self::pending());   // neues Ereignis: Frist beginnt neu
        } catch (Throwable $e) {
            report($e);   // der Lauf des Core geht weiter
        }
    }

    /** @return array<string, string> Anlass → Tag der ersten Meldung */
    private static function pending(): array
    {
        $value = DB::table('settings')->where('key', self::PENDING)->value('value');

        return is_string($value) ? array_filter((array) json_decode($value, true), is_string(...)) : [];
    }

    /** @param  array<string, string>  $pending */
    private static function keep(array $pending): void
    {
        $pending === []
            ? DB::table('settings')->where('key', self::PENDING)->delete()
            : DB::table('settings')->updateOrInsert(['key' => self::PENDING], ['value' => json_encode($pending), 'updated_at' => now()]);
    }

    /**
     * @param  list<string>  $functions
     * @param  array<string, string>  $values
     * @return bool false, wenn die Meldung niemanden erreicht
     */
    private static function send(string $kind, string $organizationId, array $functions, array $values = []): bool
    {
        $key = 'registry.access_review_notice.'.$organizationId.'.'.$kind;
        $weekly = $kind === 'reviews_due';
        try {
            // bei mehreren Schulen läuft der Befehl je Schule; eine fremde meldet ihr eigener Lauf
            if ($organizationId !== Organization::id()) {
                return true;
            }
            $recipients = self::recipients($functions);
            if ($recipients === []) {
                Log::warning('registry.access_review_notice.no_recipient', ['kind' => $kind]);

                return false;
            }
            if ($weekly && ! Cache::add($key, true, now()->addDays(self::DAYS))) {
                return true;
            }
            foreach ($recipients as $address) {
                Mail::to($address)->queue(new AccessReviewMail($kind, $values));
            }

            return true;
        } catch (Throwable $e) {
            if ($weekly) {
                Cache::forget($key);   // der nächste Lauf versucht es wieder
            }
            report($e);   // der Lauf des Core geht weiter

            return false;
        }
    }

    /**
     * Adressen der aktiven Konten mit einer wirksamen Zuweisung dieser Funktionen.
     *
     * @param  list<string>  $functions
     * @return list<string>
     */
    private static function recipients(array $functions): array
    {
        $now = now()->utc()->toDateTimeString();
        $subjects = DB::table('access_assignments')->where('organization_id', Organization::id())->whereIn('function_role', $functions)
            ->where('state', Assignments::ACTIVE)->whereNull('dormant_at')->where('valid_from', '<=', $now)
            ->where(fn (Builder $q) => $q->whereNull('valid_until')->orWhere('valid_until', '>', $now))->pluck('subject');
        $addresses = User::query()->whereKey($subjects)->whereNull('disabled_at')
            ->when(! TestMode::enabled(), fn (EloquentBuilder $q) => $q->where('is_test_persona', false))->orderBy('id')->get(['id', 'email'])
            ->reject(fn (User $user): bool => AccessState::isBlocked(Organization::id(), AccessState::ACCOUNT, $user->id))->pluck('email')->all();
        $head = $addresses === [] ? RoleRequests::schoolHeadAddress() : null;

        return $head !== null ? [$head] : array_values(array_unique($addresses));
    }
}
