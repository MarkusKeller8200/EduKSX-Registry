<?php

namespace App\Transition\Parents\Preinfo;

use App\Models\ParentAccess;
use App\Models\ParentPendingSubmission;
use App\Models\ParentPreliminaryResponse;
use App\Models\PlacementDecision;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Support\Organization;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\Pending\PendingSubmissions;
use App\Transition\Parents\Slots\AppointmentSight;
use App\Transition\RoundLock;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Vorinformation der Eltern vor dem Gespräch (#228, Paket E5, Auflage 743, O5, O9, O12, O13):
 *
 * - Je Person (Zugang) «einverstanden» oder «im Gespräch besprechen»; die Abteilung des ZE1 wird nie angezeigt (die
 *   provisorische Zuteilung der KLP nur mit Freigabe, F1 hebt O12 dafür auf: ProvisionalPlacements::forParents). Keine
 *   Rechtswirkung: massgebend ist die Unterschrift auf dem Zuteilungsentscheid; füllt keinen ZE1 vor.
 * - Änderbar bis zum Gespräch: solange der Termin (falls einer besteht) nicht vorbei und der ZE1 nicht erfasst ist.
 * - Die andere Person sieht die Antwort nicht. Die KLP sieht in der Übersicht nur «Rückmeldung ja/nein», den Stand je
 *   Kind («einverstanden», «Gespräch verlangt»; bei Widerspruch «Gespräch verlangt», ohne wer) nur auf der Seite
 *   «Elterninfo» und beim Kind. Nichts für die Verwaltung, nie in Druck, Export, PDF oder Escola (Auflage 601).
 * - Gelöscht, sobald der ZE1 mit der Erklärung der Eltern erfasst ist (PlacementDecision::saved; der Ereignis-Hook greift
 *   nur bei Eloquent – Wächter im Test `test_ze1_nur_ueber_eloquent_geschrieben`), bei «nicht
 *   eintretend», beim Abschluss der Einschulung und mit Zugang, Kind bzw. Einschulung (Cascade).
 */
final class ParentPreinformation
{
    public const RESPONSES = [ParentPreliminaryResponse::AGREED, ParentPreliminaryResponse::DISCUSS];

    /** Stand je Kind für die KLP */
    public const NONE = 'none';

    public const AGREED = 'agreed';

    public const DISCUSS = 'discuss';

    /**
     * Eigene Antwort mit Stand für die Seite «Rückmeldung» (#840): nachträglich geändert ja/nein und Tag der letzten Antwort.
     *
     * @return array{response: string|null, changed: bool, sent_on: string|null}
     */
    public static function stateOf(ParentAccess $access): array
    {
        // ohne Brief die eben gesendete, noch unbestätigte Antwort (#1046)
        $pending = PendingSubmissions::of($access, ParentPendingSubmission::RESPONSE)->first();
        if ($pending !== null) {
            return ['response' => (string) $pending->payload['response'], 'changed' => false, 'sent_on' => PendingSubmissions::day($pending)];
        }
        $row = ParentPreliminaryResponse::query()->where('parent_access_id', $access->id)->first();
        $response = in_array($row?->response, self::RESPONSES, true) ? $row->response : null;

        return [
            'response' => $response,
            // der Zähler steigt nur, wenn sich die Antwort wirklich ändert
            'changed' => $response !== null && $row->lock_version > 0,
            'sent_on' => $response !== null ? $row->updated_at?->copy()->setTimezone('Europe/Zurich')->toDateString() : null,
        ];
    }

    /**
     * Darf die Person (noch) antworten? Nur offenes Kind, ZE1 ohne Erklärung der Eltern, Termin nicht vorbei (nur einer, den sie sieht, #1074).
     */
    public static function editable(ParentAccess $access): bool
    {
        $student = $access->student;
        if (! ParentAccessService::studentOpen($student)) {
            return false;
        }
        $first = PlacementDecision::query()->where('transition_student_id', $student->id)->where('stage', 1)->first();
        if ($first?->parent_consent !== null) {
            return false;
        }
        $appointment = $student->conversationAppointment()->first();

        return $appointment === null || ! AppointmentSight::sees($appointment, $access->guardian, $student) || $appointment->scheduled_at->isFuture();
    }

    /**
     * Antwort der Person: gilt mit Brief sofort, ohne Brief erst nach der Bestätigung durch die Klassenlehrperson (#1046).
     *
     * @throws ValidationException
     */
    public function submit(ParentAccess $access, string $response): void
    {
        self::assertPossible($access, $response);
        PendingSubmissions::needed($access)
            ? PendingSubmissions::submit($access, ParentPendingSubmission::RESPONSE, ['response' => $response])
            : $this->save($access, $response);
    }

    /** @throws ValidationException */
    private static function assertPossible(ParentAccess $access, string $response): void
    {
        if (! in_array($response, self::RESPONSES, true)) {
            throw ValidationException::withMessages(['response' => 'Bitte wählen Sie eine Antwort.']);
        }
        if (! self::editable($access)) {
            throw ValidationException::withMessages(['response' => 'Eine Rückmeldung ist nicht mehr möglich. Massgebend ist der Zuteilungsentscheid.']);
        }
    }

    /**
     * Antwort speichern bzw. ändern (je Person eine).
     *
     * @throws ValidationException
     */
    public function save(ParentAccess $access, string $response): void
    {
        $student = $access->student;
        self::assertPossible($access, $response);
        // Kind und Einschulung immer aus dem Zugang (kein zusammengesetzter Fremdschlüssel, Migration 030800)
        $write = fn () => DB::transaction(function () use ($access, $student, $response): void {
            RoundLock::assertAccessible($student->transition_round_id, 'response');
            $row = ParentPreliminaryResponse::query()->where('parent_access_id', $access->id)->lockForUpdate()->first()
                ?? new ParentPreliminaryResponse;
            $row->forceFill([
                'transition_round_id' => $student->transition_round_id,
                'transition_student_id' => $student->id,
                'parent_access_id' => $access->id,
                'response' => $response,
            ])->save();
        });
        try {
            $write();
        } catch (UniqueConstraintViolationException) {
            // erste Antwort gleichzeitig zweimal gesendet: die Zeile besteht jetzt, also ändern statt anlegen
            $write();
        }
        // ohne Inhalt der Antwort
        SecurityLog::record('parent_preinfo.saved', Organization::id(), [
            'parent_access_id' => $access->id,
            'student_id' => $student->id,
        ], null, ParentAccessService::actor($access));
    }

    /** Hat mindestens eine Person geantwortet? (Spalte in der Übersicht, nur ja/nein) */
    public static function given(TransitionStudent $student): bool
    {
        return ParentPreliminaryResponse::query()->where('transition_student_id', $student->id)->exists();
    }

    /**
     * Stand je Kind (Seite «Elterninfo» und Kind der KLP): keine Angabe, einverstanden (alle Antworten), sonst «Gespräch
     * verlangt» – auch bei Widerspruch zweier Personen (O5), ohne zu sagen, wer was geantwortet hat.
     */
    public static function summary(TransitionStudent $student): string
    {
        return self::summaries([$student->id])[$student->id];
    }

    /**
     * Stand für mehrere Kinder in einer Abfrage (Seite «Elterninfo» der KLP, keine Abfrage je Kind).
     *
     * @param  list<string>  $studentIds
     * @return array<string, string>
     */
    public static function summaries(array $studentIds): array
    {
        $byStudent = ParentPreliminaryResponse::query()->whereIn('transition_student_id', $studentIds)->get()
            ->groupBy('transition_student_id');
        $out = [];
        foreach ($studentIds as $id) {
            $responses = $byStudent->get($id, collect())->map(fn (ParentPreliminaryResponse $row): string => (string) $row->response);
            $out[$id] = $responses->isEmpty() ? self::NONE
                : ($responses->every(fn (string $r): bool => $r === ParentPreliminaryResponse::AGREED) ? self::AGREED : self::DISCUSS);
        }

        return $out;
    }

    /** Antworten eines Kindes löschen (ZE1 erfasst, «nicht eintretend»); Anzahl. */
    public static function forgetStudent(TransitionStudent|string $student): int
    {
        $id = $student instanceof TransitionStudent ? $student->id : $student;
        // auch die noch unbestätigte (#1046): Nach dem Entscheid zählt sie nicht mehr
        ParentPendingSubmission::query()->where('transition_student_id', $id)->where('kind', ParentPendingSubmission::RESPONSE)->delete();
        $count = 0;
        foreach (ParentPreliminaryResponse::query()->where('transition_student_id', $id)->get() as $row) {
            $row->delete();
            $count++;
        }

        return $count;
    }

    /** Antworten einer Einschulung löschen (Abschluss); Anzahl. */
    public static function forgetRound(TransitionRound $round): int
    {
        $count = 0;
        foreach (ParentPreliminaryResponse::query()->where('transition_round_id', $round->id)->get() as $row) {
            $row->delete();
            $count++;
        }

        return $count;
    }
}
