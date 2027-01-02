<?php

namespace App\Http\Middleware;

use App\Models\AccessLink;
use App\Models\User;
use App\Testing\TestMode;
use App\Transition\Access\GuestAccesses;
use App\Transition\Access\InvitationService;
use App\Transition\Access\TeacherAccess;
use App\Transition\Access\TeacherAccounts;
use App\Transition\Access\TransitionSession;
use Closure;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Data\DataChanges;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Zugang der Klassenlehrperson nach Code (Auflage 7): gültiger Link, 30 Minuten Leerlauf, 4 Stunden absolut. Handelnde
 * Person in der Historie ist der Link (Actor «access_link»), mit einem Konto über EduKSX-Ident das Konto.
 */
final class EnsureTransitionAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $data = TransitionSession::data($request);
        if ($data === null && $user instanceof User && $user->isTransitionTeacher()) {
            return $this->viaAccount($request, $user, $next);
        }
        $link = $data !== null ? AccessLink::query()->find($data['link_id']) : null;
        $now = now()->getTimestamp();
        $expired = TransitionSession::expired($request);
        // Sitzung des Core (#440) oder die Sicht, die eine Tester:in geöffnet hat
        $open = $data !== null && $link !== null && (GuestAccesses::session($data['guest'], $link) !== null || TestMode::teacherView($request, $link));
        if ($data === null || $link === null || ! $open || $expired || ! InvitationService::open($link)) {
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

        return $this->proceed($request, TeacherAccess::byLink($link), $next);
    }

    /** Mit Konto über EduKSX-Ident (#510 Paket 6g): Token und Bindung gelten bei jeder Anfrage neu. Die Dauer der Sitzung prüft {@see TransitionTeacherAccount}. */
    private function viaAccount(Request $request, User $user, Closure $next): Response
    {
        $json = $request->expectsJson() && ! $request->header('X-Inertia');
        $access = TeacherAccounts::access($request, $user);
        if ($access === null) {
            return $json ? response()->json(['message' => 'Kein Zugang zu einer Klasse.'], 403) : redirect()->route('ident.required')->setStatusCode(303);
        }

        return $this->proceed($request, $access, $next);
    }

    private function proceed(Request $request, TeacherAccess $access, Closure $next): Response
    {
        $request->attributes->set(TransitionSession::ATTRIBUTE, $access);

        DataChanges::resolveActorUsing($access->actor(...));
        try {
            return $next($request);
        } finally {
            DataChanges::resolveActorUsing(null);
        }
    }
}
