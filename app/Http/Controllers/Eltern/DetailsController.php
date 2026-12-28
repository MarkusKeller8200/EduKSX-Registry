<?php

namespace App\Http\Controllers\Eltern;

use App\Http\Controllers\Controller;
use App\Models\ParentAccess;
use App\Models\TransitionGuardian;
use App\Transition\Parents\Access\LoginWithoutLetter;
use App\Transition\Parents\Access\ParentSession;
use App\Transition\Parents\ChildAddress;
use App\Transition\Parents\ParentPortal;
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
 * Meldung an das Sekretariat (ParentReports). Kind und Zugang nur aus der Sitzung. Die Adresse des Kindes erscheint nur
 * bei gleicher Adresse der Person (Auflage 751, ChildAddress).
 */
class DetailsController extends Controller
{
    /** Erlaubte Props der Seite (zusätzlich zu den gemeinsamen Angaben); geprüft im Test */
    public const PROPS = ['portal', 'child', 'person', 'other_person', 'confirmed_on', 'reports', 'can_report_second', 'fields', 'relationships', 'session', 'address_hidden', 'limited'];

    public function show(Request $request): Response
    {
        $access = ParentSession::access($request);
        if (LoginWithoutLetter::applies($access)) {
            return self::limited($request, $access);
        }
        $student = $access->student;
        $guardian = $access->guardian;
        $other = TransitionGuardian::query()->where('transition_student_id', $student->id)
            ->where('id', '!=', $guardian->id)->exists();
        $address = ChildAddress::visibleTo($guardian, $student);

        return Inertia::render('eltern/angaben', [
            'portal' => ParentPortal::header($access),
            'child' => [
                'family_name' => $student->family_name,
                'given_name' => $student->given_name,
                'born_on' => $student->born_on->toDateString(),
                'street_address' => $address ? $student->street_address : null,
                'postal_code' => $address ? $student->postal_code : null,
                'locality' => $address ? $student->locality : null,
                // Telefon des Haushalts wie die Adresse (Auflage 1247)
                'phone' => $address ? $student->phone : null,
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
            // offene Meldungen zu Adresse und Telefon des Kindes nie an eine Person, die sie nicht sieht (Auflagen 751, 1247)
            'reports' => array_values(array_filter(ParentReports::forParent($access), fn (array $report): bool => $address
                || $report['target'] !== ParentReports::STUDENT || ! in_array($report['field'], ChildAddress::FIELDS, true))),
            'can_report_second' => ! $other && ParentReports::canReportSecond($student),
            'fields' => ['student' => ParentReports::STUDENT_FIELDS, 'guardian' => ParentReports::GUARDIAN_FIELDS],
            'relationships' => array_map(fn (RelationshipType $type): array => ['value' => $type->value, 'label' => $type->label()], RelationshipType::cases()),
            'session' => ParentSession::remaining($request),
            'address_hidden' => ! $address,
            'limited' => false,
        ]);
    }

    /** Ohne Brief (#745): nur Namen und eigene Kontaktangaben, die Mobilnummer gekürzt; nichts über die andere Person. */
    private static function limited(Request $request, ParentAccess $access): Response
    {
        $guardian = $access->guardian;
        $fields = LoginWithoutLetter::FIELDS;
        $reports = array_filter(ParentReports::forParent($access), fn (array $r): bool => in_array($r['field'], $fields[$r['target']] ?? [], true));

        return Inertia::render('eltern/angaben', [
            'portal' => ParentPortal::header($access),
            'child' => ['family_name' => $access->student->family_name, 'given_name' => $access->student->given_name],
            'person' => [
                'last_name' => $guardian->last_name,
                'first_name' => $guardian->first_name,
                'email' => $guardian->email,
                'mobile_phone' => LoginWithoutLetter::maskedPhone($guardian->mobile_phone),
            ],
            'other_person' => null,
            'confirmed_on' => $access->personal_data_confirmed_at?->copy()->setTimezone('Europe/Zurich')->toDateString(),
            'reports' => array_values(array_map(fn (array $r): array => $r['field'] === 'mobile_phone' ? ['value' => LoginWithoutLetter::maskedPhone($r['value'])] + $r : $r, $reports)),
            'can_report_second' => false,
            'fields' => [
                'student' => array_intersect_key(ParentReports::STUDENT_FIELDS, array_flip($fields['student'])),
                'guardian' => array_intersect_key(ParentReports::GUARDIAN_FIELDS, array_flip($fields['guardian'])),
            ],
            'relationships' => [],
            'session' => ParentSession::remaining($request),
            'address_hidden' => false,
            'limited' => true,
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
        $access = ParentSession::access($request);
        // ohne Brief (#745): nur zu den gezeigten Feldern
        abort_if(LoginWithoutLetter::applies($access) && ! in_array($data['field'], LoginWithoutLetter::FIELDS[$data['target']], true), 404);
        // Adresse und Telefon des Kindes: Korrektur nur, wenn die Person sie auch sieht (Auflagen 751, 1247)
        if ($data['target'] === ParentReports::STUDENT && in_array($data['field'], ChildAddress::FIELDS, true)
            && ! ChildAddress::visibleTo($access->guardian, $access->student)) {
            abort(404);
        }
        $reports->report($access, $data['target'], $data['field'], (string) ($data['value'] ?? ''));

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
