<?php

namespace App\Http\Controllers\Admin;

use App\Auth\TwoFactor;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Testing\TestMode;
use EduKSX\Core\Auth\LocalLogin;
use EduKSX\Core\Data\Actor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Frische Bestätigung mit dem zweiten Faktor (Middleware EnsureRecentTwoFactor, Auflage 85). */
class StepUpController extends Controller
{
    private const ATTEMPTS = 5;

    public function show(): Response
    {
        return Inertia::render('admin/bestaetigen');
    }

    public function verify(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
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
        LocalLogin::log('mfa.step_up', $user->organization_id, new Actor('user', $user->id));

        return redirect()->intended(route('admin.benutzer.index'))->with('status', 'Bestätigt. Sie können die Aktion jetzt ausführen.');
    }
}
