<?php

namespace App\Http\Controllers\Eltern;

use App\Http\Controllers\Controller;
use App\Support\RegistrySettings;
use App\Transition\Parents\Access\ParentSession;
use App\Transition\Parents\ParentPortal;
use App\Transition\Parents\Pending\PendingSubmissions;
use App\Transition\Parents\Wishes\ParentWishes;
use App\Transition\Process\PlacementWishes;
use App\Transition\Process\WishReason;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Einteilungsgesuch im Elternzugang (#746, U102): stellen, ersetzen und zurückziehen bis zur Frist. Kind und Person nur aus
 * der Sitzung, ein fremdes Gesuch gibt 404. Ohne den Systemschalter gibt es die Seite nicht (404).
 */
class WishController extends Controller
{
    /** Erlaubte Props der Seite (zusätzlich zu den gemeinsamen Angaben); geprüft im Test */
    public const PROPS = ['portal', 'wishes', 'open', 'due_on', 'kinds', 'houses', 'reasons', 'session'];

    public function show(Request $request): Response
    {
        self::assertEnabled();
        $access = ParentSession::access($request);
        $open = ParentWishes::open($access->student);

        return Inertia::render('eltern/gesuch', [
            'portal' => ParentPortal::header($access),
            'wishes' => ParentWishes::forParent($access),
            'open' => $open,
            'due_on' => $access->student->round->placement_requests_due_on?->toDateString(),
            'kinds' => ParentWishes::kinds(),
            'houses' => $open ? PlacementWishes::houseOptions() : [],
            'reasons' => WishReason::options(),
            'session' => ParentSession::remaining($request),
        ]);
    }

    public function store(Request $request, ParentWishes $wishes): RedirectResponse
    {
        self::assertEnabled();
        $access = ParentSession::access($request);
        $wishes->save($access, $request->all());

        return redirect('/eltern/gesuch')->with('status', PendingSubmissions::needed($access) ? PendingSubmissions::RECEIVED : 'Ihr Gesuch ist eingegangen.');
    }

    public function destroy(Request $request, string $wish, ParentWishes $wishes): RedirectResponse
    {
        self::assertEnabled();
        $access = ParentSession::access($request);
        $result = $wishes->withdraw($access, $wish);
        abort_if($result === null, 404);

        return redirect('/eltern/gesuch')->with('status', $result === ParentWishes::PENDING ? PendingSubmissions::RECEIVED : 'Ihr Gesuch ist zurückgezogen und gelöscht.');
    }

    private static function assertEnabled(): void
    {
        abort_unless(RegistrySettings::parentWishes(), 404);
    }
}
