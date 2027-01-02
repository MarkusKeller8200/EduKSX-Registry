<?php

namespace App\Transition;

use App\Access\AccountRights;
use App\Access\HouseScope;
use App\Models\TransitionGuardian;
use App\Models\TransitionMeasure;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Signature\SignatureWorkflow;
use App\Support\Organization;
use App\Transition\Form\DocumentCodes;
use App\Transition\Handover\HandoverConsent;
use App\Transition\Parents\ImageConsent;
use App\Transition\SpecialNeeds\SpecialNeedsVersions;
use EduKSX\Core\Security\SecurityLog;

/**
 * Angaben eines Kindes für die Verwaltung Sek nach Kategorie (Datenschutz-Auflagen 33 ff.): K1 Grunddaten immer
 * (transition_rounds.read), K2 erweiterte Personalien und Eltern nur mit transition_students.read_personal, davon Erstsprache
 * nur mit student_languages.read_protected und Nationalität nur mit student_origins.read_protected (RS7), K3 AHV-Nummer nur mit transition_students.read_ahv_sensitive, K4 Rückseite nur mit transition_students.read_special_needs und
 * erst nach Abschluss durch die Klassenlehrperson und digital abgelegter bzw. auf Papier bestätigter Elternunterschrift (Auflage 37, #16). K3- und
 * K4-Zugriffe kommen ins Leseprotokoll. Einzige Stelle, an der die Verwaltung diese Felder liest.
 */
final class StudentView
{
    /**
     * «Kontaktangaben geschützt» (#841) gilt auch im Dossier (#999, Auflage 2520): Adresse, Telefon und E-Mail sieht dann nur, wer
     * den Schutz auch setzen darf und den Schriftverkehr führt (`transition_rounds.write`: Schulverwaltung und Administration).
     */
    public static function contactsHidden(User $user, TransitionStudent $student): bool
    {
        return $student->contact_protected_at !== null && ! HouseScope::has($user, $student, 'transition_rounds.write');
    }

    /**
     * Ausgabe mit Kontaktangaben ablehnen und festhalten (#1012, Auflage 2523): im Protokoll nur Kind-ID und Art der Ausgabe.
     *
     * @param  string  $output  fester Name der Ausgabe
     * @param  string  $issuer  wer sie stattdessen erstellt, als ganzer Satz
     */
    public static function denyHiddenContacts(User $user, TransitionStudent $student, string $output, string $issuer): void
    {
        if (self::contactsHidden($user, $student)) {
            self::refuse($student, $output, $issuer);
        }
    }

    /** Wie {@see denyHiddenContacts()} für ein gespeichertes Blatt. */
    public static function denyHiddenSheet(User $user, TransitionStudent $student, string $document): void
    {
        if (self::sheetHidden($user, $student, $document)) {
            self::refuse($student, 'sheet', 'Das Blatt öffnet die Schulverwaltung.');
        }
    }

    private static function refuse(TransitionStudent $student, string $output, string $issuer): never
    {
        SecurityLog::record('protected_contacts.refused', Organization::id(), ['student_id' => $student->id, 'output' => $output]);
        abort(403, 'Die Kontaktangaben sind geschützt. '.$issuer);
    }

    /** Gespeichertes Blatt mit Kontaktangaben (Auflage 2521). Auf der Beilage «Fördermassnahmen» stehen keine. */
    public static function sheetHidden(User $user, TransitionStudent $student, string $document): bool
    {
        return $document !== DocumentCodes::SPECIAL_NEEDS && self::contactsHidden($user, $student);
    }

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
            $hidden = self::contactsHidden($user, $student);
            $view['personal'] = [
                // geschützte Kontaktangaben (#999, Auflage 2520): nie leer ausliefern, ohne es zu sagen
                'contacts_hidden' => $hidden,
                'street_address' => $hidden ? null : $student->street_address,
                'postal_code' => $hidden ? null : $student->postal_code,
                'locality' => $hidden ? null : $student->locality,
                'phone' => $hidden ? null : $student->phone,
                'reviewed_at' => $student->personal_data_reviewed_at?->toIso8601String(),
                // Bildverwendung (#878): geltendes Ergebnis, ohne wer was geantwortet hat
                'image_consent' => ImageConsent::summary($student),
                // Einwilligung zu weiteren Angaben (#1081): wer was geantwortet hat, sieht nur, wer es erfasst
                'handover' => HouseScope::has($user, $student, 'transition_rounds.write') ? HandoverConsent::props($student) : null,
                'guardians' => $student->guardians()->get()->map(fn (TransitionGuardian $g): array => [
                    'position' => $g->position,
                    'authority' => $g->authority->value,
                    'relationship' => $g->relationship_type->label(),
                    'last_name' => $g->last_name,
                    'first_name' => $g->first_name,
                    'email' => $hidden ? null : $g->email,
                    'mobile_phone' => $hidden ? null : $g->mobile_phone,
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

        if ($student->social_security_number !== null && SocialSecurityNumbers::enabled() && HouseScope::granted($user, $student, 'transition_students.read_ahv_sensitive')) {
            $view['social_security_number'] = $student->social_security_number;
            ReadLog::socialSecurityNumbers($context, [$student->id], $student->transition_round_id);
        }

        // weitere Angaben nur mit Einwilligung (#1081, UT13): gleicher Hinweis bei allen Kindern ohne Ja
        if (HouseScope::has($user, $student, 'transition_students.read_special_needs') && ! HandoverConsent::allows($student)) {
            $view['handover_hint'] = HandoverConsent::HINT;
        }

        // ohne Rückseite K4 in der Einschulung (#124, M6, Entscheid B, Auflage 338) bzw. ohne «erforderlich» (Z7, #202):
        // Schlüssel fehlt ganz
        if (HandoverConsent::specialNeeds($student) && HouseScope::granted($user, $student, 'transition_students.read_special_needs')) {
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
                    // verschiedene Angaben mehrerer Lehrpersonen (#1044): beide Werte mit Herkunft, keiner gilt
                    'conflicts' => SpecialNeedsVersions::conflicts($student),
                ];
                ReadLog::specialNeeds($context, [$student->id], $student->transition_round_id);
            } else {
                $view['special_needs'] = null;   // noch nicht abgeschlossen bzw. Unterschrift nicht bestätigt
                // ohne Inhalt: woran es liegt, bevor das Blatt zur Unterschrift geht (#1044)
                $open = ['unfinished' => SpecialNeedsVersions::unfinished($student), 'conflict' => SpecialNeedsVersions::conflicts($student) !== []];
                $view['special_needs_open'] = $open;
                if ($open['unfinished'] !== [] || $open['conflict']) {
                    ReadLog::specialNeeds($context, [$student->id], $student->transition_round_id);
                }
            }
        }

        return $view;
    }
}
