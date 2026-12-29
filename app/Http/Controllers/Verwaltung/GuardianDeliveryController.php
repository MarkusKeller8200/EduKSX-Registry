<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Models\ParentAccess;
use App\Models\SignatureRequest;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Support\Organization;
use App\Transition\GuardianAuthority;
use App\Transition\RoundLock;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Vermerk «keine Zustellung» je erziehungsberechtigte Person (#327, U70, Auflagen 1235, 1236): Die Person erhält keine
 * Mitteilungen der Registry (Deepsign, Elternzugang, Zuteilungsentscheid, Zweitgespräch). Ohne Grund (Auflage 1235);
 * Recht transition_rounds.write und transition_students.read_personal (Route). Wer und wann: Historie (ohne Wert) und
 * Sicherheitsprotokoll nur mit IDs. Laufende Deepsign-Aufträge werden nicht automatisch zurückgezogen; die Meldung weist
 * darauf hin (Auflage 1236).
 */
class GuardianDeliveryController extends Controller
{
    public function update(Request $request, TransitionStudent $student, int $position): RedirectResponse
    {
        $data = $request->validate(['no_delivery' => ['required', 'boolean']]);
        RoundLock::assertWritable($student->round, 'no_delivery');
        /** @var TransitionGuardian $guardian */
        $guardian = TransitionGuardian::query()->where('transition_student_id', $student->id)->where('position', $position)->firstOrFail();
        $set = (bool) $data['no_delivery'];
        if (($guardian->no_delivery_at !== null) === $set) {
            return back();
        }
        $guardian->forceFill(['no_delivery_at' => $set ? now() : null])->save();
        SecurityLog::record('guardian.no_delivery', Organization::id(), [
            'student_id' => $student->id,
            'guardian_id' => $guardian->id,
            'set' => $set,
        ]);
        // bestätigter Elternzugang bleibt nutzbar (Auflage 1246)
        $hasAccess = $set && ParentAccess::query()->where('transition_guardian_id', $guardian->id)
            ->whereNull('no_access_at')->whereNotNull('email_confirmed_at')->exists();
        $running = $set && SignatureRequest::query()->where('transition_student_id', $student->id)
            ->whereIn('status', SignatureRequest::WITHDRAWABLE)->exists();

        return back()->with('status', match (true) {
            ! $set => '«Keine Zustellung» aufgehoben. Die Person erhält wieder Mitteilungen.',
            $running => '«Keine Zustellung» vermerkt. Achtung: Eine digitale Unterschrift läuft noch; bitte zurückziehen und erneut senden, damit die Person keine Einladung von Deepsign mehr erhält.',
            default => '«Keine Zustellung» vermerkt. Die Person erhält keine Mitteilungen der Registry mehr.',
        }.($hasAccess ? ' Ein bereits bestätigter Elternzugang bleibt nutzbar; sperren mit «kein Elternzugang».' : ''));
    }

    /** Berechtigung einer Person (#877, U130): Historie mit altem und neuem Wert, Sicherheitsprotokoll nur mit IDs und neuer Stufe. */
    public function authority(Request $request, TransitionStudent $student, int $position): RedirectResponse
    {
        $data = $request->validate(['authority' => ['required', Rule::enum(GuardianAuthority::class)]]);
        RoundLock::assertWritable($student->round, 'authority');
        $guardian = TransitionGuardian::query()->where('transition_student_id', $student->id)->where('position', $position)->firstOrFail();
        $authority = GuardianAuthority::from($data['authority']);
        if ($guardian->authority === $authority) {
            return back();
        }
        $guardian->forceFill(['authority' => $authority])->save();
        SecurityLog::record('guardian.authority', Organization::id(), [
            'student_id' => $student->id,
            'guardian_id' => $guardian->id,
            'authority' => $authority->value,
        ]);
        $running = $authority !== GuardianAuthority::Parental && SignatureRequest::query()->where('transition_student_id', $student->id)
            ->whereIn('status', SignatureRequest::WITHDRAWABLE)->exists();

        return back()->with('status', match ($authority) {
            GuardianAuthority::Parental => 'Gespeichert. Die Person ist erziehungsberechtigt.',
            GuardianAuthority::Information => 'Gespeichert. Die Person sieht den Elternzugang, kann aber nichts melden, keinen Termin wählen und nicht unterschreiben.',
            GuardianAuthority::None => 'Gespeichert. Die Person hat keinen Elternzugang und erhält keine Mitteilungen.',
        }.($running ? ' Achtung: Eine digitale Unterschrift läuft noch; bitte zurückziehen und erneut senden, damit nur Erziehungsberechtigte unterschreiben.' : ''));
    }
}
