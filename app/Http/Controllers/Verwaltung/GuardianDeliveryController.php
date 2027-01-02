<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Models\ParentAccess;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Signature\SignatureWorkflow;
use App\Support\Organization;
use App\Transition\GuardianAuthority;
use App\Transition\Parents\AddressRelease;
use App\Transition\Parents\ImageConsent;
use App\Transition\Parents\Slots\AppointmentSight;
use App\Transition\RoundLock;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
        DB::transaction(function () use ($guardian, $set): void {
            AppointmentSight::lockForProtection($guardian->transition_student_id);
            $guardian->forceFill(['no_delivery_at' => $set ? now() : null])->save();
        });
        SecurityLog::record('guardian.no_delivery', Organization::id(), [
            'student_id' => $student->id,
            'guardian_id' => $guardian->id,
            'set' => $set,
        ]);
        // bestätigter Elternzugang bleibt nutzbar (Auflage 1246)
        $hasAccess = $set && ParentAccess::query()->where('transition_guardian_id', $guardian->id)
            ->whereNull('no_access_at')->whereNotNull('email_confirmed_at')->exists();
        $running = $set && SignatureWorkflow::runningFor($student->id);

        return back()->with('status', match (true) {
            ! $set => '«Keine Zustellung» aufgehoben. Die Person erhält wieder Mitteilungen.',
            $running => '«Keine Zustellung» vermerkt. Achtung: Eine digitale Unterschrift läuft noch; bitte zurückziehen und erneut senden, damit die Person keine Einladung von Deepsign mehr erhält.',
            default => '«Keine Zustellung» vermerkt. Die Person erhält keine Mitteilungen der Registry mehr.',
        }.($hasAccess ? ' Ein bereits bestätigter Elternzugang bleibt nutzbar; sperren mit «kein Elternzugang».' : ''));
    }

    /** Berechtigung einer Person (#877, U130): Historie ohne Wert, Sicherheitsprotokoll mit IDs und neuer Stufe (im Modell). */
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
        $running = $authority !== GuardianAuthority::Parental && SignatureWorkflow::runningFor($student->id);

        return back()->with('status', match ($authority) {
            GuardianAuthority::Parental => 'Gespeichert. Die Person ist erziehungsberechtigt.',
            GuardianAuthority::Information => 'Gespeichert. Die Person sieht den Elternzugang, kann aber nichts melden, keinen Termin wählen und nicht unterschreiben.',
            GuardianAuthority::None => 'Gespeichert. Die Person hat keinen Elternzugang und erhält keine Mitteilungen.',
        }.($running ? SignatureWorkflow::AUTHORITY_CHANGED : ''));
    }

    /**
     * Haken der Schulverwaltung Primar «Darf die Adresse des Kindes sehen» entfernen (#881, U132, Auflage 2254). Setzen kann ihn nur die
     * Primarschule; darum gibt es hier keinen Weg zurück.
     */
    public function removeAddressRelease(TransitionStudent $student, int $position): RedirectResponse
    {
        RoundLock::assertWritable($student->round, 'address_release');
        $guardian = TransitionGuardian::query()->where('transition_student_id', $student->id)->where('position', $position)->firstOrFail();
        AddressRelease::set($guardian, false);

        return back()->with('status', 'Gespeichert. Die Person sieht die Adresse des Kindes im Elternzugang nicht mehr.');
    }

    /** Widerruf der Bildverwendung, der beim Sekretariat eingeht (#886, U133, Auflage 2255): nur Nein, nie Ja. */
    public function withdrawImages(Request $request, TransitionStudent $student, int $position): RedirectResponse
    {
        $data = $request->validate(['scope' => ['required', Rule::in([ImageConsent::ALL, ImageConsent::SHARING])]], ['scope.*' => 'Bitte wählen, was die Person widerruft.']);
        RoundLock::assertWritable($student->round, 'scope');
        $guardian = TransitionGuardian::query()->where('transition_student_id', $student->id)->where('position', $position)->firstOrFail();
        ImageConsent::withdraw($guardian, $data['scope'] === ImageConsent::ALL);

        return back()->with('status', 'Widerruf gespeichert, ab sofort gilt Nein. Ist das Kind schon in Escola erfasst, bitte die Angabe dort anpassen.');
    }
}
