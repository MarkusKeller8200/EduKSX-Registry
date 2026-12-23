<?php

namespace App\Access;

use App\Mail\AccessReviewMail;
use App\Models\User;
use App\Support\Organization;
use Carbon\CarbonImmutable;
use EduKSX\Core\Access\AssignmentReviewOverdue;
use EduKSX\Core\Access\AssignmentReviewsDue;
use EduKSX\Core\Access\Assignments;
use EduKSX\Core\Access\LastOrgAdminSuspended;
use EduKSX\Core\Security\SecurityHoldOverdue;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Fällige Überprüfungen von Zuweisungen und Halten per Mail melden (#425, Plan 322 M16). Der Core löst die Ereignisse in
 * seinem täglichen Lauf aus; hier steht, wer sie erhält und wie oft.
 *
 * - Mail ohne Kennung, Namen und Geschäftsnummer; höchstens eine je Woche und Anlass.
 * - Hat niemand die zuständige Funktion, geht sie an die Funktionsadresse der Schulleitung.
 */
final class AccessReviewNotice
{
    private const CONTROL = ['board.president', 'governance.security_officer', 'governance.data_protection_officer'];

    private const DAYS = 7;

    public static function register(): void
    {
        Event::listen(fn (AssignmentReviewsDue $event) => self::send('reviews_due', $event->organizationId, [Assignments::ORG_ADMIN], [
            'anzahl' => (string) $event->count,
            'frist' => CarbonImmutable::instance($event->deadline)->setTimezone('Europe/Zurich')->format('d.m.Y'),
        ]));
        Event::listen(fn (AssignmentReviewOverdue $event) => self::send($event->escalated ? 'review_escalated' : 'review_overdue', $event->organizationId, self::CONTROL));
        Event::listen(fn (LastOrgAdminSuspended $event) => self::send('last_admin_suspended', $event->organizationId, self::CONTROL));
        Event::listen(fn (SecurityHoldOverdue $event) => self::send('hold_overdue', $event->organizationId, self::CONTROL));
    }

    /**
     * @param  list<string>  $functions
     * @param  array<string, string>  $values
     */
    private static function send(string $kind, string $organizationId, array $functions, array $values = []): void
    {
        try {
            // bei mehreren Schulen läuft der Befehl je Schule; eine fremde meldet ihr eigener Lauf
            if ($organizationId !== Organization::id()) {
                return;
            }
            $recipients = self::recipients($functions);
            $key = 'registry.access_review_notice.'.$organizationId.'.'.$kind;
            if ($recipients === [] || ! Cache::add($key, true, now()->addDays(self::DAYS))) {
                return;
            }
            foreach ($recipients as $address) {
                Mail::to($address)->queue(new AccessReviewMail($kind, $values));
            }
        } catch (Throwable $e) {
            isset($key) && Cache::forget($key);   // nicht eingereiht: der nächste Lauf versucht es wieder
            report($e);   // der Lauf des Core geht weiter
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
            ->where('state', Assignments::ACTIVE)->where('valid_from', '<=', $now)
            ->where(fn (Builder $q) => $q->whereNull('valid_until')->orWhere('valid_until', '>', $now))->pluck('subject');
        $addresses = User::query()->whereKey($subjects)->whereNull('disabled_at')->orderBy('id')->pluck('email')->all();
        $head = $addresses === [] ? RoleRequests::schoolHeadAddress() : null;

        return $head !== null ? [$head] : array_values(array_unique($addresses));
    }
}
