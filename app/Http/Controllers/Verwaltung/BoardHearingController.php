<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Support\Quantity;
use App\Transition\Process\BoardDecisionService;
use App\Transition\Process\BoardHearings;
use App\Transition\Process\HearingAbsence;
use App\Transition\Process\PrimarySchoolHeads;
use App\Transition\Process\SecondTalkPlanning;
use App\Transition\StudentView;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Anhörung vor der Schulpflege (#203, Paket Z8, U45): Termin erfassen, ändern, löschen und Einladung ohne Link an
 * Schulleitung und Lehrperson Sek senden. Routen verlangen placement_decisions.board_write und
 * placement_decisions.read_sensitive sowie einen frischen zweiten Faktor wie die Stufe 3 (Auflage 639). Angezeigt wird
 * der Termin auf der Seite Schulpflege und Rekurse (BoardCaseController).
 */
class BoardHearingController extends Controller
{
    public function update(Request $request, TransitionStudent $student, BoardHearings $hearings): RedirectResponse
    {
        $request->merge(array_map(fn (mixed $v): string => trim((string) $v), $request->only([
            'school_head_name', 'school_head_email', 'secondary_teacher_name', 'secondary_teacher_email', 'place',
        ])));
        $domain = function (string $attribute, mixed $value, Closure $fail): void {
            if ((string) $value !== '' && ! SecondTalkPlanning::allowsSecondaryEmail((string) $value)) {
                $allowed = SecondTalkPlanning::allowedDomains();
                $fail($allowed === []
                    ? 'Für Lehrpersonen ist noch keine Domain freigegeben. Bitte die Administration informieren.'
                    : 'Nur Adressen der Schule. Erlaubt: '.implode(', ', $allowed).'.');
            }
        };
        // die Schulleitung ist immer jene der Primarschule des Kindes (#735)
        $headDomain = function (string $attribute, mixed $value, Closure $fail) use ($student): void {
            if ((string) $value !== '' && ! PrimarySchoolHeads::allowsEmail($student, (string) $value)) {
                $allowed = PrimarySchoolHeads::domains($student);
                $fail($allowed === []
                    ? 'Bei der Schulgemeinde ist noch keine E-Mail-Domain erfasst. Die Administration trägt sie unter «Schulen» ein.'
                    : 'Nur Adressen der Schulleitung der Primarschule. Erlaubt: '.implode(', ', $allowed).'.');
            }
        };
        $data = $request->validate([
            'lock_version' => ['required', 'integer', 'min:0'],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'place' => ['nullable', 'string', 'max:200'],
            'school_head_name' => ['required', 'string', 'max:200'],
            'school_head_email' => ['required', 'string', 'email', 'max:254', $headDomain],
            'secondary_teacher_name' => ['nullable', 'required_with:secondary_teacher_email', 'string', 'max:200'],
            'secondary_teacher_email' => ['nullable', 'required_with:secondary_teacher_name', 'string', 'email', 'max:254', $domain],
        ], [
            'date.required' => 'Bitte das Datum eintragen.',
            'time.required' => 'Bitte die Zeit eintragen.',
            'school_head_name.required' => 'Bitte den Namen der Schulleitung der Primarschule eintragen.',
            'school_head_email.required' => 'Bitte die E-Mail-Adresse der Schulleitung der Primarschule eintragen.',
            'secondary_teacher_name.required_with' => 'Bitte auch den Namen der Lehrperson eintragen.',
            'secondary_teacher_email.required_with' => 'Bitte auch die E-Mail-Adresse der Lehrperson eintragen.',
        ]);
        $teacher = (string) ($data['secondary_teacher_name'] ?? '');
        $place = (string) ($data['place'] ?? '');
        $scheduled = Carbon::createFromFormat('!Y-m-d H:i', $data['date'].' '.$data['time']);
        if (! $scheduled instanceof Carbon) {
            throw ValidationException::withMessages(['date' => 'Bitte ein gültiges Datum eintragen.']);
        }
        $hearings->save($student, [
            'scheduled_at' => $scheduled,
            'place' => $place !== '' ? $place : null,
            'school_head_name' => (string) $data['school_head_name'],
            'school_head_email' => (string) $data['school_head_email'],
            'secondary_teacher_name' => $teacher !== '' ? $teacher : null,
            'secondary_teacher_email' => $teacher !== '' ? (string) $data['secondary_teacher_email'] : null,
        ], (int) $data['lock_version']);

        return back()->with('status', 'Anhörungstermin gespeichert.');
    }

    /** Durchgeführte Anhörung: nur das Datum (#706, U92); leer nimmt die Angabe zurück. */
    public function held(Request $request, TransitionStudent $student, BoardDecisionService $service): RedirectResponse
    {
        $data = $request->validate([
            'lock_version' => ['required', 'integer', 'min:0'],
            'held_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'hearing_absence' => ['nullable', Rule::enum(HearingAbsence::class)],
        ], ['held_on.before_or_equal' => 'Das Datum darf nicht in der Zukunft liegen.']);
        $held = (string) ($data['held_on'] ?? '');
        $service->recordHearing($student, $held !== '' ? $held : null, (int) $data['lock_version'], HearingAbsence::tryFrom((string) ($data['hearing_absence'] ?? '')));

        return back()->with('status', $held !== '' ? 'Anhörung festgehalten.' : 'Angabe zur Anhörung entfernt.');
    }

    public function destroy(Request $request, TransitionStudent $student, BoardHearings $hearings): RedirectResponse
    {
        $data = $request->validate(['lock_version' => ['required', 'integer', 'min:1']]);
        $hearings->delete($student, (int) $data['lock_version']);

        return back()->with('status', 'Anhörungstermin gelöscht.');
    }

    /** Brief «Einladung zur Anhörung» an die Eltern als PDF: Die Eltern erhalten keine E-Mail (Auflage 639), nie gespeichert. */
    public function letter(Request $request, TransitionStudent $student, BoardHearings $hearings): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        // der Brief trägt die Adresse des Kindes (#1012, Auflage 2523)
        StudentView::denyHiddenContacts($user, $student, 'hearing_letter', 'Den Brief erstellt die Administration.');
        try {
            $content = $hearings->letter($student);
        } catch (ValidationException $e) {
            // «zurück» wäre bei erneutem Öffnen der Brief selbst
            throw $e->redirectTo('/verwaltung/einschulungen/'.$student->transition_round_id.'/schulpflege');
        }

        return response($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="einladung-anhoerung.pdf"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function invite(TransitionStudent $student, BoardHearings $hearings): RedirectResponse
    {
        $result = $hearings->invite($student);
        $message = 'Einladung an '.Quantity::of($result['recipients'], 'Person', 'Personen').' versendet.';
        if ($result['skipped'] > 0) {
            $message .= ' '.Quantity::of($result['skipped'], 'Adresse', 'Adressen').' ausserhalb der erlaubten Domains nicht angeschrieben.';
        }

        return back()->with('status', $message);
    }
}
