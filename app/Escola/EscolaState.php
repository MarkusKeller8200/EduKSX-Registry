<?php

namespace App\Escola;

use App\Models\EscolaTransfer;
use App\Models\SignatureRequest;
use App\Models\SignedDocument;
use App\Models\TransitionStudent;
use App\Transition\Handover\HandoverConsent;
use Illuminate\Support\Collection;

/**
 * Stand der Übertragung je Kind für die Übersicht (#1001), nur aus den Dokumentarten, die die Person sehen darf: Ohne
 * Recht für die Beilage «Fördermassnahmen» ändert sie den Stand nicht und bleibt unerwähnt (Auflagen 632, 2580).
 */
final class EscolaState
{
    public const TRANSFERRED = 'transferred';

    public const PARTIAL = 'partial';

    public const FAILED = 'failed';

    public const WITHOUT_LINK = 'without_link';

    public const READY = 'ready';

    /**
     * Dokumente, deren letzte echte Übertragung gescheitert ist. Probeläufe zählen nicht, sie übertragen nichts.
     *
     * @param  Collection<int, string>  $documentIds
     * @return array<string, true> nach Dokument-ID
     */
    public static function failedDocuments(Collection $documentIds): array
    {
        $latest = [];
        foreach ($documentIds->chunk(500) as $ids) {
            $attempts = EscolaTransfer::query()->where('dry_run', false)->whereIn('signed_document_id', $ids->all())
                ->orderBy('performed_at')->orderBy('created_at')->get(['id', 'signed_document_id', 'status']);
            foreach ($attempts as $attempt) {
                $latest[(string) $attempt->signed_document_id] = $attempt->status;
            }
        }

        return array_fill_keys(array_keys($latest, 'failed', true), true);
    }

    /**
     * Neuestes abgelegtes Dokument je Art; Voraussetzung: signatureRequests (stored, neueste zuerst) mit signedDocument.
     *
     * @return Collection<string, SignedDocument>
     */
    public static function documents(TransitionStudent $student): Collection
    {
        $documents = [];
        foreach ($student->signatureRequests as $request) {
            /** @var SignatureRequest $request */
            $document = $request->signedDocument;
            if ($document !== null && ! isset($documents[$request->document_kind])
                && ($request->document_kind !== SignatureRequest::KIND_SPECIAL_NEEDS || HandoverConsent::allows($student))) {
                $documents[$request->document_kind] = $document;
            }
        }

        return new Collection($documents);
    }

    /**
     * @param  Collection<string, SignedDocument>  $documents
     * @param  array<string, true>  $failed
     */
    public static function of(TransitionStudent $student, Collection $documents, array $failed): string
    {
        $open = $documents->filter(fn (SignedDocument $d): bool => $d->transferred_at === null);

        return match (true) {
            $open->isEmpty() => self::TRANSFERRED,
            $open->contains(fn (SignedDocument $d): bool => isset($failed[$d->id])) => self::FAILED,
            $student->escola_student_id === null || $student->escola_link_confirmed_at === null => self::WITHOUT_LINK,
            $open->count() < $documents->count() => self::PARTIAL,
            default => self::READY,
        };
    }
}
