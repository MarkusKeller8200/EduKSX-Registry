<?php

namespace App\Transition\Calendar;

use App\Models\AccessLink;
use App\Models\TeacherCalendarSubscription;
use App\Models\TransitionClass;
use App\Support\Organization;
use App\Transition\Access\InvitationService;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Persönliche Adresse, unter der Outlook oder Apple Kalender den Terminplan einer Klassenlehrperson abholen (#677, Auflagen
 * 1811–1813).
 *
 * - Zufällig, nur als Prüfwert gespeichert und nur direkt nach dem Erstellen sichtbar. Eine neue Adresse ersetzt die alte.
 * - Gebunden an den Zugang zur Klasse: Wird er widerrufen oder ersetzt (neuer Link, neue E-Mail-Adresse, Abschluss), löscht
 *   {@see AccessLink} das Abo. Ein neuer Zugang belebt es nicht wieder.
 * - Bei jedem Abruf zählt der heutige Stand: Zugang gültig und nicht gesperrt, Lehrperson noch in der Klasse.
 */
final class TeacherSubscriptions
{
    private const TOKEN_LENGTH = 48;

    /** Neue Adresse erstellen; eine bestehende gilt ab sofort nicht mehr. Liefert den geheimen Teil, einmalig. */
    public static function create(AccessLink $link): string
    {
        $token = Str::random(self::TOKEN_LENGTH);
        DB::transaction(function () use ($link, $token): void {
            // unter Sperre: kein Abo entsteht neben einem gleichzeitigen Widerruf
            $current = AccessLink::query()->whereKey($link->id)->lockForUpdate()->first();
            abort_unless($current !== null && self::active($current), 403);
            TeacherCalendarSubscription::query()->where('access_link_id', $link->id)->delete();
            TeacherCalendarSubscription::query()->create(['access_link_id' => $link->id, 'token_hash' => self::hash($token)]);
            SecurityLog::record('teacher_calendar_subscription.created', Organization::id(), ['access_link_id' => $link->id]);
        });

        return $token;
    }

    public static function end(AccessLink $link): void
    {
        DB::transaction(function () use ($link): void {
            if (TeacherCalendarSubscription::query()->where('access_link_id', $link->id)->delete() > 0) {
                SecurityLog::record('teacher_calendar_subscription.ended', Organization::id(), ['access_link_id' => $link->id]);
            }
        });
    }

    public static function of(AccessLink $link): ?TeacherCalendarSubscription
    {
        return TeacherCalendarSubscription::query()->where('access_link_id', $link->id)->first();
    }

    /** Klasse, deren Terminplan diese Adresse jetzt zeigt; sonst null, ohne Grund. */
    public static function classFor(#[\SensitiveParameter] string $token): ?TransitionClass
    {
        $link = TeacherCalendarSubscription::query()->where('token_hash', self::hash($token))->first()?->accessLink;

        return $link !== null && self::active($link) ? $link->transitionClass : null;
    }

    private static function active(AccessLink $link): bool
    {
        return InvitationService::usable($link)
            && $link->locked_at === null
            && $link->transitionClass->teachers()->whereKey($link->transition_teacher_id)->exists();
    }

    private static function hash(#[\SensitiveParameter] string $token): string
    {
        return hash('sha256', $token);
    }
}
