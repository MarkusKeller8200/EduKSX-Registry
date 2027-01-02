<?php

namespace App\Escola;

use App\Models\SignatureRequest;
use App\Models\SignedDocument;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Transition\Handover\HandoverConsent;
use Illuminate\Database\Eloquent\Collection;

/**
 * Stand der Übertragung ins Escola-Dossier je Einschulung (#116): nur Zahlen, ohne Namen. Schnittstelle für den
 * Sammellauf und den späteren Schritt im Assistenten (#110); Stand je Kind über state().
 *
 * - transferred: alle signierten Dokumente übertragen; partial: ein Teil übertragen, ein Teil offen;
 * - pending: bereit (bestätigte Zuordnung, offene Dokumente, noch nichts übertragen);
 * - withoutLink: offene Dokumente ohne bestätigte Zuordnung; withoutDocuments: noch kein signiertes Dokument;
 * - notEntering: «nicht eintretend» (#67), zählt nicht zu total.
 */
final readonly class EscolaRoundProgress
{
    public const STATE_READY = 'ready';

    public const STATE_PARTIAL = 'partial';

    public const STATE_WITHOUT_LINK = 'without_link';

    public const STATE_WITHOUT_DOCUMENTS = 'without_documents';

    public const STATE_TRANSFERRED = 'transferred';

    public const STATE_NOT_ENTERING = 'not_entering';

    public function __construct(
        public int $total,
        public int $transferred,
        public int $partial,
        public int $withoutLink,
        public int $pending,
        public int $withoutDocuments,
        public int $notEntering,
    ) {}

    public static function forRound(TransitionRound $round): self
    {
        $counts = array_fill_keys([
            self::STATE_READY, self::STATE_PARTIAL, self::STATE_WITHOUT_LINK, self::STATE_WITHOUT_DOCUMENTS,
            self::STATE_TRANSFERRED, self::STATE_NOT_ENTERING,
        ], 0);
        foreach (self::students($round) as $student) {
            $counts[self::state($student)]++;
        }

        return new self(
            total: $counts[self::STATE_READY] + $counts[self::STATE_PARTIAL] + $counts[self::STATE_WITHOUT_LINK]
                + $counts[self::STATE_WITHOUT_DOCUMENTS] + $counts[self::STATE_TRANSFERRED],
            transferred: $counts[self::STATE_TRANSFERRED],
            partial: $counts[self::STATE_PARTIAL],
            withoutLink: $counts[self::STATE_WITHOUT_LINK],
            pending: $counts[self::STATE_READY],
            withoutDocuments: $counts[self::STATE_WITHOUT_DOCUMENTS],
            notEntering: $counts[self::STATE_NOT_ENTERING],
        );
    }

    /**
     * Kinder der Einschulung (auch ohne Klasse) mit Klasse und abgelegten signierten Dokumenten (ohne Inhalt).
     *
     * @return Collection<int, TransitionStudent>
     */
    public static function students(TransitionRound $round): Collection
    {
        return TransitionStudent::query()
            // Einschulung direkt am Kind, auch ohne Klasse (#159 Teil B)
            ->where('transition_round_id', $round->id)
            // neueste Anfrage je Art zuerst (state() nimmt je Art die erste)
            ->with(['transitionClass', 'form', 'guardians', 'signatureRequests' => fn ($q) => $q->where('status', 'stored')
                ->orderByDesc('created_at')->orderByDesc('id')
                ->with(['signedDocument' => fn ($d) => $d->withoutContent()])])
            ->get();
    }

    /** Stand eines Kindes; Voraussetzung: signatureRequests (stored) mit signedDocument geladen, wie students(). */
    public static function state(TransitionStudent $student): string
    {
        if ($student->not_entering_at !== null) {
            return self::STATE_NOT_ENTERING;
        }
        /** @var array<string, SignedDocument> $documents neuestes abgelegtes Dokument je Art */
        $documents = [];
        foreach ($student->signatureRequests as $request) {
            /** @var SignatureRequest $request */
            $document = $request->signedDocument;
            if ($request->status === 'stored' && $document !== null && ! isset($documents[$request->document_kind])
                && ($request->document_kind !== SignatureRequest::KIND_SPECIAL_NEEDS || HandoverConsent::allows($student))) {
                $documents[$request->document_kind] = $document;
            }
        }
        if ($documents === []) {
            return self::STATE_WITHOUT_DOCUMENTS;
        }
        $transferred = count(array_filter($documents, fn (SignedDocument $d): bool => $d->transferred_at !== null));
        if ($transferred === count($documents)) {
            return self::STATE_TRANSFERRED;
        }
        if ($student->escola_student_id === null || $student->escola_link_confirmed_at === null) {
            return self::STATE_WITHOUT_LINK;
        }

        return $transferred > 0 ? self::STATE_PARTIAL : self::STATE_READY;
    }

    /** z. B. «12 von 40 übertragen» */
    public function label(): string
    {
        return $this->transferred.' von '.$this->total.' übertragen';
    }

    public function isComplete(): bool
    {
        return $this->total > 0 && $this->transferred === $this->total;
    }

    /**
     * Für die Oberfläche: «teilweise übertragen» steckt in `ready` und steht nie einzeln, es verriete eine offene Beilage
     * «Fördermassnahmen» (Auflagen 632, 2580).
     *
     * @return array{total: int, transferred: int, ready: int, without_link: int, without_documents: int, not_entering: int, label: string, complete: bool}
     */
    public function toArray(): array
    {
        return [
            'total' => $this->total,
            'transferred' => $this->transferred,
            'ready' => $this->pending + $this->partial,
            'without_link' => $this->withoutLink,
            'without_documents' => $this->withoutDocuments,
            'not_entering' => $this->notEntering,
            'label' => $this->label(),
            'complete' => $this->isComplete(),
        ];
    }
}
