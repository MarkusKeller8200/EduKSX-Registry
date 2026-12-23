<?php

namespace App\Http\Controllers\Admin;

use App\Access\AccountLog;
use App\Access\Ident\IdentHandover;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Verwaltung\SubjectAccessController;
use App\Models\RoleRequest;
use App\Models\User;
use App\Support\Organization;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Federation\IdentityLinks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Administration › Benutzer › Zuordnung zu Ident (#433, Plan 433 Z1 bis Z3): prüfen, wer seine Rechte verliert, und
 * bestätigen. Zugeordnet wird erst auf dem Server. Jeder Aufruf verlangt einen frischen zweiten Faktor und steht mit der
 * Anzahl im Sicherheitsprotokoll; die Liste lässt sich nicht exportieren.
 */
class IdentHandoverController extends Controller
{
    public function show(Request $request): Response
    {
        $user = $this->user($request);
        $losing = IdentHandover::losing();
        $confirmation = IdentHandover::confirmation();
        AccountLog::record('access.ident_handover.viewed', Organization::id(), ['accounts_without_ident' => count($losing)], null, new Actor('user', $user->id));

        Inertia::encryptHistory();   // Namen nicht lesbar im Verlauf des Browsers
        $response = Inertia::render('admin/benutzer/ident-zuordnung', [
            'losing' => $losing,
            'primary' => count(array_filter($losing, fn (array $row): bool => $row['municipality'] !== null)),
            'selfUnlinked' => ! IdentityLinks::isLinked($user->id),
            'days' => IdentHandover::DAYS,
            'confirmation' => $confirmation === null ? null : [
                'count' => $confirmation['count'], 'reference' => $confirmation['reference'],
                'until' => $confirmation['until']->toDateString(), 'current' => $confirmation['current'],
            ],
        ])->toResponse($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    public function confirm(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $data = $request->validate([
            'count' => ['required', 'integer', 'min:0'],
            'reference' => ['required', 'string', 'min:3', 'max:50', 'regex:'.RoleRequest::REFERENCE_PATTERN, 'regex:'.SubjectAccessController::REFERENCE_DIGIT],
            'prepared' => ['accepted'],
        ], [
            'reference.regex' => 'Bitte nur die Geschäftsnummer angeben (mit mindestens einer Ziffer), keine Namen.',
            'prepared.accepted' => 'Bitte bestätigen, dass EduKSX-Ident vorbereitet ist.',
        ]);
        if (! IdentHandover::confirm($user, (int) $data['count'], trim((string) $data['reference']))) {
            throw ValidationException::withMessages(['count' => 'Die Anzahl stimmt nicht mit der Liste überein. Bitte die Liste nochmals prüfen.']);
        }

        return back()->with('status', 'Bestätigt. Der Betrieb kann die Schule innert '.IdentHandover::DAYS.' Tagen zuordnen.');
    }

    public function withdraw(Request $request): RedirectResponse
    {
        IdentHandover::withdraw($this->user($request));

        return back()->with('status', 'Bestätigung zurückgezogen.');
    }

    private function user(Request $request): User
    {
        abort_unless(IdentHandover::open(), 404);
        $user = $request->user();
        abort_unless($user instanceof User && IdentHandover::allows($user), 403);

        return $user;
    }
}
