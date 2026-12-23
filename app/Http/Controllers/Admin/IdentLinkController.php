<?php

namespace App\Http\Controllers\Admin;

use App\Access\Ident\IdentLinks;
use App\Access\Ident\IdentLogin;
use App\Auth\TwoFactor;
use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureRecentTwoFactor;
use App\Models\User;
use Closure;
use EduKSX\Core\Access\LinkManagement;
use EduKSX\Core\Federation\FederationFailed;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Administration › Benutzer: Verknüpfung eines anderen Kontos mit EduKSX-Ident lösen und danach eine neue befristet
 * freigeben (#442, KONZEPT-ANMELDUNG §4a VK4 bis VK6). Ausführung und Protokoll führt der Core, die Regeln stehen in
 * IdentLinks::managementProblem.
 */
class IdentLinkController extends Controller
{
    public function unlink(Request $request, User $user): Response
    {
        return $this->manage($request, $user, 'Verknüpfung mit EduKSX-Ident gelöst. Neu verknüpfen kann die Person erst nach einer Freigabe.', function () use ($request, $user): void {
            $links = array_filter(LinkManagement::links($request, $user->id), fn (array $link): bool => $link['provider'] === IdentLogin::PROVIDER);
            if ($links === []) {
                throw FederationFailed::because('unlink_refused');
            }
            foreach ($links as $link) {
                LinkManagement::unlinkFor($request, $link['id']);
            }
        });
    }

    public function release(Request $request, User $user): Response
    {
        if (! $user->isActive()) {
            throw ValidationException::withMessages(['ident' => 'Das Konto ist gesperrt. Bitte zuerst entsperren.']);
        }

        return $this->manage($request, $user, 'Neue Verknüpfung freigegeben. Die Freigabe gilt '.LinkManagement::RELEASE_DAYS.' Tage.',
            fn () => LinkManagement::release($request, $user->id, IdentLogin::PROVIDER));
    }

    /** @param  Closure(): void  $step */
    private function manage(Request $request, User $target, string $done, Closure $step): Response
    {
        abort_unless(IdentLogin::enabled(), 404);
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        TwoFactor::shareWithCore($request);
        try {
            $step();
        } catch (FederationFailed $e) {
            if ($e->reason === 'step_up_failed') {
                return EnsureRecentTwoFactor::stepUp($request);
            }
            throw ValidationException::withMessages(['ident' => match ($e->reason) {
                'release_by_other' => IdentLinks::RELEASE_BY_OTHER,
                'unlink_no_other_login' => IdentLinks::ONLY_LOGIN,
                default => IdentLinks::managementProblem($actor, $target) ?? 'Der Stand hat sich inzwischen geändert. Bitte die Seite neu laden.',
            }]);
        }

        return back()->with('status', $done);
    }
}
