<?php

namespace App\Http\Controllers\Uebertritt;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureRecentTwoFactor;
use App\Models\TransitionMeasure;
use App\Models\TransitionSpecialNeeds;
use App\Models\TransitionStudent;
use App\Signature\SignedOriginals;
use App\Support\RegistrySettings;
use App\Transition\Access\OneTimeCodes;
use App\Transition\Access\TransitionSession;
use App\Transition\Deadline;
use App\Transition\Form\DocumentCodes;
use App\Transition\Form\FormConflict;
use App\Transition\Form\FormPdf;
use App\Transition\Form\FormProgress;
use App\Transition\Form\Output;
use App\Transition\Form\TransitionFormService;
use App\Transition\Handover\HandoverConsent;
use App\Transition\MeasureType;
use App\Transition\ParentConsent;
use App\Transition\ReadLog;
use App\Transition\Recommendation;
use App\Transition\RecordsAccessStatus;
use App\Transition\SchoolModel;
use App\Transition\SpecialNeeds\GuestSpecialNeeds;
use App\Transition\SpecialNeeds\SpecialNeedsVersions;
use EduKSX\Core\Access\AccessDecision;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Rückseite «Sonderpädagogische Massnahmen» für die Klassenlehrperson (U14, K4; Auflagen 36, 40, 45, 46, 48): nur mit
 * frischem Code (höchstens 15 Minuten, Sitzung höchstens 2 Stunden), nur vor dem Abschluss des Formulars, jede Ansicht
 * im Leseprotokoll. «Einsicht in Abklärungsakten» ist nur der Stand des Papiers, keine Einwilligung, keine Uploads.
 */
class SpecialNeedsController extends Controller
{
    public function __construct(private readonly TransitionFormService $forms) {}

    public function show(Request $request, TransitionStudent $student): Response|RedirectResponse|JsonResponse
    {
        if (($redirect = $this->guard($request, $student)) !== null) {
            return $redirect;
        }
        if (GuestSpecialNeeds::enabled()) {
            // Lesen und Schreiben sind zwei Rechte (Auflage 2714)
            return $this->guestGuard($request, $student, GuestSpecialNeeds::READ_OWN) ?? $this->guestShow($request, $student);
        }
        $form = $this->forms->form($student);
        ReadLog::specialNeeds('detail', [$student->id], $student->transition_round_id);
        // das Menü zeigt den Stand der Zuteilungsentscheide (Auflage 2315)
        ReadLog::placementDecisions('detail', [$student->id], $student->transition_round_id);

        return Inertia::render('uebertritt/rueckseite', [
            'student' => ['id' => $student->id, 'name' => $student->given_name.' '.$student->family_name, 'class' => $student->className()],
            // Menü «Zuteilung» (#919): dieselben Schritte wie auf der Seite des Kindes
            'progress' => FormProgress::of($student, $this->forms->missing($student), true),
            'second_talk' => $student->placementDecisions->firstWhere('stage', 1)?->parent_consent === ParentConsent::Disagreed->value,
            'measures' => $student->measures()->get()->map(fn (TransitionMeasure $m): array => [
                'measure_type' => $m->measure_type,
                'detail' => $m->detail ?? '',
                'started_in' => $m->started_in ?? '',
                'provider_name' => $m->provider_name ?? '',
                'recommendation' => $m->recommendation ?? '',
            ])->values()->all(),
            'values' => [
                'disadvantage_compensation' => (bool) $form->disadvantage_compensation,
                'disadvantage_compensation_note' => $form->disadvantage_compensation_note ?? '',
                'special_attention' => (bool) $form->special_attention,
                'special_attention_note' => $form->special_attention_note ?? '',
                'special_needs_teacher_signed_on' => $form->special_needs_teacher_signed_on?->toDateString() ?? '',
                'parents_confirmed_completeness_on' => $form->parents_confirmed_completeness_on?->toDateString() ?? '',
                'records_access_status' => $form->records_access_status ?? '',
                'records_access_acknowledged_on' => $form->records_access_acknowledged_on ?? '',
            ],
            'completed' => $form->special_needs_completed_at !== null,
            'lock_version' => $form->lock_version,
            'saved_version' => $request->session()->get('saved_version:'.$student->id),
            'forms_v8' => SchoolModel::v8For($student),
            ...self::options(),
        ]);
    }

    public function update(Request $request, TransitionStudent $student): RedirectResponse|JsonResponse
    {
        if (($redirect = $this->guard($request, $student)) !== null) {
            return $redirect;
        }
        $data = $request->validate([
            'lock_version' => ['required', 'integer', 'min:0'],
            'measures' => ['nullable', 'array', 'max:20'],
            'measures.*.measure_type' => ['required', Rule::enum(MeasureType::class)],
            'measures.*.detail' => ['nullable', 'string', 'max:200'],
            'measures.*.started_in' => ['nullable', 'string', 'max:30'],
            'measures.*.provider_name' => ['nullable', 'string', 'max:200'],
            'measures.*.recommendation' => ['nullable', Rule::enum(Recommendation::class)],
            'disadvantage_compensation' => ['boolean'],
            'disadvantage_compensation_note' => ['nullable', 'string', 'max:500'],
            'special_attention' => ['boolean'],
            'special_attention_note' => ['nullable', 'string', 'max:500'],
            'special_needs_teacher_signed_on' => ['nullable', 'date_format:Y-m-d'],
            'parents_confirmed_completeness_on' => ['nullable', 'date_format:Y-m-d'],
            'records_access_status' => ['nullable', Rule::enum(RecordsAccessStatus::class)],
            'records_access_acknowledged_on' => ['nullable', 'date_format:Y-m-d'],
            'complete' => ['boolean'],
        ]);
        $access = TransitionSession::access($request);
        try {
            $version = GuestSpecialNeeds::enabled()
                ? SpecialNeedsVersions::save($student, $access->classId(), $access->teacherId(), $data, (bool) ($data['complete'] ?? false), (int) $data['lock_version'])
                : $this->forms->saveSpecialNeeds($student, $data, (bool) ($data['complete'] ?? false), (int) $data['lock_version']);
        } catch (FormConflict $conflict) {
            throw ValidationException::withMessages(['lock_version' => $conflict->getMessage()]);
        }

        return back()->with('saved_version:'.$student->id, $version)->with('status', GuestSpecialNeeds::enabled() ? 'Gespeichert.' : (($data['complete'] ?? false) ? 'Beilage «Fördermassnahmen» ausgefüllt.' : 'Entwurf der Beilage «Fördermassnahmen» gespeichert.'));
    }

    /** Nur das selbst Erfasste löschen; der Hinweis ist immer derselbe, auch wenn nichts anderes erfasst ist (#1044, Auflage 2708). */
    public function destroy(Request $request, TransitionStudent $student): RedirectResponse|JsonResponse
    {
        StudentController::authorizeStudent($request, $student);
        abort_unless(GuestSpecialNeeds::enabled(), 404);
        if (($redirect = $this->guard($request, $student)) !== null) {
            return $redirect;
        }
        $data = $request->validate(['lock_version' => ['required', 'integer', 'min:0']]);
        $access = TransitionSession::access($request);
        try {
            SpecialNeedsVersions::delete($student, $access->classId(), $access->teacherId(), (int) $data['lock_version']);
        } catch (FormConflict $conflict) {
            throw ValidationException::withMessages(['lock_version' => $conflict->getMessage()]);
        }
        $request->session()->forget('saved_version:'.$student->id);

        return back()->with('status', 'Ihre Angaben sind gelöscht. Hat jemand anderes etwas erfasst, bleibt es; Fragen dazu beantwortet die Sekundarschule.');
    }

    /** Eigene Fassung zum Bearbeiten, dazu jene der anderen Lehrpersonen derselben Klasse zum Lesen (#1044, UT9 e). */
    private function guestShow(Request $request, TransitionStudent $student): Response
    {
        $access = TransitionSession::access($request);
        $versions = SpecialNeedsVersions::forClass($student, $access->classId());
        $own = $versions->firstWhere('transition_teacher_id', $access->teacherId());
        $others = GuestSpecialNeeds::allows($request, $student, GuestSpecialNeeds::READ_CLASS)
            ? $versions->reject(fn (TransitionSpecialNeeds $v): bool => $v->transition_teacher_id === $access->teacherId()) : new Collection;
        ReadLog::specialNeeds('detail', [$student->id], $student->transition_round_id);
        ReadLog::placementDecisions('detail', [$student->id], $student->transition_round_id);
        // «Zurück» im Browser zeigt nach dem Abmelden oder Ablaufen nichts mehr
        Inertia::encryptHistory();
        $values = $own?->values() ?? [];

        return Inertia::render('uebertritt/rueckseite', [
            'student' => ['id' => $student->id, 'name' => $student->given_name.' '.$student->family_name, 'class' => $student->className()],
            'progress' => FormProgress::of($student, array_diff_key($this->forms->missing($student), ['special_needs' => true]), false),
            'second_talk' => $student->placementDecisions->firstWhere('stage', 1)?->parent_consent === ParentConsent::Disagreed->value,
            'measures' => array_map(fn (array $m): array => array_map(strval(...), $m), $own?->measures() ?? []),
            'values' => array_combine(SpecialNeedsVersions::FIELDS, array_map(
                fn (string $field): bool|string => $values[$field] ?? (in_array($field, ['disadvantage_compensation', 'special_attention'], true) ? false : ''), SpecialNeedsVersions::FIELDS)),
            'completed' => $own?->completed_at !== null,
            'lock_version' => $own->lock_version ?? 0,
            'saved_version' => $request->session()->get('saved_version:'.$student->id),
            'forms_v8' => SchoolModel::v8For($student),
            'guest' => [
                'seconds' => GuestSpecialNeeds::secondsLeft($request),
                'exists' => $own !== null,
                'others' => $others->map(fn (TransitionSpecialNeeds $v): array => ['author' => SpecialNeedsVersions::author($v), 'lines' => SpecialNeedsVersions::lines($v)])->values()->all(),
            ],
            ...self::options(),
        ]);
    }

    /** @return array<string, list<array{value: string, label: string}>> */
    private static function options(): array
    {
        return [
            'types' => array_map(fn (MeasureType $t): array => ['value' => $t->value, 'label' => $t->label()], MeasureType::cases()),
            'recommendations' => array_map(fn (Recommendation $r): array => ['value' => $r->value, 'label' => $r->label()], Recommendation::cases()),
            'recordsAccess' => array_map(fn (RecordsAccessStatus $r): array => ['value' => $r->value, 'label' => $r->label()], RecordsAccessStatus::cases()),
        ];
    }

    /** Code der Schulverwaltung eingeben (#1044, UT9 d): eigene Seite oder Fenster über der Seite. */
    public function code(Request $request, TransitionStudent $student): Response|RedirectResponse
    {
        StudentController::authorizeStudent($request, $student);
        abort_unless(GuestSpecialNeeds::enabled() && TransitionSession::access($request)->link() !== null && SchoolModel::specialNeedsPageFor($student), 404);

        return GuestSpecialNeeds::decide($request, $student, GuestSpecialNeeds::WRITE) === AccessDecision::STEP_UP
            ? Inertia::render('uebertritt/beilage-code', ['student' => ['id' => $student->id, 'name' => $student->given_name.' '.$student->family_name, 'class' => $student->className()], 'contact' => RegistrySettings::contact()])
            : redirect('/uebertritt/kinder/'.$student->id.'/rueckseite');
    }

    public function confirmCode(Request $request, TransitionStudent $student, OneTimeCodes $codes): RedirectResponse|JsonResponse|HttpResponse
    {
        StudentController::authorizeStudent($request, $student);
        $link = TransitionSession::access($request)->link();
        $guest = TransitionSession::data($request)['guest'] ?? null;
        abort_unless(GuestSpecialNeeds::enabled() && $link !== null && $guest !== null, 404);
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);
        // Fenster über der Seite; das Formular der Code-Seite sendet mit Inertia und braucht die Weiterleitung
        $window = $request->expectsJson() && ! $request->header('X-Inertia');
        $result = $codes->confirm($link, $guest, (string) $data['code']);
        if ($result === OneTimeCodes::LOCKED) {
            TransitionSession::end($request);
            $message = 'Zu viele falsche Codes. Der Zugang ist gesperrt. Bitte melden Sie sich bei der Verwaltung der Sekundarschule.';

            return $window ? response()->json(['message' => $message], 410) : redirect('/uebertritt')->with('status', $message);
        }
        if ($result !== OneTimeCodes::OK || GuestSpecialNeeds::secondsLeft($request) === 0) {
            throw ValidationException::withMessages(['code' => 'Der Code stimmt nicht oder ist abgelaufen. Prüfen Sie die Zeichen oder verlangen Sie bei der Sekundarschule einen neuen.']);
        }

        return $window ? response()->noContent() : redirect('/uebertritt/kinder/'.$student->id.'/rueckseite');
    }

    public function pdf(Request $request, TransitionStudent $student, FormPdf $pdf): HttpResponse|RedirectResponse|JsonResponse
    {
        if (($redirect = $this->guard($request, $student)) !== null) {
            return $redirect;
        }
        abort_if(GuestSpecialNeeds::enabled(), 404);
        ReadLog::specialNeeds('pdf', [$student->id], $student->transition_round_id);

        $output = Output::fromRequest($request);
        // vor Ort unterschrieben: das Blatt, wie es unterschrieben ist (#833)
        $original = $output === Output::Document ? SignedOriginals::deliverable($student, DocumentCodes::SPECIAL_NEEDS) : null;

        return $original !== null
            ? FormPdf::download($original->pdf(), FormPdf::fileName(FormPdf::specialNeedsName($student)))
            : $pdf->specialNeeds($student, output: $output);
    }

    /**
     * Eigene Klasse, Formular nicht abgeschlossen, Frist nicht abgelaufen (H1, auch das PDF: Auflage 141), frischer
     * Code – sonst Step-up bzw. Hinweis. Verwendet die Einschulung keine Rückseite (#124, M6, Entscheid B) oder ist sie
     * für das Kind nicht erforderlich (Z7, #202): 404.
     */
    private function guard(Request $request, TransitionStudent $student, string $ability = GuestSpecialNeeds::WRITE): RedirectResponse|JsonResponse|null
    {
        StudentController::authorizeStudent($request, $student);
        // Rückseite K4 nur, wenn die Einschulung sie verwendet (#124, M6, Entscheid B) und sie für dieses Kind erforderlich
        // ist (Zusatzformular, Z7, #202); 404 ohne Hinweis (Auflage 332)
        // und nie mit einem Zugang über EduKSX-Ident (Auflage 1540)
        $guest = GuestSpecialNeeds::enabled();
        abort_unless($guest ? TransitionSession::access($request)->link() !== null && SchoolModel::specialNeedsPageFor($student)
            : TransitionSession::access($request)->specialNeeds() && SchoolModel::specialNeedsRequiredFor($student), 404);
        if ($student->form?->submitted_at !== null) {
            return redirect('/uebertritt/kinder/'.$student->id)
                ->with('status', 'Das Formular ist abgeschlossen. Die Beilage «Fördermassnahmen» ist nicht mehr einsehbar.');
        }
        $deadline = Deadline::forStudent($student);
        if (Deadline::passed($deadline)) {
            return redirect('/uebertritt/kinder/'.$student->id)->with('status', Deadline::lockedMessage($deadline));
        }
        if ($guest) {
            return $this->guestGuard($request, $student, $ability);
        }
        if (TransitionSession::specialNeedsSessionExpired($request)) {
            TransitionSession::end($request);

            return redirect('/uebertritt')->with('status', 'Für die Beilage «Fördermassnahmen» melden Sie sich bitte neu an (Link aus der E-Mail öffnen).');
        }
        if (! TransitionSession::specialNeedsAllowed($request)) {
            // beim Speichern: Seite und Eingaben bleiben stehen, der Code kommt in ein Fenster (#584)
            if (EnsureRecentTwoFactor::staysOnPage($request)) {
                return response()->json([
                    'message' => 'Für die Beilage «Fördermassnahmen» brauchen Sie einen neuen Code.',
                    'step_up' => 'mail',
                    'url' => route('uebertritt.code.verify', [], false),
                    'send_url' => route('uebertritt.code.send', [], false),
                ], 423);
            }
            $request->session()->put('url.intended', '/uebertritt/kinder/'.$student->id.'/rueckseite');

            return redirect('/uebertritt/code')->with('status', 'Für die Beilage «Fördermassnahmen» brauchen Sie einen neuen Code. Bitte fordern Sie ihn an.');
        }

        return null;
    }

    /** Freigabe und Code für genau dieses Kind (#1044, UT9 c, d, g); fehlt die Freigabe, bei jedem Kind derselbe Satz. */
    private function guestGuard(Request $request, TransitionStudent $student, string $ability): RedirectResponse|JsonResponse|null
    {
        $page = '/uebertritt/kinder/'.$student->id;
        $decision = HandoverConsent::collects($student) ? GuestSpecialNeeds::decide($request, $student, $ability) : AccessDecision::GUEST_ENTRY;
        if ($decision === AccessDecision::ALLOWED) {
            return null;
        }
        if ($decision !== AccessDecision::STEP_UP) {
            return redirect($page)->with('status', GuestSpecialNeeds::ELSEWHERE);
        }

        return EnsureRecentTwoFactor::staysOnPage($request)
            ? response()->json(['message' => 'Für die Beilage «Fördermassnahmen» brauchen Sie einen neuen Code der Sekundarschule.', 'step_up' => 'office', 'url' => $page.'/rueckseite/code'], 423)
            : redirect($page.'/rueckseite/code');
    }
}
