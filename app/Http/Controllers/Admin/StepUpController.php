<?php

namespace App\Http\Controllers\Admin;

use App\Access\AccountRights;
use App\Access\Ident\IdentRoles;
use App\Auth\PurposeConfirmation;
use App\Auth\TwoFactor;
use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureRecentTwoFactor;
use App\Models\User;
use App\Support\HomeRoute;
use App\Testing\TestMode;
use EduKSX\Core\Auth\LocalLogin;
use EduKSX\Core\Data\Actor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Frische Bestätigung mit dem zweiten Faktor (Middleware EnsureRecentTwoFactor, Auflage 85). */
class StepUpController extends Controller
{
    private const ATTEMPTS = 5;

    public function show(Request $request): Response|HttpResponse
    {
        if (IdentRoles::session($request)) {
            return EnsureRecentTwoFactor::viaIdent($request);
        }
        $admin = $this->isAdministration($request);

        // ohne Administration (#111): Bestätigung ausserhalb von /admin, im Layout der Verwaltung
        return Inertia::render('admin/bestaetigen', [
            'action' => $admin ? route('admin.step-up.verify', [], false) : route('step-up.verify', [], false),
            'layout' => $admin ? 'administration' : 'admin',
        ]);
    }

    private function isAdministration(Request $request): bool
    {
        return $request->user() instanceof User && AccountRights::has($request->user(), 'administration.access');
    }

    /** Mit EduKSX-Ident in einem neuen Tab bestätigen (#584): Die Seite mit den Eingaben bleibt im ersten Tab offen. */
    public function tab(Request $request): RedirectResponse|HttpResponse
    {
        if (! IdentRoles::session($request)) {
            return redirect()->route('step-up');
        }
        $request->session()->put('url.intended', route('step-up.done'));
        PurposeConfirmation::startTab($request, $request->query(PurposeConfirmation::PARAMETER));

        return EnsureRecentTwoFactor::viaIdent($request);
    }

    /** Ziel im neuen Tab nach der Rückkehr von EduKSX-Ident. */
    public function done(Request $request): Response
    {
        PurposeConfirmation::finishTab($request);

        return Inertia::render('bestaetigt', ['confirmed' => TwoFactor::isFresh($request, TwoFactor::minutes())]);
    }

    public function verify(Request $request, TwoFactor $twoFactor): RedirectResponse|HttpResponse
    {
        if (IdentRoles::session($request)) {
            return EnsureRecentTwoFactor::staysOnPage($request) ? EnsureRecentTwoFactor::stepUp($request) : EnsureRecentTwoFactor::viaIdent($request);
        }
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);
        /** @var User $user */
        $user = $request->user();
        $key = 'registry-step-up:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, self::ATTEMPTS)) {
            LocalLogin::log('login.locked', $user->organization_id, new Actor('user', $user->id), ['step' => 'step_up']);

            throw ValidationException::withMessages(['code' => 'Zu viele Versuche. Bitte in '.RateLimiter::availableIn($key).' Sekunden nochmals.']);
        }
        // Testmodus (KONZEPT-ADMIN AD23, nur dev): eine Testperson bestätigt mit dem Code der echten Tester:in
        $tester = TestMode::isPersona($user) ? TestMode::tester($request) : null;
        if (! $twoFactor->check($tester ?? $user, (string) $data['code'])) {
            RateLimiter::hit($key, 300);
            LocalLogin::log('login.failed', $user->organization_id, new Actor('user', $user->id), ['step' => 'step_up']);

            throw ValidationException::withMessages(['code' => 'Der Code stimmt nicht.']);
        }
        RateLimiter::clear($key);
        $request->session()->put(TwoFactor::SESSION_STEP_UP, now()->getTimestamp());
        PurposeConfirmation::confirm($request, $request->query(PurposeConfirmation::PARAMETER));
        LocalLogin::log('mfa.step_up', $user->organization_id, new Actor('user', $user->id));

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->noContent();   // Fenster über der Seite (#584): sie bleibt mit den Eingaben stehen
        }

        return redirect()->intended($this->isAdministration($request) ? route('admin.benutzer.index') : HomeRoute::for($user))->with('status', 'Bestätigt. Sie können die Aktion jetzt ausführen.');
    }
}
