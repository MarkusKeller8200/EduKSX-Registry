<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Models\ParentPendingSubmission;
use App\Models\ParentReportItem;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Signature\SignatureWorkflow;
use App\Transition\Parents\Details\DetailFields;
use App\Transition\Parents\Pending\PendingInbox;
use App\Transition\Parents\Pending\PendingSubmissions;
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
            // ohne Brief gesendet, gilt erst nach der Bestätigung (#1046)
            'pending' => PendingInbox::office($round, $user),
            'pending_statement' => PendingSubmissions::STATEMENT,
            'decided' => ParentReportInbox::decided($round),
            'retention_days' => ParentReports::RETENTION_DAYS,
        ]);
    }

    /** Eingabe ohne Brief bestätigen (#1046): nur mit dem bestätigten Wortlaut, Gesuche nur mit den Rechten dafür. */
    public function confirmSubmission(Request $request, ParentPendingSubmission $pending, PendingSubmissions $submissions): RedirectResponse
    {
        self::authorizeSubmission($request, $pending);
        $request->validate(['statement' => ['accepted']], ['statement.accepted' => 'Bitte bestätigen Sie die Aussage.']);
        $submissions->confirm($pending);

        return back()->with('status', 'Bestätigt. Die Eingabe gilt jetzt.');
    }

    public function discardSubmission(Request $request, ParentPendingSubmission $pending, PendingSubmissions $submissions): RedirectResponse
    {
        self::authorizeSubmission($request, $pending);
        $submissions->discard($pending);

        return back()->with('status', 'Verworfen. Die Eingabe gilt nicht und ist gelöscht.');
    }

    private static function authorizeSubmission(Request $request, ParentPendingSubmission $pending): void
    {
        $user = self::user($request);
        abort_unless($user !== null && PendingInbox::allowed($pending, $user), 404);
    }

    public function accept(Request $request, ParentReportItem $item, ParentReports $reports): RedirectResponse
    {
        $reports->accept($item, self::user($request));

        return back()->with('status', DetailFields::isNote($item->target, $item->field) ? 'Hinweis erledigt.' : 'Übernommen. Die Personalien sind geändert.'.self::signatureHint($item->transition_student_id, $item->target === ParentReports::SECOND_GUARDIAN));
    }

    public function reject(Request $request, ParentReportItem $item, ParentReports $reports): RedirectResponse
    {
        $reports->reject($item, self::user($request));

        return back()->with('status', 'Abgelehnt. Die Personalien bleiben unverändert.');
    }

    public function acceptAll(Request $request, TransitionStudent $student, ParentReports $reports): RedirectResponse
    {
        $second = ParentReportItem::query()->where('transition_student_id', $student->id)->whereKey(self::shown($request))->where('target', ParentReports::SECOND_GUARDIAN)->exists();
        if ($second) {
            self::assertChecked($request);
        }
        $reports->acceptAll($student, self::shown($request), self::user($request));

        return back()->with('status', 'Alle Meldungen zu diesem Kind sind übernommen.'.self::signatureHint($student->id, $second));
    }

    /** Gemeldete zweite Person mit allen Angaben übernehmen (#658). */
    public function acceptSecond(Request $request, TransitionStudent $student, ParentReports $reports): RedirectResponse
    {
        $items = self::shown($request);
        self::assertChecked($request);
        $reports->decideSecondGuardian($student, true, $items, self::user($request));

        return back()->with('status', 'Übernommen. Die zweite Person ist erfasst.'.self::signatureHint($student->id, true));
    }

    /** Eine neu erfasste Person ist an einer laufenden digitalen Unterschrift nicht beteiligt (#886). */
    private static function signatureHint(string $studentId, bool $second): string
    {
        return $second && SignatureWorkflow::runningFor($studentId)
            ? ' Achtung: Eine digitale Unterschrift läuft noch ohne diese Person; bitte prüfen, ob sie zurückzuziehen und neu zu senden ist.' : '';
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
