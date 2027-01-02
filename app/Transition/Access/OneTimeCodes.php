<?php

namespace App\Transition\Access;

use App\Jobs\SendTeacherCode;
use App\Models\AccessLink;
use App\Models\EmailDispatch;
use App\Support\Organization;
use EduKSX\Core\Access\GuestAccess;
use EduKSX\Core\Access\GuestSession;
use EduKSX\Core\Access\GuestStep;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;

/**
 * Einmalcodes der Klassenlehrperson (Konzept §3, Auflage 5) über eduksx/core (#440): 8 Zeichen, 10 Minuten gültig, 5 Versuche je Code,
 * 1 Code je Minute und 10 je Tag; nach 10 Fehlversuchen ist der Zugang gesperrt, entsperren kann nur die Verwaltung. Versand nur an die
 * gebundene Adresse und erst auf Knopfdruck (Linkprüfer verbrauchen nichts). Zur Anmeldung gilt {@see GuestAccess}, in der laufenden
 * Sitzung (Rückseite) {@see GuestStep}.
 */
final class OneTimeCodes
{
    public const SENT = 'sent';

    public const TOO_SOON = 'too_soon';

    public const DAILY_LIMIT = 'daily_limit';

    public const WRONG = 'wrong';

    public const LOCKED = 'locked';

    public const OK = 'ok';

    /**
     * Code zur Anmeldung senden. Die Bestätigung (`challenge`) gehört nur in die Serversitzung.
     *
     * @return array{result: string, challenge: string|null}
     */
    public function send(AccessLink $link, #[\SensitiveParameter] string $token): array
    {
        $issued = InvitationService::open($link) ? GuestAccess::requestCode($token, GuestAccess::MAIL) : null;
        if ($issued === null || $issued['id'] !== $link->guest_access_id) {
            return ['result' => GuestAccesses::dailyLimitReached($link->guest_access_id) ? self::DAILY_LIMIT : self::TOO_SOON, 'challenge' => null];
        }
        self::queue($link, $issued['code_id'], false);

        return ['result' => self::SENT, 'challenge' => $issued['challenge']];
    }

    /** Code in der laufenden Sitzung senden (Rückseite). */
    public function sendStep(AccessLink $link, string $sessionId): string
    {
        $codeId = InvitationService::open($link) && GuestAccesses::session($sessionId, $link) !== null ? GuestStep::request($sessionId, Organization::id(), GuestAccess::MAIL) : null;
        if ($codeId === null) {
            return GuestAccesses::dailyLimitReached($link->guest_access_id, 'guest_access_steps') ? self::DAILY_LIMIT : self::TOO_SOON;
        }
        self::queue($link, $codeId, true);

        return self::SENT;
    }

    /** Code zur Anmeldung prüfen: die Sitzung des Core oder WRONG bzw. LOCKED. */
    public function verify(AccessLink $link, #[\SensitiveParameter] string $token, #[\SensitiveParameter] string $code, #[\SensitiveParameter] ?string $challenge): GuestSession|string
    {
        $link->refresh();
        $session = InvitationService::open($link) ? GuestAccess::redeem($token, $code, $challenge) : null;
        if ($session !== null && $session->accessId === $link->guest_access_id) {
            GuestAccesses::mirror($link);

            return $session;
        }

        return self::failed($link);
    }

    /** Code in der laufenden Sitzung prüfen: OK, WRONG oder LOCKED. */
    public function confirm(AccessLink $link, string $sessionId, #[\SensitiveParameter] string $code): string
    {
        $link->refresh();
        if (InvitationService::open($link) && GuestAccesses::session($sessionId, $link) !== null && GuestStep::confirm($sessionId, Organization::id(), $code)) {
            return self::OK;
        }

        return self::failed($link);
    }

    /** «ABCD EFGH» zum Lesen in der Mail */
    public static function format(#[\SensitiveParameter] string $code): string
    {
        return substr($code, 0, 4).' '.substr($code, 4);
    }

    public static function minutes(): int
    {
        return intdiv(min(GuestAccess::ON_DEMAND_TTL, (int) config('eduksx.guest_access.code_ttl', GuestAccess::ON_DEMAND_TTL)), 60);
    }

    private static function failed(AccessLink $link): string
    {
        $lockedNow = GuestAccesses::mirror($link);
        $actor = new Actor('access_link', $link->id);
        SecurityLog::record('code.failed', Organization::id(), ['access_link_id' => $link->id], null, $actor);
        if ($lockedNow) {
            SecurityLog::record('invitation.locked', Organization::id(), ['access_link_id' => $link->id], null, $actor);
        }

        return InvitationService::open($link) ? self::WRONG : self::LOCKED;
    }

    private static function queue(AccessLink $link, string $codeId, bool $step): void
    {
        $dispatch = EmailDispatch::query()->create([
            'transition_round_id' => $link->transitionClass->transition_round_id,
            'access_link_id' => $link->id,
            'message_type' => 'one_time_code',
            'recipient_email' => $link->teacher->email,
            'status' => 'queued',
        ]);
        SendTeacherCode::dispatch($dispatch->id, $dispatch->organization_id, $codeId, $step)->afterCommit();
        SecurityLog::record('code.requested', Organization::id(), ['access_link_id' => $link->id], null, new Actor('access_link', $link->id));
    }
}
