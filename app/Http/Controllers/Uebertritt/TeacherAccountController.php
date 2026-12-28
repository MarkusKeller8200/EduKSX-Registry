<?php

namespace App\Http\Controllers\Uebertritt;

use App\Access\AccountDisclosure;
use App\Access\AccountLog;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\RegistrySettings;
use App\Transition\Access\TeacherAccounts;
use App\Transition\Access\TransitionSession;
use EduKSX\Core\Data\Actor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Konto der abgebenden Klassenlehrperson (#510 Paket 6g): Auskunft über sich selbst und Wahl der Klasse. */
class TeacherAccountController extends Controller
{
    /** Auskunft (Auflage 1542): Das Konto steht in keiner Liste der Schule, darum sieht die Person ihre Angaben selbst, auch ohne Zugang zu einer Klasse. */
    public function show(Request $request): Response
    {
        $user = $this->account($request);
        AccountLog::log('subject_access.own_account_viewed', $user->organization_id, new Actor('user', $user->id), ['user_id' => $user->id]);

        // Menü der Klasse nur mit gültigem Zugang
        $access = TeacherAccounts::access($request, $user);
        $request->attributes->set(TransitionSession::ATTRIBUTE, $access);

        return Inertia::render('uebertritt/angaben', [
            'sections' => AccountDisclosure::of($user),
            'contact' => RegistrySettings::contact(),
            'has_class' => $access !== null,
        ]);
    }

    public function choose(Request $request): RedirectResponse
    {
        $data = $request->validate(['class_id' => ['required', 'uuid']]);
        abort_unless(TeacherAccounts::choose($request, $this->account($request), (string) $data['class_id']), 404);

        return redirect()->route('uebertritt.class');
    }

    private function account(Request $request): User
    {
        $user = $request->user();

        return $user instanceof User && $user->isTransitionTeacher() ? $user : abort(404);
    }
}
