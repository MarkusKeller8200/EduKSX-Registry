<?php

namespace App\Transition\Handover;

use App\Models\PlacementDecision;
use App\Models\SecondTalkRequest;
use App\Models\SignatureRequest;
use App\Models\TransitionForm;
use App\Models\TransitionStudent;
use App\Models\TransitionStudentDetail;
use App\Retention\Holds;
use App\Retention\RestrictionHold;
use App\Signature\SignatureWorkflow;
use App\Transition\ClassStatus;
use App\Transition\Delivery\DeliveredState;
use App\Transition\Process\TransitionDataEraser;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Löscht die weiteren Angaben (#1081, UT13), sobald feststeht, dass sie nicht an die neue Schule gehen: bei einem Nein sofort, ohne Ja nach dem
 * Abschluss der Klasse im täglichen Lauf (Kategorie «handover»). Zuteilungsentscheide und Grunddaten bleiben.
 *
 * Läuft ein Rekurs oder ist die Bearbeitung eingeschränkt, bleiben die Angaben gesperrt und der tägliche Lauf löscht sie danach.
 */
final class HandoverErasure
{
    private const FORM_FLAGS = ['has_attachments', 'special_needs_required'];

    /** Nach einem Nein: sofort löschen, wenn nichts entgegensteht. */
    public static function afterRefusal(TransitionStudent $student): bool
    {
        return DB::transaction(function () use ($student): bool {
            $fresh = TransitionStudent::query()->whereKey($student->id)->lockForUpdate()->first();
            $now = CarbonImmutable::now();
            if ($fresh === null || ! self::due($fresh) || self::hold($fresh, $now) !== null) {
                return false;
            }
            self::erase($fresh);

            return true;
        }, 3);
    }

    /** Ist klar, dass die Angaben nicht weitergehen? */
    public static function due(TransitionStudent $student): bool
    {
        return match (HandoverConsent::state($student)) {
            HandoverConsent::NO => true,
            HandoverConsent::YES => false,
            default => $student->not_entering_at === null && self::completed($student),
        };
    }

    /** Kinder ohne Ja, deren Klasse abgeschlossen ist, und Kinder mit einem Nein; die genaue Prüfung macht {@see due()}.
     *
     * @param  Builder<TransitionStudent>  $query
     * @return Builder<TransitionStudent>
     */
    public static function candidates(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereNotNull('handover_refused_at')
            ->orWhereHas('guardians', fn (Builder $g) => $g->where('handover_consent', false))
            ->orWhereHas('transitionClass', fn (Builder $c) => $c->where('status', ClassStatus::Submitted->value))
            ->orWhere(fn (Builder $w) => $w->whereNull('transition_class_id')->whereHas('form', fn (Builder $f) => $f->whereNotNull('submitted_at'))));
    }

    public static function hold(TransitionStudent $student, CarbonInterface $asOf): ?string
    {
        return match (true) {
            RestrictionHold::pending(RestrictionHold::STUDENTS, $student->id, $asOf) => 'restricted',
            Holds::appealPending($student->id, CarbonImmutable::instance($asOf)) => 'appeal',
            default => null,
        };
    }

    /** Das gesperrte Kind, in einer Transaktion. Wiederholbar: Ohne Angaben bleibt alles, wie es ist. */
    public static function erase(TransitionStudent $student): void
    {
        $form = TransitionForm::query()->where('transition_student_id', $student->id)->lockForUpdate()->first();
        TransitionDataEraser::forgetSpecialNeeds($student, $form);
        $form?->forceFill(array_fill_keys(array_diff(HandoverFields::withConsent('transition_forms'), self::FORM_FLAGS), null)
            + array_fill_keys(self::FORM_FLAGS, false) + ['reopen_reason_category' => null])->save();
        foreach (PlacementDecision::query()->where('transition_student_id', $student->id)->get() as $decision) {
            $decision->forceFill(array_fill_keys(HandoverFields::withConsent('placement_decisions'), null))->save();
        }
        app(SignatureWorkflow::class)->recall($student, SignatureRequest::KIND_SPECIAL_NEEDS);
        $details = TransitionStudentDetail::query()->where('transition_student_id', $student->id)->lockForUpdate()->first();
        if ($details !== null) {
            $details->forceFill(array_fill_keys(HandoverFields::withConsent('transition_student_details'), null));
            foreach (['personal', 'schooling', 'special'] as $column) {
                $kept = array_filter((array) $details->{$column}, fn (string $key): bool => ! HandoverFields::needsConsent('transition_student_details.'.$column, $key), ARRAY_FILTER_USE_KEY);
                $details->setAttribute($column, $kept === [] ? null : $kept);
            }
            $details->save();
        }
        foreach (SecondTalkRequest::query()->where('transition_student_id', $student->id)->whereNotNull('message')->get() as $request) {
            $request->forceFill(['message' => null])->save();
        }
        DeliveredState::forgetFurther($student->id);
        HandoverConsent::erased($student);
    }

    private static function completed(TransitionStudent $student): bool
    {
        return $student->transition_class_id === null ? $student->form?->submitted_at !== null
            : $student->transitionClass?->status === ClassStatus::Submitted;
    }
}
