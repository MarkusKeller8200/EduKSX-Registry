<?php

namespace App\Retention\Categories;

use App\Models\SignatureRequest;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Retention\Holds;
use App\Retention\RestrictionHold;
use App\Retention\RetentionCategory;
use App\Retention\RetentionCount;
use App\Retention\RetentionDates;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Nachweis der digitalen Unterschrift (signature_requests mit Prüfsummen und Zeitpunkten, Unterzeichnende über den
 * Fremdschlüssel, Auflagen 155, 198, 911): C + 3 Monate wie die Daten des Kindes, mit Rekurs-Sperre. Nur Aufträge ohne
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
            ->orderBy('id')->get(['id', 'transition_student_id', 'provider_document_id', 'remote_deleted_at']);
        $appeal = Holds::appealHeld($round, $asOf);
        $due = RetentionDates::signatureProofDue($round);
        $restricted = RestrictionHold::held(RestrictionHold::STUDENTS, $asOf, $due);
        foreach ($requests as $request) {
            if (isset($restricted[$request->transition_student_id])) {
                $count->deferredRestricted++;

                continue;
            }
            if (isset($appeal[$request->transition_student_id])) {
                $count->deferredAppeal++;

                continue;
            }
            if ($request->provider_document_id !== null && $request->remote_deleted_at === null) {
                $count->deferredRemote++;

                continue;
            }
            if (! $apply) {
                $count->deleted++;

                continue;
            }
            try {
                $deleted = DB::transaction(function () use ($request, $asOf, $due): bool {
                    // Kind zuerst sperren wie StudentCategory: die Rekurs-Sperre gilt bis zum Löschen
                    TransitionStudent::query()->whereKey($request->transition_student_id)->lockForUpdate()->first();
                    $fresh = SignatureRequest::query()->whereKey($request->id)->lockForUpdate()->first();
                    if ($fresh === null || in_array($fresh->status, SignatureRequest::WITHDRAWABLE, true)
                        || ($fresh->provider_document_id !== null && $fresh->remote_deleted_at === null)
                        || Holds::appealPending($fresh->transition_student_id, $asOf)
                        || RestrictionHold::pending(RestrictionHold::STUDENTS, $fresh->transition_student_id, $asOf, $due)) {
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
