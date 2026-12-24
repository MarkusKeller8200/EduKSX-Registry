<?php

namespace App\Access\Ident;

use App\Access\AccountLog;
use App\Mail\AccountNoticeMail;
use App\Models\User;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Events\IdentReconciliation;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Kann sich über EduKSX-Ident niemand anmelden, ruht die Frist nach dem Öffnen eines Kontos (GR11, EduKSX-Architektur #401 Punkt 6):
 * Der tägliche Lauf verlängert sie um jeden Tag des Ausfalls, je Frist höchstens um 30 (vorläufig, ZU PRÜFEN). Als Ausfall gilt nur,
 * was für die ganze Installation feststeht: Die Anmeldung ist ausgeschaltet oder unvollständig eingerichtet, oder nach dem
 * Zurückspielen einer Sicherung ist noch kein Abgleich gelungen. Ob EduKSX-Ident selbst antwortet, prüft die Registry noch nicht (ZU PRÜFEN).
 */
final class IdentOutage
{
    public const MAX_DAYS = 30;

    private const PAUSED = 'account.login_due_paused';

    private const RESUMED = 'account.login_due_resumed';

    public static function active(): bool
    {
        return ! IdentRoles::loginOpen() || IdentReconciliation::restorePending();
    }

    /**
     * Wie lange die Frist schon ruhte; mitnehmen, wenn sie nach dem Entsperren weiterläuft.
     *
     * @return array{ident_login_paused_days: int, ident_login_paused_on: Carbon|null}
     */
    public static function of(User $user): array
    {
        return ['ident_login_paused_days' => $user->ident_login_paused_days, 'ident_login_paused_on' => $user->ident_login_paused_on];
    }

    /** Höchstens einmal am Tag je Konto; ein zweiter Lauf am selben Tag ändert nichts. */
    public static function count(): void
    {
        if (! IdentRoles::leads()) {
            return;
        }
        self::active() ? self::pause() : self::resume();
    }

    private static function pause(): void
    {
        $running = fn (): Builder => User::query()->whereNotNull('ident_login_due_on')->where('ident_login_paused_days', '<', self::MAX_DAYS)
            ->where(fn (Builder $q) => $q->whereNull('ident_login_paused_on')->orWhere('ident_login_paused_on', '<', today()->toDateString()));
        $paused = 0;
        foreach ($running()->orderBy('id')->pluck('id') as $id) {
            $paused += (int) DB::transaction(function () use ($running, $id): bool {
                $user = $running()->whereKey($id)->lockForUpdate()->first();
                if (! $user instanceof User || $user->ident_login_due_on === null) {
                    return false;
                }
                // seit dem letzten gezählten Tag, auch wenn der Lauf einmal ausfiel
                $days = $user->ident_login_paused_on === null ? 1 : (int) $user->ident_login_paused_on->diffInDays(today());
                $days = min($days, self::MAX_DAYS - $user->ident_login_paused_days);
                $due = $user->ident_login_due_on->copy()->addDays($days);

                // ohne «geändert am»: Das Ruhen betrifft nur diese Frist, nicht die Sperre nach 12 Monaten
                return User::withoutTimestamps(fn (): bool => $user->forceFill([
                    // eine eben abgelaufene Frist endet nicht im Ausfall
                    'ident_login_due_on' => $due->max(today()), 'ident_login_paused_days' => $user->ident_login_paused_days + $days, 'ident_login_paused_on' => today(),
                ])->save());
            });
        }
        if ($paused > 0 && ! self::recorded()) {
            AccountLog::log(self::PAUSED, null, Actor::system());   // ohne Bezug zu Personen
        }
    }

    /** Die Anmeldung geht wieder: Die Frist läuft weiter, die Person erfährt das neue Ende. */
    private static function resume(): void
    {
        $ids = User::query()->whereNotNull('ident_login_paused_on')->orderBy('id')->pluck('id');
        foreach ($ids as $id) {
            DB::transaction(function () use ($id): void {
                $user = User::query()->whereKey($id)->whereNotNull('ident_login_paused_on')->lockForUpdate()->first();
                if (! $user instanceof User) {
                    return;
                }
                // bis heute zählt auch der angebrochene Teil: Es bleibt mindestens ein Tag
                $days = min((int) $user->ident_login_paused_on?->diffInDays(today()), self::MAX_DAYS - $user->ident_login_paused_days);
                User::withoutTimestamps(fn (): bool => $user->forceFill([
                    'ident_login_due_on' => $user->ident_login_due_on?->copy()->addDays($days), 'ident_login_paused_days' => $user->ident_login_paused_days + $days, 'ident_login_paused_on' => null,
                ])->save());
                // nur für den Halt offen: Nach der Frist folgt keine Sperre, das neue Ende steht auf der eigenen Seite (#508)
                if ($user->isActive() && $user->ident_hold_only_on === null && $user->ident_login_due_on !== null && $user->ident_login_due_on->toDateString() >= today()->toDateString()) {
                    Mail::to($user->email)->queue((new AccountNoticeMail('ident_login_extended', $user->name, dueOn: $user->ident_login_due_on->format('d.m.Y')))->afterCommit());
                }
            });
        }
        if (self::recorded()) {
            AccountLog::log(self::RESUMED, null, Actor::system());
        }
    }

    /** Steht im Protokoll ein Ausfall ohne Ende? Der letzte Eintrag gilt für die ganze Installation. */
    private static function recorded(): bool
    {
        return DB::table(SecurityLog::table())->whereIn('action', [self::PAUSED, self::RESUMED])->orderByDesc('id')->value('action') === self::PAUSED;
    }
}
