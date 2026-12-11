<?php

namespace App\Http\Controllers\Eltern;

use App\Http\Controllers\Controller;
use App\Models\TransitionGuardian;
use App\Transition\Parents\Access\ParentSession;
use App\Transition\Parents\Reports\ParentReports;
use App\Transition\RelationshipType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Angaben im Elternzugang (#225, Paket E2): Personalien des Kindes und die eigenen Angaben der angemeldeten Person,
 * ohne AHV-Nummer, Rückseite, besondere Angaben und Abteilung (Auflage 737); von der anderen Person nur «erfasst
 * ja/nein» (Auflage 738). «Angaben stimmen» speichert nur den Zeitpunkt; Korrekturen und eine zweite Person gehen als
 * Meldung an das Sekretariat (ParentReports). Kind und Zugang nur aus der Sitzung.
 */
class DetailsController extends Controller
{
    /** Erlaubte Props der Seite (zusätzlich zu den gemeinsamen Angaben); geprüft im Test */
    public const PROPS = ['child', 'person', 'other_person', 'confirmed_on', 'reports', 'can_report_second', 'fields', 'relationships', 'session'];

    public function show(Request $request): Response
    {
        $access = ParentSession::access($request);
        $student = $access->student;
        $guardian = $access->guardian;
        $other = TransitionGuardian::query()->where('transition_student_id', $student->id)
            ->where('id', '!=', $guardian->id)->exists();

        return Inertia::render('eltern/angaben', [
            'child' => [
                'family_name' => $student->family_name,
                'given_name' => $student->given_name,
                'born_on' => $student->born_on->toDateString(),
                'street_address' => $student->street_address,
                'postal_code' => $student->postal_code,
                'locality' => $student->locality,
                'phone' => $student->phone,
            ],
            'person' => [
                'last_name' => $guardian->last_name,
                'first_name' => $guardian->first_name,
                'relationship_type' => $guardian->relationship_type->label(),
                'email' => $guardian->email,
                'mobile_phone' => $guardian->mobile_phone,
            ],
            'other_person' => ['recorded' => $other],
            'confirmed_on' => $access->personal_data_confirmed_at?->copy()->setTimezone('Europe/Zurich')->toDateString(),
            'reports' => ParentReports::forParent($access),
            'can_report_second' => ! $other && ParentReports::canReportSecond($student),
            'fields' => ['student' => ParentReports::STUDENT_FIELDS, 'guardian' => ParentReports::GUARDIAN_FIELDS],
            'relationships' => array_map(fn (RelationshipType $type): array => ['value' => $type->value, 'label' => $type->label()], RelationshipType::cases()),
            'session' => ParentSession::remaining($request),
        ]);
    }

    public function confirm(Request $request, ParentReports $reports): RedirectResponse
    {
        $reports->confirm(ParentSession::access($request));

        return back()->with('status', 'Vielen Dank. Sie haben bestätigt, dass die Angaben stimmen.');
    }

    public function report(Request $request, ParentReports $reports): RedirectResponse
    {
        $data = $request->validate([
            'target' => ['required', Rule::in([ParentReports::STUDENT, ParentReports::GUARDIAN])],
            'field' => ['required', 'string', 'max:40'],
            'value' => ['nullable', 'string', 'max:300'],
        ]);
        $reports->report(ParentSession::access($request), $data['target'], $data['field'], (string) ($data['value'] ?? ''));

        return back()->with('status', 'Ihre Korrektur ist eingegangen. Die Schule prüft sie.');
    }

    public function second(Request $request, ParentReports $reports): RedirectResponse
    {
        $data = $request->validate([
            'last_name' => ['nullable', 'string', 'max:300'],
            'first_name' => ['nullable', 'string', 'max:300'],
            'relationship_type' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'string', 'max:300'],
            'mobile_phone' => ['nullable', 'string', 'max:300'],
        ]);
        $reports->reportSecondGuardian(ParentSession::access($request), $data);

        return back()->with('status', 'Ihre Angaben zur zweiten Person sind eingegangen. Die Schule prüft sie.');
    }
}
