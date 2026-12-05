<?php

namespace App\Transition\Access;

use App\Jobs\SendTransitionMail;
use App\Mail\InvitationMail;
use App\Models\AccessLink;
use App\Models\EmailDispatch;
use App\Models\TransitionClass;
use App\Models\TransitionTeacher;
use App\Support\Organization;
use App\Transition\ClassStatus;
use App\Transition\RoundStatus;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Einladungen der Klassenlehrpersonen (Stories C1, C3, Konzept §3): je Klasse und Lehrperson ein persönlicher Link,
 * «neu senden» macht den alten ungültig, Widerruf und Entsperren durch die Verwaltung. Sicherheitsprotokoll nur mit IDs.
 */
final class InvitationService
{
    public function issue(TransitionClass $class, TransitionTeacher $teacher): AccessLink
    {
        $round = $class->round;
        if ($round->status !== RoundStatus::Open) {
            throw new InvalidArgumentException('Zugänge können erst versendet werden, wenn die Einschulung offen ist.');
        }
        if (! $class->teachers()->whereKey($teacher->id)->exists()) {
            throw new InvalidArgumentException('Die Lehrperson gehört nicht zu dieser Klasse.');
        }
        ['token' => $token, 'hash' => $hash] = AccessToken::generate();
        $expires = $this->expiry($round->links_valid_until_on);

        $link = DB::transaction(function () use ($class, $teacher, $token, $hash, $expires, $round): AccessLink {
            // alter Link wird ungültig
            AccessLink::query()->where('transition_class_id', $class->id)->where('transition_teacher_id', $teacher->id)
                ->whereNull('revoked_at')->get()->each(fn (AccessLink $old) => $old->forceFill(['revoked_at' => now()])->save());
            $link = AccessLink::query()->create([
                'transition_class_id' => $class->id,
                'transition_teacher_id' => $teacher->id,
                'token_hash' => $hash,
                'expires_at' => $expires,
            ]);
            $link->forceFill(['sent_at' => now()])->save();
            if ($class->status === ClassStatus::Pending) {
                $class->forceFill(['status' => ClassStatus::LinkSent])->save();
            }
            $dispatch = EmailDispatch::query()->create([
                'transition_round_id' => $round->id,
                'access_link_id' => $link->id,
                'message_type' => 'access_link',
                'recipient_email' => $teacher->email,
                'status' => 'queued',
            ]);
            SendTransitionMail::dispatch($dispatch->id, $dispatch->organization_id, new InvitationMail(
                trim($teacher->given_name.' '.$teacher->family_name),
                $class->name,
                $class->school->name,
                url('/uebertritt').'#t='.$token,
                $round->submission_due_on->format('d.m.Y'),
                $expires->format('d.m.Y'),
            ))->afterCommit();

            return $link;
        });
        SecurityLog::record('invitation.sent', Organization::id(), ['access_link_id' => $link->id, 'class_id' => $class->id]);

        return $link;
    }

    public function revoke(AccessLink $link): void
    {
        $link->forceFill(['revoked_at' => now()])->save();
        SecurityLog::record('invitation.revoked', Organization::id(), ['access_link_id' => $link->id]);
    }

    public function unlock(AccessLink $link): void
    {
        $link->forceFill(['locked_at' => null, 'failed_code_attempts' => 0])->save();
        SecurityLog::record('invitation.unlocked', Organization::id(), ['access_link_id' => $link->id]);
    }

    /** Ablauf: Gültigkeit der Einschulung (Ende des Tages), höchstens 90 Tage ab heute. */
    public function expiry(Carbon $validUntil): Carbon
    {
        $max = now()->addDays((int) config('registry.access.link_max_days', 90));
        $end = $validUntil->copy()->endOfDay();

        return $end->lessThan($max) ? $end : $max;
    }

    /** Aktiver Link zum Token (nicht widerrufen, nicht abgelaufen, Einschulung offen), sonst null. Generisch: kein Grund. */
    public static function findActive(string $token): ?AccessLink
    {
        if (! AccessToken::looksValid($token)) {
            return null;
        }
        $link = AccessLink::query()->where('token_hash', AccessToken::hash($token))->first();

        return $link !== null && self::usable($link) ? $link : null;
    }

    public static function usable(AccessLink $link): bool
    {
        return $link->revoked_at === null
            && $link->expires_at->isFuture()
            && $link->transitionClass->round->status === RoundStatus::Open;
    }
}
