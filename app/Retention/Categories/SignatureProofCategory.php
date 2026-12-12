<?php

namespace App\Retention\Categories;

use App\Models\SignatureRequest;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Retention\RetentionCategory;
use App\Retention\RetentionCount;
use App\Retention\RetentionDates;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Nachweis der digitalen Unterschrift (signature_requests mit Prüfsummen und Zeitpunkten, Unterzeichnende über den
 * Fremdschlüssel, Auflagen 155, 198, 911): Frist des signierten PDF (C + 6 Monate) + 12 Monate (A8). Nur Aufträge ohne
 * signiertes PDF, ohne laufende Unterschrift und nicht der Rückseite (die folgt K4, Widerspruch 4). Zurückgestellt,
 * solange das Dokument beim Signaturdienst liegt (903). Gezählt: Aufträge.
 */
final class SignatureProofCategory implements RetentionCategory
{
    public function key(): string
    {
        return 'signature_proof';
    }

    public function process(TransitionRound $round, CarbonImmutable $asOf, bool $apply): RetentionCount
    {
        $count = new RetentionCount;
        if ($asOf->lt(RetentionDates::signatureProofDue($round))) {
            return $count;
        }
        $requests = SignatureRequest::query()
            ->whereIn('transition_student_id', TransitionStudent::query()->where('transition_round_id', $round->id)->select('id'))
            ->where('document_kind', '!=', SignatureRequest::KIND_SPECIAL_NEEDS)
            ->whereNotIn('status', SignatureRequest::WITHDRAWABLE)
            ->whereDoesntHave('signedDocument')
            ->orderBy('id')->get(['id', 'provider_document_id', 'remote_deleted_at']);
        foreach ($requests as $request) {
            if ($request->provider_document_id !== null && $request->remote_deleted_at === null) {
                $count->deferredRemote++;

                continue;
            }
            if (! $apply) {
                $count->deleted++;

                continue;
            }
            try {
                $deleted = DB::transaction(function () use ($request): bool {
                    $fresh = SignatureRequest::query()->whereKey($request->id)->lockForUpdate()->first();
                    if ($fresh === null || in_array($fresh->status, SignatureRequest::WITHDRAWABLE, true)
                        || ($fresh->provider_document_id !== null && $fresh->remote_deleted_at === null)) {
                        return false;
                    }
                    $fresh->delete();

                    return true;
                });
                $count->deleted += $deleted ? 1 : 0;
            } catch (Throwable $e) {
                $count->failed++;
                $count->errors[class_basename($e)] = true;
            }
        }

        return $count;
    }
}
