<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Models\ParentReportItem;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Transition\Parents\Details\DetailFields;
use App\Transition\Parents\Reports\ParentReportInbox;
use App\Transition\Parents\Reports\ParentReports;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Rückmeldungen der Eltern zu den Personalien einer Einschulung (#225, Paket E2, Entscheid F3, Posteingang #658): das
 * Sekretariat übernimmt oder lehnt ab, je Meldung bzw. alle eines Kindes. Recht `parent_reports.write` (Sekretariat,
 * Administration, Auflage 742), nur mit eingeschaltetem Elternzugang (Route, sonst 404).
 */
class ParentReportController extends Controller
{
    public function index(Request $request, TransitionRound $round): Response
    {
        $user = self::user($request) ?? abort(403);

        return Inertia::render('verwaltung/runden/elternmeldungen', [
            'round' => ['id' => $round->id, 'name' => $round->name],
            'rounds' => TransitionRound::query()->orderByDesc('school_year_start')->get()
                ->map(fn (TransitionRound $r): array => ['id' => $r->id, 'school_year' => $r->schoolYearLabel('lang')])->values()->all(),
            'messages' => ParentReportInbox::open($round, $user),
            'decided' => ParentReportInbox::decided($round),
            'retention_days' => ParentReports::RETENTION_DAYS,
        ]);
    }

    public function accept(Request $request, ParentReportItem $item, ParentReports $reports): RedirectResponse
    {
        $reports->accept($item, self::user($request));

        return back()->with('status', DetailFields::isNote($item->target, $item->field) ? 'Hinweis erledigt.' : 'Übernommen. Die Personalien sind geändert.');
    }

    public function reject(Request $request, ParentReportItem $item, ParentReports $reports): RedirectResponse
    {
        $reports->reject($item, self::user($request));

        return back()->with('status', 'Abgelehnt. Die Personalien bleiben unverändert.');
    }

    public function acceptAll(Request $request, TransitionStudent $student, ParentReports $reports): RedirectResponse
    {
        if (ParentReportItem::query()->where('transition_student_id', $student->id)->whereKey(self::shown($request))->where('target', ParentReports::SECOND_GUARDIAN)->exists()) {
            self::assertChecked($request);
        }
        $reports->acceptAll($student, self::shown($request), self::user($request));

        return back()->with('status', 'Alle Meldungen zu diesem Kind sind übernommen.');
    }

    /** Gemeldete zweite Person mit allen Angaben übernehmen (#658). */
    public function acceptSecond(Request $request, TransitionStudent $student, ParentReports $reports): RedirectResponse
    {
        $items = self::shown($request);
        self::assertChecked($request);
        $reports->decideSecondGuardian($student, true, $items, self::user($request));

        return back()->with('status', 'Übernommen. Die zweite Person ist erfasst.');
    }

    public function rejectSecond(Request $request, TransitionStudent $student, ParentReports $reports): RedirectResponse
    {
        $reports->decideSecondGuardian($student, false, self::shown($request), self::user($request));

        return back()->with('status', 'Abgelehnt. Die Personalien bleiben unverändert.');
    }

    /** Eine zweite Person erfasst nur, wer die Erziehungsberechtigung geprüft hat (#846, Auflage 2219). @throws ValidationException */
    private static function assertChecked(Request $request): void
    {
        if (! $request->boolean('checked')) {
            throw ValidationException::withMessages(['report' => 'Bitte bestätigen Sie zuerst, dass die Erziehungsberechtigung der zweiten Person geprüft ist.']);
        }
    }

    /** @return list<string> IDs der Meldungen, die beim Entscheid angezeigt waren (Auflage 1783) */
    private static function shown(Request $request): array
    {
        $request->validate(['items' => ['required', 'array', 'max:50'], 'items.*' => ['uuid']]);

        return array_values(array_map(strval(...), (array) $request->input('items')));
    }

    private static function user(Request $request): ?User
    {
        $user = $request->user();

        return $user instanceof User ? $user : null;
    }
}
