<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Transition\Calendar\ScheduleSubscriptions;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Kalenderabo (#667, Auflage 1805): hält je Sitzung und Tag einmal fest, dass die Person mit Leserecht arbeitet. Rollen aus
 * EduKSX-Ident kennt nur die Sitzung; ohne diesen Vermerk endet der Abruf nach der Frist von selbst.
 */
final class RenewCalendarSubscription
{
    private const SESSION = 'calendar_subscription_checked';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->hasSession() ? $request->user() : null;
        $today = today()->toDateString();
        if ($user instanceof User && $request->session()->get(self::SESSION) !== $today) {
            $request->session()->put(self::SESSION, $today);
            ScheduleSubscriptions::renew($user);
        }

        return $next($request);
    }
}
