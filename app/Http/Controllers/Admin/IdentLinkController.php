<?php

namespace App\Http\Controllers\Admin;

use App\Access\Ident\IdentLinks;
use App\Access\Ident\IdentLogin;
use App\Access\Ident\IdentNewAccounts;
use App\Access\Ident\IdentReplacement;
use App\Auth\TwoFactor;
use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureRecentTwoFactor;
use App\Models\User;
use Closure;
use EduKSX\Core\Access\LinkManagement;
use EduKSX\Core\Federation\FederationFailed;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Administration › Benutzer: Verknüpfung eines anderen Kontos mit EduKSX-Ident lösen und danach eine neue befristet
 * freigeben (#442, KONZEPT-ANMELDUNG §4a VK4 bis VK6), auch zu zweit für ein neues oder anderes Konto (#477). Ausführung und Protokoll führt der Core, die Regeln stehen in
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

    /** Die Anmeldung gehörte zu einem anderen bestehenden Konto (VK4 d, #477): dafür freigeben, eine zweite Person stimmt zu. */
    public function releaseTo(Request $request, User $user): Response
    {
        $data = $request->validate(['konto' => ['required', 'uuid']]);
        if (! $user->isActive()) {
            throw ValidationException::withMessages(['ident' => 'Das Konto ist gesperrt. Bitte zuerst entsperren.']);
        }

        return $this->manage($request, $user, 'Für das andere Konto freigegeben. Eine zweite Person der Administration stimmt innert '.LinkManagement::RELEASE_DAYS.' Tagen zu, mit dem Code der Person.',
            fn () => LinkManagement::releaseTo($request, $user->id, IdentLogin::PROVIDER, (string) $data['konto']));
    }

    /** Code der Person prüfen, bevor entschieden wird (VK4 b). Nur für die nächste Anzeige, nie gespeichert. */
    public function request(Request $request, User $user): Response
    {
        $code = $this->code($request);

        return $this->manage($request, $user, null, function () use ($request, $user, $code): void {
            $found = LinkManagement::linkRequest($request, $user->id, IdentLogin::PROVIDER, $code);
            $target = $found['target'] !== null ? User::query()->find($found['target']) : null;
            $request->session()->flash('identRequest', [
                'account' => $user->id,
                'previous' => $found['previous'],
                'target' => $target !== null ? ['id' => $target->id, 'name' => $target->name, 'email' => $target->email] : null,
                'expires_at' => Carbon::parse($found['expires_at'])->format('d.m.Y, H:i'),
            ]);
        });
    }

    /** Entscheid der zweiten Person: neues Konto oder genau das genannte andere (VK4 a, b und d). */
    public function decide(Request $request, User $user): Response
    {
        $code = $this->code($request);
        $data = $request->validate(['konto' => ['nullable', 'uuid']]);
        $target = isset($data['konto']) ? (string) $data['konto'] : null;
        if ($target === null && ! IdentNewAccounts::enabled()) {
            throw ValidationException::withMessages(['ident' => 'Neue Konten aus EduKSX-Ident sind nicht eingeschaltet. Bitte zuerst einschalten (Administration › System).']);
        }
        if ($target === null && ! IdentReplacement::replaceable($user)) {
            throw ValidationException::withMessages(['ident' => 'Für Konten einer Primarschulgemeinde entsteht kein neues Konto. Bitte dieses oder ein anderes Konto der Schulgemeinde freigeben.']);
        }

        return $this->manage($request, $user, $target === null
            ? 'Neues Konto freigegeben. Es entsteht, wenn sich die Person mit EduKSX-Ident anmeldet; dann wird dieses Konto gesperrt und steht zur Prüfung an.'
            : 'Zugestimmt. Die Person meldet sich mit EduKSX-Ident an und bestätigt das andere Konto mit Passwort und Code.',
            fn () => $target === null
                ? LinkManagement::allowNewAccount($request, $user->id, IdentLogin::PROVIDER, $code)
                : LinkManagement::agreeToTarget($request, $user->id, IdentLogin::PROVIDER, $code, $target));
    }

    private function code(Request $request): string
    {
        return (string) $request->validate(['code' => ['required', 'string', 'max:20']])['code'];
    }

    /** @param  Closure(): void  $step */
    private function manage(Request $request, User $target, ?string $done, Closure $step): Response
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
                'confirm_by_other' => IdentReplacement::BY_OTHER,
                'link_request_unknown' => 'Dieser Code passt zu keiner offenen Anfrage, oder die Freigabe gilt nicht mehr. Nach fünf Fehlversuchen warten Sie bitte fünf Minuten.',
                'link_request_other_identity' => 'Der Code gehört nicht zur gelösten Anmeldung. Ein neues oder anderes Konto lässt sich damit nicht freigeben.',
                'link_target_refused' => 'Dieses Konto ist dafür nicht oder nicht mehr zulässig. Es muss offen und noch nicht verknüpft sein, zur selben Schule gehören und ein eigenes Passwort haben.',
                default => IdentLinks::managementProblem($actor, $target) ?? 'Der Stand hat sich inzwischen geändert. Bitte die Seite neu laden.',
            }]);
        }

        return $done === null ? back() : back()->with('status', $done);
    }
}
