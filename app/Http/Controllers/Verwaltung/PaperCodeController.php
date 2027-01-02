<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\HouseScope;
use App\Http\Controllers\Controller;
use App\Models\DocumentCode;
use App\Models\SignatureRequest;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Signature\IntakeState;
use App\Signature\PaperCodeState;
use App\Signature\PaperConfirmation;
use App\Support\Organization;
use App\Transition\Form\DocumentCodes;
use App\Transition\Handover\HandoverConsent;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Dokumenteneingang › Papier zuordnen (#707, #199, Paket Z5 aus #189, Entscheid D3, Auflagen 614–618): Ein von Hand unterschriebenes
 * Blatt wird über den Dokumentcode unten auf dem Blatt (Eingabe oder Scanner) dem richtigen Kind und Stand zugeordnet.
 *
 * - Recht signature_requests.write, Rate-Limit «paper-code» (Auflage 615); der Code ist kein Zugang, nur ein Verweis.
 * - Eingabe tolerant (DocumentCode::normalize); falsches Format und unbekannter Code ergeben dieselbe Meldung (kein
 *   Hinweis auf die Existenz eines Codes).
 * - Vorschau: Kind (Name, Klasse), Dokument, Stand (gedruckt am, aktuell bzw. älter). Ein älterer Stand wird mit eigenem
 *   Hinweis abgelehnt (Auflage 615).
 * - «Papier liegt vor» für alle vier Dokumente (Entscheid Markus 11.12.2026): Rückseite wie auf der Seite des Kindes
 *   (#16), Formular, ZE1 und ZE2 nach dem Abschluss durch die Klassenlehrperson (PaperConfirmation::confirmDocument).
 *   ZE2 nur mit placement_decisions.read_sensitive (auch beim Bestätigen erneut geprüft).
 * - Sicherheitsprotokoll paper_codes.lookup mit Ergebnis und IDs, nie mit dem Code (Auflage 616). Stapel-Scans
 *   über «Scan einlesen» (#231, PaperScanController, Auflagen 770–779).
 * - Das Ergebnis der Prüfung steht nur als ID der Code-Zeile in der Sitzung, der Code nie in einer Adresse. Bestätigt
 *   wird der zuletzt geprüfte Code dieser Sitzung (ohne erneute Eingabe), nach erneuter Prüfung des Stands.
 */
class PaperCodeController extends Controller
{
    public const UNKNOWN = 'Diesen Code gibt es nicht. Bitte prüfen Sie die Eingabe.';

    public const STALE = 'Dieser Code gehört zu einem älteren Stand. Bitte das aktuelle Blatt drucken und unterschreiben lassen.';

    public const NO_RIGHT = 'Für dieses Dokument fehlt Ihnen das Recht. Bitte das Blatt der Schulleitung geben.';

    public const NOT_CONFIRMABLE = 'Dieses Dokument lässt sich noch nicht als unterschrieben bestätigen, weil es noch nicht abgeschlossen ist. Bitte das Blatt zu den Unterlagen des Kindes legen.';

    /** Personaldaten V8 (#825, Auflage 2201) */
    public const NO_SIGNATURE = 'Das Blatt «Personaldaten» wird nur mit AHV-Nummer unterschrieben und bestätigt. Diese ist hier nicht eingeschaltet. Korrekturen bitte bei den Angaben des Kindes eintragen.';

    public const PERSONAL_DATA = 'Erst bestätigen, wenn alle nötigen Unterschriften vorliegen, bei zwei Einzelblättern also beide. Danach die Korrekturen von Hand eintragen: Mit geänderten Angaben gilt der Code als älterer Stand. Auf dem Blatt kann die AHV-Nummer stehen: nie als Datei ablegen, nie per E-Mail senden.';

    public const CHECK_FIRST = 'Bitte zuerst den Dokumentcode prüfen.';

    public const SIGNATURE_STARTED = 'Für dieses Dokument läuft inzwischen eine digitale Unterschrift. Bitte den Hinweis beachten und erneut bestätigen.';

    private const SESSION = 'zuteilung_papier_ergebnis';

    /** zuletzt geprüfter aktueller Code der Sitzung (ID der Code-Zeile) mit Kennung der Anzeige für «Papier liegt vor» */
    private const SESSION_CONFIRM = 'zuteilung_papier_bestaetigen';

    public function __construct(private readonly PaperCodeState $state) {}

    /**
     * Ergebnis der letzten Prüfung für den Dokumenteneingang; einmalig (flash).
     *
     * @return array<string, mixed>|null
     */
    public function result(Request $request): ?array
    {
        $id = $request->session()->get(self::SESSION);
        $row = is_string($id)
            ? DocumentCode::query()->with('student.transitionClass.school', 'student.round', 'student.form')->find($id)
            : null;

        return $row !== null && $this->mayReadDocument($request, $row) ? $this->describe($request, $row) : null;
    }

    /** Code prüfen und die Zuordnung zeigen (ohne etwas zu ändern). */
    public function check(Request $request): RedirectResponse
    {
        $request->session()->forget(self::SESSION_CONFIRM);
        $row = $this->lookup($request);
        $request->session()->flash(self::SESSION, $row->id);
        $request->session()->put(self::SESSION_CONFIRM, ['row' => $row->id, 'check' => Str::random(32)]);

        return redirect()->route('verwaltung.zuteilung.eingang', ['reiter' => 'papier']);
    }

    /** «Papier liegt vor» über den Code bestätigen (nur aktueller Stand). */
    public function confirm(Request $request, PaperConfirmation $paper): RedirectResponse
    {
        $id = $request->session()->get(self::SESSION_CONFIRM.'.row');
        $check = $request->session()->get(self::SESSION_CONFIRM.'.check');
        $row = is_string($id) ? DocumentCode::query()->find($id) : null;
        // nur das angezeigte Blatt: ein zweites Fenster kann inzwischen ein anderes geprüft haben (Auflage 1940)
        if ($row === null || ! is_string($check) || ! hash_equals($check, $request->string('check')->toString())) {
            throw ValidationException::withMessages(['code' => self::CHECK_FIRST]);
        }
        if (! $this->mayReadDocument($request, $row)) {
            // auch die Vorschau: Das Recht kann seit der Prüfung weggefallen sein (Auflage 1948)
            $request->session()->forget([self::SESSION, self::SESSION_CONFIRM]);
            throw ValidationException::withMessages(['code' => self::NO_RIGHT]);
        }
        $request->session()->flash(self::SESSION, $row->id);
        $request->validate(['confirm' => ['accepted']], ['confirm.accepted' => 'Bitte bestätigen, dass das unterschriebene Blatt auf Papier vorliegt.']);
        $current = $this->isCurrent($row);
        $this->log('confirm', $row, $current);
        if (! $current) {
            $request->session()->forget(self::SESSION_CONFIRM);
            throw ValidationException::withMessages(['code' => self::STALE]);
        }
        $student = $row->student;
        if (! $this->confirmable($row)) {
            $request->session()->flash(self::SESSION, $row->id);
            throw ValidationException::withMessages(['code' => $row->document === DocumentCodes::PERSONAL_DATA ? self::NO_SIGNATURE : self::NOT_CONFIRMABLE]);
        }
        $user = $request->user();
        if (! $user instanceof User) {
            abort(401);
        }
        // erst nach der Anzeige begonnene digitale Unterschrift nicht still zurückziehen (Auflage 1941)
        if ($this->maySeeSignature($request, $row) && $this->signatureRunning($row) && ! $request->boolean('withdraw')) {
            throw ValidationException::withMessages(['code' => self::SIGNATURE_STARTED]);
        }
        $status = $row->document === DocumentCodes::SPECIAL_NEEDS
            ? $paper->confirm($student, $user, 'code', $row)
            : $paper->confirmDocument($student, $user, $row->document, 'code', $row);
        // erledigt: Die Seite ist bereit für das nächste Blatt
        $request->session()->forget([self::SESSION, self::SESSION_CONFIRM]);

        return redirect()->route('verwaltung.zuteilung.eingang', ['reiter' => 'papier'])->with('status', $status);
    }

    /**
     * Code suchen und prüfen; protokolliert das Ergebnis (ohne Code). Unbekannt oder älterer Stand: Meldung unter
     * «code» (beim älteren Stand mit Vorschau des Kindes, damit das aktuelle Blatt gedruckt werden kann).
     */
    private function lookup(Request $request): DocumentCode
    {
        $request->validate(['code' => ['required', 'string', 'max:64']], ['code.required' => 'Bitte den Dokumentcode eingeben.']);
        $row = DocumentCodes::find((string) $request->input('code'));
        if ($row === null) {
            SecurityLog::record('paper_codes.lookup', Organization::id(), ['step' => 'check', 'result' => 'unknown']);
            throw ValidationException::withMessages(['code' => self::UNKNOWN]);
        }
        // ZE2 verrät eine Nichteinigung: Vorschau und Stand nur mit read_sensitive (Auflagen 600, 604)
        if (! $this->mayReadDocument($request, $row)) {
            SecurityLog::record('paper_codes.lookup', Organization::id(), ['step' => 'check', 'result' => 'no_right']);
            throw ValidationException::withMessages(['code' => self::NO_RIGHT]);
        }
        $current = $this->isCurrent($row);
        $this->log('check', $row, $current);
        if (! $current) {
            $request->session()->flash(self::SESSION, $row->id);
            throw ValidationException::withMessages(['code' => self::STALE]);
        }

        return $row;
    }

    /** Sicherheitsprotokoll ohne Code (Auflage 616): Schritt, Ergebnis, IDs. */
    private function log(string $step, DocumentCode $row, bool $current): void
    {
        SecurityLog::record('paper_codes.lookup', Organization::id(), [
            'step' => $step,
            'result' => $current ? 'current' : 'stale',
            'student_id' => $row->transition_student_id,
            'round_id' => $row->student->transition_round_id,
            'document' => $row->document,
        ]);
    }

    /** Stand des Codes = heutiger Stand des Dokuments? */
    private function isCurrent(DocumentCode $row): bool
    {
        return $this->state->isCurrent($row);
    }

    /** «Papier liegt vor» möglich? (PaperCodeState::confirmable) */
    private function confirmable(DocumentCode $row): bool
    {
        return PaperCodeState::confirmable($row);
    }

    /** ZE2 verrät eine Nichteinigung: nur mit read_sensitive (Auflagen 600, 604, 1948) */
    private function mayReadDocument(Request $request, DocumentCode $row): bool
    {
        return $row->document !== DocumentCodes::SECOND_DECISION || (($user = $request->user()) instanceof User && HouseScope::granted($user, $row->student, 'placement_decisions.read_sensitive'));
    }

    /** Stand der digitalen Unterschrift der Rückseite nur mit dem Recht für die Rückseite (Auflagen 632, 1948) */
    private function maySeeSignature(Request $request, DocumentCode $row): bool
    {
        $user = $request->user();

        return $row->document !== DocumentCodes::SPECIAL_NEEDS
            || ($user instanceof User && HouseScope::has($user, $row->student, 'transition_students.read_special_needs') && HandoverConsent::allows($row->student));
    }

    private function signatureRunning(DocumentCode $row): bool
    {
        $kind = PaperConfirmation::kindFor($row->student, $row->document);

        return $kind !== null && SignatureRequest::query()->where('transition_student_id', $row->transition_student_id)
            ->where('document_kind', $kind)->whereIn('status', SignatureRequest::WITHDRAWABLE)->exists();
    }

    /**
     * Vorschau ohne Inhalte des Dokuments: Kind (Name, Klasse, Schule), Dokument, Stand.
     *
     * @return array<string, mixed>
     */
    private function describe(Request $request, DocumentCode $row): array
    {
        /** @var TransitionStudent $student */
        $student = $row->student;
        $current = $this->isCurrent($row);
        $confirmable = $current && $this->confirmable($row);
        $confirmed = PaperConfirmation::confirmed($row);
        $visible = $this->maySeeSignature($request, $row);

        return [
            'student' => [
                'id' => $student->id,
                'name' => trim($student->given_name.' '.$student->family_name),
                'class' => $student->transitionClass?->name,
                'school' => $student->schoolName(),
                'round' => $student->round->name,
            ],
            'document' => $row->document,
            'document_label' => DocumentCodes::LABELS[$row->document] ?? $row->document,
            'printed_on' => $row->created_at?->toDateString(),
            'current' => $current,
            'state' => match (true) {
                ! $confirmable => IntakeState::Invalid,
                $confirmed => IntakeState::Existing,
                default => IntakeState::Recognized,
            },
            // «Papier liegt vor» zieht eine laufende digitale Unterschrift zurück
            'signature_running' => $confirmable && ! $confirmed && $visible && $this->signatureRunning($row),
            'signature_hidden' => $confirmable && ! $confirmed && ! $visible,
            'check' => $request->session()->get(self::SESSION_CONFIRM.'.row') === $row->id ? $request->session()->get(self::SESSION_CONFIRM.'.check') : null,
            'note' => $current && ! $confirmable ? ($row->document === DocumentCodes::PERSONAL_DATA ? self::NO_SIGNATURE : self::NOT_CONFIRMABLE)
                : ($confirmable && ! $confirmed && $row->document === DocumentCodes::PERSONAL_DATA ? self::PERSONAL_DATA : null),
        ];
    }
}
