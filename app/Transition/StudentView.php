<?php

namespace App\Transition;

use App\Access\AccountRights;
use App\Access\HouseScope;
use App\Models\TransitionGuardian;
use App\Models\TransitionMeasure;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Signature\SignatureWorkflow;
use App\Transition\Parents\ImageConsent;

/**
 * Angaben eines Kindes für die Verwaltung Sek nach Kategorie (Datenschutz-Auflagen 33 ff.): K1 Grunddaten immer
 * (transition_rounds.read), K2 erweiterte Personalien und Eltern nur mit transition_students.read_personal, davon Erstsprache
 * nur mit student_languages.read_protected und Nationalität nur mit student_origins.read_protected (RS7), K3 AHV-Nummer nur mit transition_students.read_ahv_sensitive, K4 Rückseite nur mit transition_students.read_special_needs und
 * erst nach Abschluss durch die Klassenlehrperson und digital abgelegter bzw. auf Papier bestätigter Elternunterschrift (Auflage 37, #16). K3- und
 * K4-Zugriffe kommen ins Leseprotokoll. Einzige Stelle, an der die Verwaltung diese Felder liest.
 */
final class StudentView
{
    /** @return array<string, mixed> */
    public static function forUser(User $user, TransitionStudent $student, string $context = 'detail'): array
    {
        $view = [
            'id' => $student->id,
            'family_name' => $student->family_name,
            'given_name' => $student->given_name,
            'born_on' => $student->born_on->toDateString(),
            'class' => $student->className(),
        ];

        if (HouseScope::granted($user, $student, 'transition_students.read_personal')) {
            $view['personal'] = [
                'street_address' => $student->street_address,
                'postal_code' => $student->postal_code,
                'locality' => $student->locality,
                'phone' => $student->phone,
                'reviewed_at' => $student->personal_data_reviewed_at?->toIso8601String(),
                // Bildverwendung (#878): geltendes Ergebnis, ohne wer was geantwortet hat
                'image_consent' => ImageConsent::summary($student),
                'guardians' => $student->guardians()->get()->map(fn (TransitionGuardian $g): array => [
                    'position' => $g->position,
                    'authority' => $g->authority->value,
                    'relationship' => $g->relationship_type->label(),
                    'last_name' => $g->last_name,
                    'first_name' => $g->first_name,
                    'email' => $g->email,
                    'mobile_phone' => $g->mobile_phone,
                    // Vermerk «keine Zustellung» (#327, U70), ohne Grund
                    'no_delivery' => $g->no_delivery_at !== null,
                    // Haken der Schulverwaltung Primar (#874)
                    'address_released' => $g->address_released_at !== null,
                ])->values()->all(),
            ];
        }

        // erhöhter Schutz (#322): ohne Angaben kein Zugriff, also auch kein Eintrag
        foreach (['student_languages.read_protected' => 'first_language_code', 'student_origins.read_protected' => 'nationality_code'] as $ability => $field) {
            if (HouseScope::has($user, $student, $ability) && ($student->{$field} === null || AccountRights::grantedFor($user, $ability, [$student->id]))) {
                $view[$field] = $student->{$field};
            }
        }

        if ($student->social_security_number !== null && HouseScope::granted($user, $student, 'transition_students.read_ahv_sensitive')) {
            $view['social_security_number'] = $student->social_security_number;
            ReadLog::socialSecurityNumbers($context, [$student->id], $student->transition_round_id);
        }

        // ohne Rückseite K4 in der Einschulung (#124, M6, Entscheid B, Auflage 338) bzw. ohne «erforderlich» (Z7, #202):
        // Schlüssel fehlt ganz
        if (SchoolModel::specialNeedsRequiredFor($student) && HouseScope::granted($user, $student, 'transition_students.read_special_needs')) {
            $form = $student->form;
            // sichtbar nach digitaler Unterschrift (abgelegt) oder bestätigtem Papier (#16, Auflage 37)
            if ($form !== null && $form->submitted_at !== null && $form->special_needs_completed_at !== null && SignatureWorkflow::specialNeedsSigned($student)) {
                $view['special_needs'] = [
                    'measures' => $student->measures()->get()->map(fn (TransitionMeasure $m): array => [
                        'type' => MeasureType::tryFrom($m->measure_type)?->label() ?? $m->measure_type,
                        'detail' => $m->detail,
                        'started_in' => $m->started_in,
                        'provider_name' => $m->provider_name,
                        'recommendation' => $m->recommendation !== null ? Recommendation::tryFrom($m->recommendation)?->label() : null,
                    ])->values()->all(),
                    'disadvantage_compensation' => $form->disadvantage_compensation,
                    'disadvantage_compensation_note' => $form->disadvantage_compensation_note,
                    'special_attention' => $form->special_attention,
                    'special_attention_note' => $form->special_attention_note,
                    'records_access' => $form->records_access_status !== null ? RecordsAccessStatus::tryFrom($form->records_access_status)?->label() : null,
                ];
                ReadLog::specialNeeds($context, [$student->id], $student->transition_round_id);
            } else {
                $view['special_needs'] = null;   // noch nicht abgeschlossen bzw. Unterschrift nicht bestätigt
            }
        }

        return $view;
    }
}
