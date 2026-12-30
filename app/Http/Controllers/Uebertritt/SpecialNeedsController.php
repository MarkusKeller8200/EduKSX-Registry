<?php

namespace App\Http\Controllers\Uebertritt;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureRecentTwoFactor;
use App\Models\TransitionMeasure;
use App\Models\TransitionStudent;
use App\Signature\SignedOriginals;
use App\Transition\Access\TransitionSession;
use App\Transition\Deadline;
use App\Transition\Form\DocumentCodes;
use App\Transition\Form\FormConflict;
use App\Transition\Form\FormPdf;
use App\Transition\Form\FormProgress;
use App\Transition\Form\Output;
use App\Transition\Form\TransitionFormService;
use App\Transition\MeasureType;
use App\Transition\ParentConsent;
use App\Transition\ReadLog;
use App\Transition\Recommendation;
use App\Transition\RecordsAccessStatus;
use App\Transition\SchoolModel;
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
            'types' => array_map(fn (MeasureType $t): array => ['value' => $t->value, 'label' => $t->label()], MeasureType::cases()),
            'recommendations' => array_map(fn (Recommendation $r): array => ['value' => $r->value, 'label' => $r->label()], Recommendation::cases()),
            'recordsAccess' => array_map(fn (RecordsAccessStatus $r): array => ['value' => $r->value, 'label' => $r->label()], RecordsAccessStatus::cases()),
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
        try {
            $version = $this->forms->saveSpecialNeeds($student, $data, (bool) ($data['complete'] ?? false), (int) $data['lock_version']);
        } catch (FormConflict $conflict) {
            throw ValidationException::withMessages(['lock_version' => $conflict->getMessage()]);
        }

        return back()->with('saved_version:'.$student->id, $version)->with('status', ($data['complete'] ?? false) ? 'Beilage «Fördermassnahmen» ausgefüllt.' : 'Entwurf der Beilage «Fördermassnahmen» gespeichert.');
    }

    public function pdf(Request $request, TransitionStudent $student, FormPdf $pdf): HttpResponse|RedirectResponse|JsonResponse
    {
        if (($redirect = $this->guard($request, $student)) !== null) {
            return $redirect;
        }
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
    private function guard(Request $request, TransitionStudent $student): RedirectResponse|JsonResponse|null
    {
        StudentController::authorizeStudent($request, $student);
        // Rückseite K4 nur, wenn die Einschulung sie verwendet (#124, M6, Entscheid B) und sie für dieses Kind erforderlich
        // ist (Zusatzformular, Z7, #202); 404 ohne Hinweis (Auflage 332)
        // und nie mit einem Zugang über EduKSX-Ident (Auflage 1540)
        abort_unless(TransitionSession::access($request)->protectedData() && SchoolModel::specialNeedsRequiredFor($student), 404);
        if ($student->form?->submitted_at !== null) {
            return redirect('/uebertritt/kinder/'.$student->id)
                ->with('status', 'Das Formular ist abgeschlossen. Die Beilage «Fördermassnahmen» ist nicht mehr einsehbar.');
        }
        $deadline = Deadline::forStudent($student);
        if (Deadline::passed($deadline)) {
            return redirect('/uebertritt/kinder/'.$student->id)->with('status', Deadline::lockedMessage($deadline));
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
}
