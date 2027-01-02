<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\AccountRights;
use App\Http\Controllers\Controller;
use App\Models\AccessLink;
use App\Models\TransitionClass;
use App\Models\User;
use App\Transition\ClassStatus;
use App\Transition\SpecialNeeds\GuestSpecialNeeds;
use EduKSX\Core\Access\GuestEntries;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Klasse › Beilage ohne Konto (#1044, KONZEPT-IDENT UT9 d, g, h): abgebenden Lehrpersonen die Beilage «Fördermassnahmen» einschalten
 * (zwei Personen), beenden und den Code nennen. Keine Angaben zu Kindern. Regeln in {@see GuestSpecialNeeds}.
 */
class GuestSpecialNeedsController extends Controller
{
    /** Wer Adressen vor der Einladung ändern darf, könnte sonst eine fremde einschalten lassen (2718) */
    private const CHECK = 'Bitte bestätigen Sie, dass Sie Adresse und Person geprüft haben.';

    public function show(Request $request, TransitionClass $class): Response
    {
        $user = $this->user($request);
        abort_unless(GuestSpecialNeeds::enabled() && $class->round->special_needs_page, 404);
        abort_unless(GuestSpecialNeeds::visible($user, $class), 403);

        return Inertia::render('verwaltung/klassen/beilage', [
            'class' => ['id' => $class->id, 'name' => $class->name, 'school' => $class->school->name],
            'closed' => $class->status === ClassStatus::Submitted,
            'rows' => GuestSpecialNeeds::rows($class, $user),
            'may_release' => AccountRights::granted($user, GuestEntries::RIGHT),
            'may_issue' => GuestSpecialNeeds::mayIssue($user),
            'channels' => array_map(fn (string $value, string $label): array => ['value' => $value, 'label' => $label], array_keys(GuestSpecialNeeds::CHANNELS), GuestSpecialNeeds::CHANNELS),
            'request_days' => GuestEntries::REQUEST_DAYS,
            'code_minutes' => intdiv((int) config('eduksx.guest_access.code_ttl'), 60),
        ]);
    }

    public function store(Request $request, TransitionClass $class): RedirectResponse
    {
        $this->assertAvailable($class);
        $data = $request->validate(['links' => ['required', 'array', 'min:1', 'max:20'], 'links.*' => ['uuid'], 'checked' => ['accepted']],
            ['links.*' => 'Bitte mindestens eine Lehrperson wählen.', 'checked.accepted' => self::CHECK]);
        GuestSpecialNeeds::request($class, array_values($data['links']), $this->user($request));

        return back()->with('status', 'Beantragt. Eine zweite berechtigte Person bestätigt auf dieser Seite.');
    }

    public function confirm(Request $request, TransitionClass $class): RedirectResponse
    {
        $this->assertAvailable($class);
        $data = $request->validate(['batch' => ['required', 'uuid'], 'links' => ['present', 'array', 'max:20'], 'links.*' => ['uuid'],
            'checked' => [Rule::excludeIf($request->input('links') === []), 'accepted']], ['checked.accepted' => self::CHECK]);
        $count = GuestSpecialNeeds::confirm($class, $data['batch'], array_values($data['links']), $this->user($request));

        return back()->with('status', $count === 0 ? 'Abgelehnt.' : 'Bestätigt. Die gewählten Lehrpersonen öffnen die Beilage mit einem Code der Schulverwaltung.');
    }

    /** Beenden oder Antrag zurückziehen geht immer, auch nach dem Abschluss */
    public function destroy(Request $request, TransitionClass $class, AccessLink $link): RedirectResponse
    {
        abort_unless(GuestSpecialNeeds::enabled() && $link->transition_class_id === $class->id, 404);
        GuestSpecialNeeds::end($link, $this->user($request));

        return back()->with('status', 'Beendet. Die Lehrperson kann die Beilage nicht öffnen.');
    }

    /** Der Code steht nur in dieser Antwort, nie in der Sitzung oder in einer Meldung. */
    public function code(Request $request, TransitionClass $class, AccessLink $link): JsonResponse
    {
        $this->assertAvailable($class);
        $user = $this->user($request);
        abort_unless($link->transition_class_id === $class->id, 404);
        abort_unless(GuestSpecialNeeds::mayIssue($user), 403);
        $data = $request->validate([
            'channel' => ['required', Rule::in(array_keys(GuestSpecialNeeds::CHANNELS))],
            'identified' => ['accepted'],
        ], ['channel.*' => 'Bitte wählen, wie Sie den Code nennen.', 'identified.accepted' => 'Bitte bestätigen Sie, dass Sie die Person erkannt haben.']);

        return response()->json(['code' => GuestSpecialNeeds::issueCode($link, $data['channel'], $user)])->header('Cache-Control', 'no-store, private');
    }

    private function assertAvailable(TransitionClass $class): void
    {
        abort_unless(GuestSpecialNeeds::enabled() && $class->round->special_needs_page && $class->status !== ClassStatus::Submitted, 404);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
