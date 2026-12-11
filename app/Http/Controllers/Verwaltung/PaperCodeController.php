<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Models\DocumentCode;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Signature\PaperConfirmation;
use App\Support\Organization;
use App\Transition\Form\DocumentCodes;
use App\Transition\Form\FormPdf;
use App\Transition\SchoolModel;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Zuteilung › Papier zuordnen (#199, Paket Z5 aus #189, Entscheid D3, Auflagen 614–618): Ein von Hand unterschriebenes
 * Blatt wird über den Dokumentcode unten auf dem Blatt (Eingabe oder Scanner) dem richtigen Kind und Stand zugeordnet.
 *
 * - Recht signature_requests.write, Rate-Limit «paper-code» (Auflage 615); der Code ist kein Zugang, nur ein Verweis.
 * - Eingabe tolerant (DocumentCode::normalize); falsches Format und unbekannter Code ergeben dieselbe Meldung (kein
 *   Hinweis auf die Existenz eines Codes).
 * - Vorschau: Kind (Name, Klasse), Dokument, Stand (gedruckt am, aktuell bzw. älter). Ein älterer Stand wird mit eigenem
 *   Hinweis abgelehnt (Auflage 615).
 * - «Papier liegt vor» gibt es heute nur für die Rückseite (#16, PaperConfirmation); für Formular, ZE1 und ZE2 zeigt die
 *   Seite die Zuordnung ohne Bestätigung (offener Punkt, KONZEPT-UEBERTRITT «Umsetzungsnotizen Papier zuordnen»).
 * - Sicherheitsprotokoll paper_codes.lookup mit Ergebnis und IDs, nie mit dem Code (Auflage 616). Kein Scan-Upload
 *   (Auflage 618).
 * - Das Ergebnis der Prüfung steht nur als ID der Code-Zeile in der Sitzung, der Code nie in einer Adresse. Bestätigt
 *   wird der zuletzt geprüfte Code dieser Sitzung (ohne erneute Eingabe), nach erneuter Prüfung des Stands.
 */
class PaperCodeController extends Controller
{
    public const UNKNOWN = 'Diesen Code gibt es nicht. Bitte prüfen Sie die Eingabe.';

    public const STALE = 'Dieser Code gehört zu einem älteren Stand. Bitte das aktuelle Blatt drucken und unterschreiben lassen.';

    public const NO_RIGHT = 'Für dieses Dokument fehlt Ihnen das Recht. Bitte das Blatt der Schulleitung geben.';

    public const NOT_CONFIRMABLE = 'Für dieses Dokument gibt es keine Bestätigung «Papier liegt vor». Bitte das Blatt zu den Unterlagen des Kindes legen.';

    private const SESSION = 'zuteilung_papier_ergebnis';

    /** zuletzt geprüfter aktueller Code der Sitzung (ID der Code-Zeile) für «Papier liegt vor» */
    private const SESSION_CONFIRM = 'zuteilung_papier_bestaetigen';

    public function __construct(private readonly FormPdf $pdf) {}

    public function show(Request $request): Response
    {
        $result = null;
        $id = $request->session()->get(self::SESSION);
        if (is_string($id)) {
            $row = DocumentCode::query()->with('student.transitionClass.school', 'student.round', 'student.form')->find($id);
            if ($row !== null) {
                $result = $this->describe($row);
            }
        }

        return Inertia::render('verwaltung/zuteilung/papier', ['result' => $result]);
    }

    /** Code prüfen und die Zuordnung zeigen (ohne etwas zu ändern). */
    public function check(Request $request): RedirectResponse
    {
        $request->session()->forget(self::SESSION_CONFIRM);
        $row = $this->lookup($request);
        $request->session()->flash(self::SESSION, $row->id);
        $request->session()->put(self::SESSION_CONFIRM, $row->id);

        return redirect()->route('verwaltung.zuteilung.papier');
    }

    /** «Papier liegt vor» über den Code bestätigen (nur Rückseite, nur aktueller Stand). */
    public function confirm(Request $request, PaperConfirmation $paper): RedirectResponse
    {
        $id = $request->session()->get(self::SESSION_CONFIRM);
        $row = is_string($id) ? DocumentCode::query()->find($id) : null;
        if ($row === null) {
            throw ValidationException::withMessages(['code' => 'Bitte zuerst den Dokumentcode prüfen.']);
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
            throw ValidationException::withMessages(['code' => self::NOT_CONFIRMABLE]);
        }
        $user = $request->user();
        if (! $user instanceof User) {
            abort(401);
        }
        $status = $paper->confirm($student, $user, 'code');
        $request->session()->forget(self::SESSION_CONFIRM);

        return redirect()->route('verwaltung.zuteilung.papier')->with('status', $status);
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
        if ($row->document === DocumentCodes::SECOND_DECISION && ! ($request->user()?->can('placement_decisions.read_sensitive') ?? false)) {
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
        $student = $row->student;
        if ($student->not_entering_at !== null) {
            return false;
        }

        return hash_equals($row->state_hash, DocumentCodes::stateHash($this->pdf->documentValues($student, $row->document), $row->document));
    }

    /** «Papier liegt vor» gibt es nur für die Rückseite (#16), und nur wenn die Einschulung sie verwendet. */
    private function confirmable(DocumentCode $row): bool
    {
        return $row->document === DocumentCodes::SPECIAL_NEEDS && SchoolModel::specialNeedsPageFor($row->student);
    }

    /**
     * Vorschau ohne Inhalte des Dokuments: Kind (Name, Klasse, Schule), Dokument, Stand.
     *
     * @return array<string, mixed>
     */
    private function describe(DocumentCode $row): array
    {
        /** @var TransitionStudent $student */
        $student = $row->student;
        $current = $this->isCurrent($row);
        $confirmable = $current && $this->confirmable($row);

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
            'confirmable' => $confirmable,
            'paper_confirmed' => $row->document === DocumentCodes::SPECIAL_NEEDS && $student->form?->paper_signature_confirmed_at !== null,
            'note' => $current && ! $confirmable ? self::NOT_CONFIRMABLE : null,
        ];
    }
}
