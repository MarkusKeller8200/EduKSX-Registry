<?php

namespace App\Retention\Categories;

use App\Models\SignatureRequest;
use App\Models\SignedDocument;
use App\Models\TransitionForm;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Retention\Holds;
use App\Retention\RetentionCount;
use App\Retention\RetentionDates;
use App\Transition\Form\DocumentCodes;
use App\Transition\Process\TransitionDataEraser;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * K4 (Rückseite) spätestens am 31.10. 00:00 im Jahr des Sek-Beginns (U14 BESCHLOSSEN, Story 22-4): Spalten der
 * Rückseite und «erforderlich», Massnahmen, Dokumentcodes, Unterschriften vor Ort und Scans der Rückseite, Grund des
 * Wiederöffnens (Auflage 139), signiertes PDF der Rückseite und die Aufträge der Rückseite (Auflage 632, A8 Widerspruch
 * 4). Kein Rekurs-Halt (U14 geht vor, Auflage 902); trotzdem gelöscht wird getrennt gezählt (Auflage 918). Ein Auftrag,
 * dessen Dokument beim Signaturdienst noch liegt, bleibt bis dort gelöscht (Auflage 903); alles andere wird gelöscht.
 */
final class SpecialNeedsCategory extends StudentCategory
{
    private const FORM_COLUMNS = [...TransitionForm::SPECIAL_NEEDS_COLUMNS, 'paper_signature_confirmed_at', 'reopen_reason', 'reopen_reason_category'];

    public function key(): string
    {
        return 'special_needs';
    }

    protected function due(TransitionRound $round): CarbonImmutable
    {
        return RetentionDates::specialNeedsDue($round);
    }

    protected function candidates(Builder $query): Builder
    {
        return $query->where(function (Builder $q): void {
            $q->orWhereIn('id', DB::table('transition_forms')->select('transition_student_id')->where(function (QueryBuilder $f): void {
                $f->where('special_needs_required', true);
                foreach (self::FORM_COLUMNS as $column) {
                    $f->orWhereNotNull($column);
                }
            }))
                ->orWhereIn('id', DB::table('transition_measures')->select('transition_student_id'))
                ->orWhereIn('id', DB::table('transition_special_needs')->select('transition_student_id'))
                ->orWhereIn('id', DB::table('signature_requests')->select('transition_student_id')->where('document_kind', SignatureRequest::KIND_SPECIAL_NEEDS));
            foreach (['document_codes', 'onsite_signatures', 'paper_scans', 'signed_originals'] as $table) {
                $q->orWhereIn('id', DB::table($table)->select('transition_student_id')->where('document', DocumentCodes::SPECIAL_NEEDS));
            }
        });
    }

    /** Nur Aufträge, deren Dokument beim Dienst noch liegt, und sonst nichts mehr: zurückgestellt (Signaturdienst). */
    protected function hold(TransitionStudent $student, CarbonImmutable $asOf): ?string
    {
        return $this->erasable($student) ? null : (Holds::remotePending($student->id, SignatureRequest::KIND_SPECIAL_NEEDS) ? 'remote' : null);
    }

    protected function note(TransitionStudent $student, CarbonImmutable $asOf, RetentionCount $extra): void
    {
        if (Holds::appealPending($student->id, $asOf)) {
            $extra->specialNeedsDespiteAppeal++;
        }
        if (Holds::remotePending($student->id, SignatureRequest::KIND_SPECIAL_NEEDS)) {
            $extra->deferredRemote++;
        }
    }

    protected function erase(TransitionStudent $student, CarbonImmutable $asOf): void
    {
        $form = TransitionForm::query()->where('transition_student_id', $student->id)->first();
        TransitionDataEraser::forgetSpecialNeeds($student, $form);
        $form?->forceFill(['special_needs_required' => false, 'reopen_reason' => null, 'reopen_reason_category' => null])->save();
        $requests = SignatureRequest::query()->where('transition_student_id', $student->id)
            ->where('document_kind', SignatureRequest::KIND_SPECIAL_NEEDS)->get();
        foreach ($requests as $request) {
            // signiertes PDF der Rückseite immer (verschlüsselt, lokal)
            SignedDocument::query()->where('signature_request_id', $request->id)->delete();
            if ($request->provider_document_id === null || $request->remote_deleted_at !== null) {
                // Eloquent: Historie «deleted»; Unterzeichnende über den Fremdschlüssel (Auflage 198)
                $request->delete();
            }
        }
    }

    /** Gibt es ausser zurückgestellten Aufträgen noch Angaben der Rückseite? */
    private function erasable(TransitionStudent $student): bool
    {
        $id = $student->id;
        $form = DB::table('transition_forms')->where('transition_student_id', $id)->where(function (QueryBuilder $f): void {
            $f->where('special_needs_required', true);
            foreach (self::FORM_COLUMNS as $column) {
                $f->orWhereNotNull($column);
            }
        })->exists();
        if ($form || DB::table('transition_measures')->where('transition_student_id', $id)->exists() || DB::table('transition_special_needs')->where('transition_student_id', $id)->exists()) {
            return true;
        }
        foreach (['document_codes', 'onsite_signatures', 'paper_scans', 'signed_originals'] as $table) {
            if (DB::table($table)->where('transition_student_id', $id)->where('document', DocumentCodes::SPECIAL_NEEDS)->exists()) {
                return true;
            }
        }
        $requests = DB::table('signature_requests')->where('transition_student_id', $id)->where('document_kind', SignatureRequest::KIND_SPECIAL_NEEDS);

        return (clone $requests)->where(fn (QueryBuilder $r) => $r->whereNull('provider_document_id')->orWhereNotNull('remote_deleted_at'))->exists()
            || DB::table('signed_documents')->whereIn('signature_request_id', (clone $requests)->select('id'))->exists();
    }
}
