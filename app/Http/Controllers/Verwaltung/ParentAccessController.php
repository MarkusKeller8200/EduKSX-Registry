<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Models\ParentAccess;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Support\Organization;
use App\Transition\Form\FormPdf;
use App\Transition\Parents\Access\EmailConfirmations;
use App\Transition\Parents\Access\LoginWithoutLetter;
use App\Transition\Parents\Access\OfficeAccess;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\Letter\ParentLetterPdf;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Elternzugänge einer Einschulung für die Verwaltung (#224 E1c, O7): Stand je Zugang, Entsperren (nur die Verwaltung),
 * Widerrufen und Aufheben des Widerrufs (#694), Setzen des Vermerks «kein Elternzugang» und sein Entfernen (nur die Verwaltung, Auflage 755). Recht parent_access.write (Sekretariat, Administration; Auflage 742), Aktionen mit frischem zweitem
 * Faktor (Route). Need-to-know: Klasse, Name des Kindes und der Person, Stand – keine Adresse, keine Hashes. Einzelheiten, Verlauf und
 * das Auslösen von Bestätigung, Link und Brief: {@see OfficeAccess} (#916).
 */
class ParentAccessController extends Controller
{
    public function index(TransitionRound $round): Response
    {
        $students = TransitionStudent::query()->where('transition_round_id', $round->id)->select('id');
        $accesses = ParentAccess::query()->whereIn('transition_student_id', $students)
            ->with(['guardian', 'student.round', 'student.transitionClass.school', 'student.guardians', 'student.parentAccesses'])->get()
            // «ohne Brief» (#745) vergleicht die Personen des Kindes: keine Abfrage je Zeile
            ->each(fn (ParentAccess $a) => $a->guardian->setRelation('student', $a->student))
            ->sortBy(fn (ParentAccess $a): string => ($a->student->transitionClass->name ?? '').'|'.$a->student->family_name.'|'.$a->student->given_name.'|'.$a->guardian->position)
            ->values();

        // Während der Sperre alle Erziehungsberechtigten: Der Vermerk kann auch bei jemandem ohne Zugang fehlen (Auflage 1536)
        $known = $accesses->pluck('transition_guardian_id')->all();
        $others = $round->isHeld() && ! $round->isReopened()
            ? TransitionGuardian::query()->whereIn('transition_student_id', $students->whereNull('not_entering_at'))->whereNotIn('id', $known)
                ->with('student.transitionClass')->get()
                ->sortBy(fn (TransitionGuardian $g): string => ($g->student->transitionClass->name ?? '').'|'.$g->student->family_name.'|'.$g->student->given_name.'|'.$g->position)->values()
            : collect();

        return Inertia::render('verwaltung/runden/elternzugaenge', [
            'round' => ['id' => $round->id, 'name' => $round->name, 'status' => $round->status->value, 'held' => $round->isHeld(), 'reopened' => $round->isReopened()],
            'accesses' => $accesses->map(fn (ParentAccess $access): array => self::overview($access))->all(),
            'without_access' => $others->map(fn (TransitionGuardian $guardian): array => [
                'guardian_id' => $guardian->id,
                'class_name' => $guardian->student->transitionClass->name ?? '–',
                'student' => trim($guardian->student->family_name.' '.$guardian->student->given_name),
                'person' => trim(($guardian->first_name ?? '').' '.$guardian->last_name),
            ])->all(),
        ]);
    }

    public function unlock(Request $request, ParentAccess $access, ParentAccessService $accesses): RedirectResponse
    {
        $accesses->unlock($access, self::actor($request));

        return back()->with('status', 'Zugang entsperrt.');
    }

    public function revoke(Request $request, ParentAccess $access, ParentAccessService $accesses): RedirectResponse
    {
        $accesses->revoke($access, self::actor($request));

        return back()->with('status', 'Zugang widerrufen. Link und Code gelten nicht mehr.');
    }

    /** Widerruf aufheben (#694): gibt noch keinen Zugang, Link und Brief sind neu auszulösen. */
    public function restore(Request $request, ParentAccess $access, ParentAccessService $accesses): RedirectResponse
    {
        $accesses->restore($access, self::actor($request));

        return back()->with('status', 'Widerruf aufgehoben. Zugang gibt es erst mit neuem Link und neuem Brief.');
    }

    /** Zurück auf Brief (#745): Ohne Brief einrichten kann nur die Klassenlehrperson. */
    public function requireLetter(Request $request, ParentAccess $access, LoginWithoutLetter $login, ParentAccessService $accesses): RedirectResponse
    {
        $login->disable($access, true, $accesses, self::actor($request));

        return back()->with('status', 'Auf Brief umgestellt. Zugang gibt es erst mit neuem Brief und neuem Link.');
    }

    /** Vermerk «kein Elternzugang» setzen, auch während der Sperre nach dem Zurückspielen einer Sicherung (Auflage 1536). */
    public function denyAccess(Request $request, TransitionGuardian $guardian, ParentAccessService $accesses): RedirectResponse
    {
        $accesses->setNoAccess($guardian, true, self::actor($request));

        return back()->with('status', '«Kein Elternzugang» vermerkt. Link und Code gelten nicht mehr.');
    }

    /** Vermerk «kein Elternzugang» entfernen: nur die Verwaltung, nicht die Klassenlehrperson (Auflage 755, #343). */
    public function allowAccess(Request $request, ParentAccess $access, ParentAccessService $accesses): RedirectResponse
    {
        $accesses->setNoAccess($access->guardian, false, self::actor($request));

        return back()->with('status', 'Vermerk «kein Elternzugang» entfernt.');
    }

    /** Einzelheiten eines Zugangs (#916): Tage und Zahlen, keine Adresse (Auflage 2310). */
    public function show(ParentAccess $access): JsonResponse
    {
        return response()->json(OfficeAccess::details($access))->header('Cache-Control', 'no-store, private');
    }

    /** Verlauf eines Zugangs (#916), erst auf Klick geladen (Auflage 2311). */
    public function history(ParentAccess $access): JsonResponse
    {
        return response()->json(OfficeAccess::history($access))->header('Cache-Control', 'no-store, private');
    }

    /** Bestätigung der Adresse (erneut) anfordern (#916). */
    public function confirm(Request $request, ParentAccess $access, EmailConfirmations $confirmations): RedirectResponse
    {
        OfficeAccess::assertPossible($access, OfficeAccess::CONFIRM);
        $confirmations->request($access->guardian, self::actor($request), $access);

        return back()->with('status', 'Die Bestätigung ist an die E-Mail-Adresse unterwegs.');
    }

    /** Link (neu) senden (#916): Ein früherer gilt nicht mehr. */
    public function send(Request $request, ParentAccess $access, ParentAccessService $accesses): RedirectResponse
    {
        OfficeAccess::assertPossible($access, OfficeAccess::LINK);
        $accesses->sendLink($access->guardian, self::actor($request));

        return back()->with('status', 'Der Link zum Elternzugang ist unterwegs. Ein früherer Link gilt nicht mehr.');
    }

    /**
     * Brief mit Code als PDF (#916), nur mit bestätigter Adresse. Besteht schon ein Code, nur mit `new_code`. Code und PDF in einer
     * Transaktion: Scheitert das PDF, bleibt der bisherige Code gültig.
     */
    public function letter(Request $request, ParentAccess $access, ParentAccessService $accesses, ParentLetterPdf $letter): HttpResponse
    {
        $replace = (bool) ($request->validate(['new_code' => ['sometimes', 'boolean']])['new_code'] ?? false);
        OfficeAccess::assertPossible($access, OfficeAccess::LETTER);
        $actor = self::actor($request);
        $bytes = DB::transaction(fn (): string => $letter->bytes($access->student, $access->guardian, $access,
            $accesses->issueCode($access->guardian, $replace, $actor, $access, byOffice: true)));
        SecurityLog::record('parent_access.letter_printed', Organization::id(), [
            'student_id' => $access->transition_student_id,
            'parent_access_id' => $access->id,
            'with_code' => true,
            'new_code' => $replace,
        ], null, $actor);

        return FormPdf::download($bytes, ParentLetterPdf::FILENAME);
    }

    /** Vorschau des Briefs mit einem Muster statt des Codes (#837, Auflage 2199). */
    public function letterPreview(Request $request, ParentAccess $access, ParentLetterPdf $letter): HttpResponse
    {
        abort_if(OfficeAccess::blocked($access)[OfficeAccess::LETTER] !== null, 404);
        SecurityLog::record('parent_access.letters_previewed', Organization::id(), [
            'letters' => 1,
            'student_id' => $access->transition_student_id,
            'guardian_id' => $access->transition_guardian_id,
            'parent_access_id' => $access->id,
        ], null, self::actor($request));

        return FormPdf::download($letter->previewBytes([['student' => $access->student, 'guardian' => $access->guardian, 'access' => $access, 'with_code' => true]]), 'vorschau.pdf');
    }

    /** @return array<string, mixed> Zeile der Liste */
    private static function overview(ParentAccess $access): array
    {
        $class = $access->student->transitionClass;
        $usable = ParentAccessService::usable($access);
        $status = ParentAccessService::status($access, $access->guardian);

        return [
            'id' => $access->id,
            'guardian_id' => $access->transition_guardian_id,
            'class_name' => $class->name ?? '–',
            // Klassennamen sind nur je Schulhaus eindeutig
            'school' => $class?->school->name,
            'student' => trim($access->student->family_name.' '.$access->student->given_name),
            'person' => trim(($access->guardian->first_name ?? '').' '.$access->guardian->last_name),
            // Stand für die Verwaltung (#635): «aktiv» nur, wenn die Anmeldung jetzt möglich ist, auch nach dem Zustand der Einschulung
            'status' => match (true) {
                in_array($status['state'], ['no_access', 'locked', 'revoked'], true) => $status['state'],
                $access->last_used_at === null => 'never',
                $usable => 'active',
                default => 'unusable',
            },
            'usable' => $usable,
            // nur ja oder nein: Den Grund nennt erst «Zugang ansehen» (Auflage 1740)
            'can' => array_map(is_null(...), OfficeAccess::blocked($access)),
        ] + array_intersect_key($status, array_flip(['state', 'label', 'link_active', 'has_code', 'without_letter', 'locked', 'no_access', 'last_used_on']));
    }

    /** Angemeldete Person der Verwaltung als Handelnde in Protokoll und Historie (wie ParentReportController::user()). */
    private static function actor(Request $request): ?Actor
    {
        $user = $request->user();

        return $user instanceof User ? new Actor('user', $user->id) : null;
    }
}
