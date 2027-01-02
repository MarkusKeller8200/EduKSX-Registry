<?php

namespace Tests\Concerns;

use App\Models\TransitionClass;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Transition\ClassStatus;
use App\Transition\GuardianAuthority;
use App\Transition\Handover\HandoverConsent;

/** Erfundene Einwilligung beim Übertritt (#1081): Klasse und Formular abgeschlossen, Eltern informiert, Ja einer erziehungsberechtigten Person. */
trait GivesHandoverConsent
{
    protected function giveHandoverConsent(TransitionStudent $student): void
    {
        $form = TransitionForm::query()->firstOrCreate(['transition_student_id' => $student->id]);
        TransitionForm::query()->whereKey($form->id)->whereNull('submitted_at')->toBase()->update(['submitted_at' => now()]);
        TransitionClass::query()->whereKey($student->transition_class_id)->toBase()->update(['status' => ClassStatus::Submitted->value]);
        TransitionStudent::query()->whereKey($student->id)->toBase()->update(['handover_informed_at' => now()]);
        $parents = TransitionGuardian::query()->where('transition_student_id', $student->id)->where('authority', GuardianAuthority::Parental->value);
        if (! $parents->exists()) {
            TransitionGuardian::factory()->create(['transition_student_id' => $student->id]);
        }
        $parents->toBase()->update(['handover_consent' => true, 'handover_answered_at' => now(), 'handover_text' => HandoverConsent::TEXT]);
        foreach (['form', 'guardians', 'transitionClass'] as $relation) {
            $student->unsetRelation($relation);
        }
        $student->refresh();
    }
}
