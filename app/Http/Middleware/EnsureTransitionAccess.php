<?php

namespace App\Http\Middleware;

use App\Models\AccessLink;
use App\Transition\Access\InvitationService;
use App\Transition\Access\TransitionSession;
use Closure;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Data\DataChanges;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Zugang der Klassenlehrperson nach Code (Auflage 7): gültiger Link, 30 Minuten Leerlauf, 4 Stunden absolut. Handelnde
 * Person in der Historie ist der Link (Actor «access_link»).
 */
final class EnsureTransitionAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $data = TransitionSession::data($request);
        $link = $data !== null ? AccessLink::query()->find($data['link_id']) : null;
        $now = now()->getTimestamp();
        $expired = $data !== null && (
            $now - $data['seen_at'] > 60 * (int) config('registry.access.idle_minutes', 30)
            || $now - $data['started_at'] > 60 * (int) config('registry.access.absolute_minutes', 240)
        );
        if ($data === null || $link === null || $expired || $link->locked_at !== null || ! InvitationService::usable($link)) {
            if ($data !== null) {
                TransitionSession::end($request);
                if ($expired && $link !== null) {
                    SecurityLog::record('session.expired', $link->organization_id, ['access_link_id' => $link->id, 'area' => 'transition'], null, new Actor('access_link', $link->id));
                }
            }

            return $request->expectsJson() && ! $request->header('X-Inertia')
                ? response()->json(['message' => 'Bitte neu anmelden.'], 401)
                : redirect('/uebertritt')->with('status', 'Bitte öffnen Sie den Link aus der E-Mail erneut und fordern Sie einen Code an.');
        }

        $data['seen_at'] = $now;
        $request->session()->put(TransitionSession::KEY, $data);
        $request->attributes->set(TransitionSession::ATTRIBUTE, $link);

        DataChanges::resolveActorUsing(fn (): Actor => new Actor('access_link', $link->id));
        try {
            return $next($request);
        } finally {
            DataChanges::resolveActorUsing(null);
        }
    }
}
