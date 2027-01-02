<?php

namespace App\Http\Middleware;

use App\Models\ParentAccess;
use App\Testing\TestMode;
use App\Transition\Access\GuestAccesses;
use App\Transition\ClassAssignment\ClassAnnouncement;
use App\Transition\Parents\Access\LoginWithoutLetter;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\Access\ParentSession;
use Closure;
use EduKSX\Core\Data\DataChanges;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sitzung des Elternzugangs (#224 E1b, Auflage 736): gültiger Zugang, gleiche `session_version`, 15 Minuten Leerlauf,
 * 1 Stunde absolut. Sonst endet die Sitzung (Historie geleert) und die Person landet auf «Abgemeldet». Handelnde Person
 * in der Historie ist der Zugang (Actor «parent_access»). Seiten mit Sitzung tragen keine Kind-ID in der Adresse.
 */
final class EnsureParentSession
{
    /** Leerlauf oder Höchstdauer abgelaufen (ui-designer) */
    public const EXPIRED = 'Ihre Sitzung ist abgelaufen. Öffnen Sie den Link aus der E-Mail und melden Sie sich neu an.';

    public const ONLY_CLASS = 'Ihre Eingabe ist nicht gespeichert: Hier sehen Sie jetzt nur noch die Klassenzuteilung. Bitte wenden Sie sich an die Sekundarschule.';

    /** Seiten für nur informationsberechtigte Personen; alles andere und alles Neue gibt 404 */
    public const READ_ONLY = ['eltern.overview', 'eltern.class', 'eltern.details'];

    public function handle(Request $request, Closure $next): Response
    {
        $data = ParentSession::data($request);
        /** @var ParentAccess|null $access */
        $access = $data !== null ? ParentAccess::query()->with(['guardian', 'student.round'])->find($data['access_id']) : null;
        $expired = $data !== null && ParentSession::expired($data);
        if ($data === null || $access === null || $expired || $access->session_version !== $data['version'] || ! ((ParentAccessService::usable($access) && GuestAccesses::session($data['guest'], $access) !== null) || TestMode::parentView($request, $access))) {
            if ($data !== null) {
                ParentSession::end($request);
                if ($expired && $access !== null) {
                    SecurityLog::record('session.expired', $access->organization_id, ['parent_access_id' => $access->id, 'area' => 'parents'], null, ParentAccessService::actor($access));
                }
            }

            return $request->expectsJson() && ! $request->header('X-Inertia')
                ? response()->json(['message' => 'Bitte neu anmelden.'], 401)
                : redirect('/eltern/abgemeldet')->with('status', match (true) {
                    $expired => self::EXPIRED,
                    $data !== null => 'Ihre Sitzung ist beendet. Bitte öffnen Sie den Link aus der E-Mail erneut und melden Sie sich an.',
                    default => 'Bitte öffnen Sie den Link aus der E-Mail und melden Sie sich an.',
                });
        }

        // ohne Brief (#745, #1046): nur die geprüften Seiten und Aktionen; jeder Seitenaufruf kommt ins Protokoll, ohne Adresse
        if (LoginWithoutLetter::applies($access)) {
            abort_unless($request->routeIs(...LoginWithoutLetter::ROUTES), 404);
            if ($request->isMethodSafe()) {
                SecurityLog::record('parent_access.viewed', $access->organization_id, ['parent_access_id' => $access->id, 'page' => $request->route()?->getName()], null, ParentAccessService::actor($access));
            }
        }

        // nur informationsberechtigt (#877): lesen, nichts melden, kein Termin
        if (! $access->guardian->parental()) {
            abort_unless($request->isMethodSafe() && $request->routeIs(...self::READ_ONLY), 404);
        }

        // Klassenzuteilung (#739, Auflage 2044): In diesen Tagen gibt es nur diese Seite, auch in laufenden Sitzungen; sonst gibt es sie nicht
        $announced = ClassAnnouncement::open($access->student->round);
        if ($announced !== $request->routeIs('eltern.class')) {
            $redirect = redirect($announced ? '/eltern/klasse' : '/eltern/uebersicht', 303);

            return $announced && ! $request->isMethodSafe() ? $redirect->with('status', self::ONLY_CLASS) : $redirect;
        }

        $data['seen_at'] = now()->getTimestamp();
        $request->session()->put(ParentSession::KEY, $data);
        $request->attributes->set(ParentSession::ATTRIBUTE, $access);

        DataChanges::resolveActorUsing(fn () => ParentAccessService::actor($access));
        try {
            return $next($request);
        } finally {
            DataChanges::resolveActorUsing(null);
        }
    }
}
