<?php

namespace App\Escola;

use App\Models\SignedDocument;
use App\Models\TransitionStudent;
use Illuminate\Http\Request;

/**
 * Vermerk «Probelauf gelungen» je Kind in der serverseitigen Sitzung (#17, Auflage 159; Sammellauf #116, Auflage 271):
 * nur Escola-ID, IDs der noch offenen Dokumente und Zeitpunkt. Übertragen ist nur mit frischem Vermerk erlaubt – gleiche
 * Escola-ID, gleiche offene Dokumente und höchstens so alt wie die Escola-Anmeldung dauert. Die Einzelseite und der
 * Sammellauf verwenden denselben Vermerk; EscolaSession::end() löscht alle Vermerke.
 */
final class DryRunMarker
{
    public function __construct(private readonly EscolaTransfers $transfers) {}

    public function put(Request $request, TransitionStudent $student): void
    {
        $request->session()->put(self::key($student), [
            'escola_student_id' => $student->escola_student_id,
            'documents' => $this->pendingDocumentIds($student),
            'at' => now()->getTimestamp(),
        ]);
    }

    /** Vermerk vorhanden (ohne Prüfung der Frische), z. B. für die Anzeige «Übertragen». */
    public function has(Request $request, TransitionStudent $student): bool
    {
        return is_array($request->session()->get(self::key($student)));
    }

    public function isFresh(Request $request, TransitionStudent $student): bool
    {
        $marker = $request->session()->get(self::key($student));

        return is_array($marker)
            && ($marker['escola_student_id'] ?? null) === $student->escola_student_id
            && ($marker['documents'] ?? null) === $this->pendingDocumentIds($student)
            && now()->getTimestamp() - (int) ($marker['at'] ?? 0) <= EscolaSession::minutes() * 60;
    }

    public function forget(Request $request, TransitionStudent $student): void
    {
        $request->session()->forget(self::key($student));
    }

    /** @return list<string> IDs der noch nicht übertragenen Dokumente */
    public function pendingDocumentIds(TransitionStudent $student): array
    {
        return array_values(array_map(
            fn (SignedDocument $d): string => $d->id,
            array_filter($this->transfers->documents($student), fn (SignedDocument $d): bool => $d->transferred_at === null),
        ));
    }

    private static function key(TransitionStudent $student): string
    {
        return EscolaTransfers::SESSION_DRY_RUNS.'.'.$student->id;
    }
}
