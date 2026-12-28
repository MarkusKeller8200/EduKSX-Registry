<?php

namespace App\Http\Middleware;

use App\Access\AccountRights;
use App\Access\HouseScope;
use App\Models\PlacementWish;
use App\Models\SecondTalkRequest;
use App\Models\TransitionClass;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Support\Organization;
use Closure;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Symfony\Component\HttpFoundation\Response;

/**
 * Zentrale Sperre «eigenes Schulhaus» (#439 R8, Auflage 1551): läuft direkt nach der Routenbindung, also vor der Bestätigung mit dem
 * zweiten Faktor. Ein Kind, das die Person mit den Rechten dieser Adresse nicht sehen darf, antwortet wie ein unbekanntes (404).
 * Seitenteile mit weiteren Rechten prüft die Seite selbst mit {@see HouseScope::granted()}.
 */
final class OwnSchoolHouse
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $route = $request->route();
        if ($user instanceof User && $route instanceof Route) {
            $abilities = self::abilities($route);
            foreach ($route->parameters() as $parameter) {
                $student = match (true) {
                    $parameter instanceof TransitionStudent => $parameter,
                    $parameter instanceof PlacementWish, $parameter instanceof SecondTalkRequest => $parameter->student,
                    default => null,
                };
                if ($student === null && ! $parameter instanceof TransitionClass) {
                    continue;
                }
                // fehlt ein Recht ganz, entscheidet wie bisher die Route (403)
                if (! array_all($abilities, fn (string $ability): bool => AccountRights::has($user, $ability))) {
                    continue;
                }
                // Die Auskunft zeigt Stammdaten: nur zu Kindern, deren Seite die Person öffnen darf (Auflage 2168)
                $sight = HouseScope::sight($user, ...$abilities, ...(in_array('subject_access.export', $abilities, true) ? ['placement_decisions.read'] : []));
                if ($student !== null ? $sight->includes($student) : $sight->includesClass($parameter)) {
                    continue;
                }
                SecurityLog::record('access.foreign_house', Organization::id(), [
                    'route' => $route->getName(), $student !== null ? 'student_id' : 'class_id' => $student->id ?? $parameter->getKey(),
                ]);
                // dieselbe Antwort wie bei einer unbekannten ID, auch als JSON (R8)
                throw (new ModelNotFoundException)->setModel($parameter::class, [(string) $parameter->getKey()]);
            }
        }

        return $next($request);
    }

    /** @return list<string> Rechte, die die Adresse mit `can:` verlangt */
    public static function abilities(Route $route): array
    {
        $abilities = [];
        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'can:')) {
                $abilities[] = explode(',', substr($middleware, 4))[0];
            }
        }

        return array_values(array_unique($abilities));
    }
}
