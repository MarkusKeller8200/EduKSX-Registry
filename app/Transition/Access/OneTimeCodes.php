<?php

namespace App\Transition\Access;

use App\Jobs\SendTransitionMail;
use App\Mail\OneTimeCodeMail;
use App\Models\AccessLink;
use App\Models\EmailDispatch;
use App\Models\OneTimeCode;
use App\Support\HashKey;
use App\Support\Organization;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Einmalcodes zum Zugang (Konzept §3, Auflage 5): 6 Ziffern, nur HMAC gespeichert, 10 Minuten gültig, 5 Versuche je
 * Code, 10 Codes je Tag, nach 15 Fehlversuchen ist der Link gesperrt (Entsperren nur durch die Verwaltung). Versand
 * nur an die gebundene Adresse, erst auf Knopfdruck (Linkprüfer verbrauchen nichts).
 */
final class OneTimeCodes
{
    public const SENT = 'sent';

    public const TOO_SOON = 'too_soon';

    public const DAILY_LIMIT = 'daily_limit';

    public const OK = 'ok';

    public const WRONG = 'wrong';

    public const LOCKED = 'locked';

    /** Code senden; gibt SENT, TOO_SOON oder DAILY_LIMIT zurück. */
    public function send(AccessLink $link): string
    {
        $key = 'registry-code-send:'.$link->id;
        if (RateLimiter::tooManyAttempts($key, 1)) {
            return self::TOO_SOON;
        }
        $today = OneTimeCode::query()->where('access_link_id', $link->id)->where('created_at', '>=', now()->subDay())->count();
        if ($today >= (int) config('registry.access.codes_per_day', 10)) {
            return self::DAILY_LIMIT;
        }
        RateLimiter::hit($key, (int) config('registry.access.code_resend_seconds', 60));

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $minutes = (int) config('registry.access.code_minutes', 10);
        DB::transaction(function () use ($link, $code, $minutes): void {
            // ältere Codes gelten nicht mehr
            OneTimeCode::query()->where('access_link_id', $link->id)->whereNull('consumed_at')->update(['consumed_at' => now()]);
            OneTimeCode::query()->create([
                'access_link_id' => $link->id,
                'code_hash' => self::hash($link, $code),
                'expires_at' => now()->addMinutes($minutes),
            ]);
            $dispatch = EmailDispatch::query()->create([
                'transition_round_id' => $link->transitionClass->transition_round_id,
                'access_link_id' => $link->id,
                'message_type' => 'one_time_code',
                'recipient_email' => $link->teacher->email,
                'status' => 'queued',
            ]);
            SendTransitionMail::dispatch($dispatch->id, $dispatch->organization_id, (new OneTimeCodeMail($code, $minutes))->signedBy($link->transitionClass->sending_municipality_id))->afterCommit();
        });
        SecurityLog::record('code.requested', Organization::id(), ['access_link_id' => $link->id], null, new Actor('access_link', $link->id));

        return self::SENT;
    }

    /** Code prüfen; gibt OK, WRONG oder LOCKED zurück. */
    public function verify(AccessLink $link, string $code): string
    {
        if ($link->locked_at !== null) {
            return self::LOCKED;
        }
        $code = (string) preg_replace('/\s+/', '', $code);
        $current = OneTimeCode::query()->where('access_link_id', $link->id)->whereNull('consumed_at')
            ->where('expires_at', '>', now())->orderByDesc('created_at')->first();

        // Versuch atomar zählen: gleichzeitige Anfragen können die Grenze nicht überschreiten
        $counted = $current !== null && OneTimeCode::query()->whereKey($current->id)
            ->where('attempt_count', '<', (int) config('registry.access.code_attempts', 5))
            ->increment('attempt_count') === 1;
        if ($current !== null && $counted) {
            if (preg_match('/^\d{6}$/', $code) === 1 && hash_equals($current->code_hash, self::hash($link, $code))) {
                $current->forceFill(['consumed_at' => now()])->save();
                $link->forceFill(['last_used_at' => now()])->save();

                return self::OK;
            }
        }

        $failures = $link->failed_code_attempts + 1;
        $locked = $failures >= (int) config('registry.access.lock_after_failures', 15);
        $link->forceFill(['failed_code_attempts' => $failures, 'locked_at' => $locked ? now() : null])->save();
        $actor = new Actor('access_link', $link->id);
        SecurityLog::record('code.failed', Organization::id(), ['access_link_id' => $link->id], null, $actor);
        if ($locked) {
            SecurityLog::record('invitation.locked', Organization::id(), ['access_link_id' => $link->id], null, $actor);

            return self::LOCKED;
        }

        return self::WRONG;
    }

    public static function hash(AccessLink $link, string $code): string
    {
        return hash_hmac('sha256', $link->id.'|'.$code, HashKey::get());
    }
}
