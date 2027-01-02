<?php

namespace App\Transition;

use App\Models\MunicipalityDelivery;
use App\Models\User;
use App\Support\Organization;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Leseprotokoll (DB B11, Datenschutz-Auflagen 14 und 47): jeder Lesezugriff auf Zuteilungsentscheide, AHV-Nummern (K3),
 * die Rückseite (K4) und die besonderen Angaben der Gemeindeliste (K5, #142) – Detail, Listen, PDF, Export – kommt ins
 * Sicherheitsprotokoll; nur IDs und Anzahl, nie Inhalte. Dazu die Namenslisten der Klasseneinteilung (#31, Auflage 529).
 */
final class ReadLog
{
    public const ACTION = 'placement_decisions.read';

    public const ACTION_SOCIAL_SECURITY_NUMBER = 'social_security_numbers.read';

    public const ACTION_SPECIAL_NEEDS = 'special_needs.read';

    /** Besondere Angaben der Gemeindeliste (K5, #159 Teil B) ausgegeben, z. B. in den Importdateien für CMI und Escola (#142, Auflage 781) */
    public const ACTION_SPECIAL_DETAILS = 'special_details.read';

    /** Blatt «Personaldaten» als PDF (#825, Auflage 2199) */
    public const ACTION_PERSONAL_DATA = 'personal_data.read';

    /** Lernende einer Schulgemeinde als Tabelle oder Excel-Datei (#1029, Auflage 2632) */
    public const ACTION_MUNICIPALITY_STUDENTS = 'student_lists.read';

    /** Gelieferter Stand in der Liste der Primarschulgemeinde (#1031, Auflage 2702), mit den IDs der Kinder */
    public const ACTION_DELIVERED_STUDENTS = 'delivery_lists.students_read';

    /** Namenslisten der Klasseneinteilung (#31, Auflage 529): wer welche Kinder mit Schulhaus und Klasse gesehen hat */
    public const ACTION_CLASS_ASSIGNMENTS = 'class_assignments.read';

    /** class_list: Klassenliste einer Sek-Klasse bzw. ihre Druckansicht (#31); subject_access: Auskunft nach § 20 IDG (#23, Auflage 934) */
    public const CONTEXTS = ['detail', 'list', 'pdf', 'export', 'class_list', 'subject_access'];

    /**
     * @param  array<int, mixed>  $studentIds
     * @return string event_id
     */
    public static function placementDecisions(string $context, array $studentIds, ?string $roundId = null): string
    {
        return self::record(self::ACTION, $context, $studentIds, $roundId);
    }

    /**
     * AHV-Nummer angezeigt oder ins PDF geschrieben (K3).
     *
     * @param  array<int, mixed>  $studentIds
     */
    public static function socialSecurityNumbers(string $context, array $studentIds, ?string $roundId = null, ?string $municipalityId = null): string
    {
        return self::record(self::ACTION_SOCIAL_SECURITY_NUMBER, $context, $studentIds, $roundId, ['municipality_id' => $municipalityId]);
    }

    /**
     * Rückseite «Sonderpädagogische Massnahmen» gelesen (K4).
     *
     * @param  array<int, mixed>  $studentIds
     */
    public static function specialNeeds(string $context, array $studentIds, ?string $roundId = null): string
    {
        return self::record(self::ACTION_SPECIAL_NEEDS, $context, $studentIds, $roundId);
    }

    /**
     * Kinder mit Schulhaus und Klasse der Sek angezeigt (#31: Einteilungsseite, Klassenliste, Druck; Auflage 529).
     *
     * @param  array<int, mixed>  $studentIds
     */
    public static function classAssignments(string $context, array $studentIds, ?string $roundId = null): string
    {
        return self::record(self::ACTION_CLASS_ASSIGNMENTS, $context, $studentIds, $roundId);
    }

    /**
     * Besondere Angaben der Gemeindeliste (K5) ausgegeben (#142, Auflage 781).
     *
     * @param  array<int, mixed>  $studentIds
     */
    public static function specialDetails(string $context, array $studentIds, ?string $roundId = null, ?string $municipalityId = null): string
    {
        return self::record(self::ACTION_SPECIAL_DETAILS, $context, $studentIds, $roundId, ['municipality_id' => $municipalityId]);
    }

    /**
     * Blatt «Personaldaten» ausgegeben (#825, Auflage 2199).
     *
     * @param  array<int, mixed>  $studentIds
     */
    public static function personalData(string $context, array $studentIds, ?string $roundId = null): string
    {
        return self::record(self::ACTION_PERSONAL_DATA, $context, $studentIds, $roundId);
    }

    /**
     * Tabelle der Lernenden einer Schulgemeinde (#1029, Auflage 2632), mit den Feldgruppen: Sprache und Herkunft stehen so auch im
     * bisherigen Rollenmodell im Protokoll.
     *
     * @param  array<int, mixed>  $studentIds
     * @param  list<string>  $groups
     */
    public static function municipalityStudents(string $context, array $studentIds, string $roundId, string $municipalityId, array $groups): string
    {
        return self::record(self::ACTION_MUNICIPALITY_STUDENTS, $context, $studentIds, $roundId, ['municipality_id' => $municipalityId, 'groups' => $groups]);
    }

    /**
     * Liste der Lernenden der eigenen Primarschulgemeinde: Die betroffenen Kinder müssen sich bestimmen lassen (RS12 f). Blöcke zu 100 mit
     * gemeinsamer Kennung, gemeinsam geschrieben oder gar nicht.
     *
     * @param  list<string>  $studentIds
     * @param  'list'|'export'  $context
     * @param  list<string>  $groups  dazu freigegebene Gruppen (DeliveryReviews::GROUPS), nie ein Hinweis auf geschützte Kontakte
     */
    public static function deliveredStudents(array $studentIds, MunicipalityDelivery $delivery, User $user, string $context = 'list', array $groups = ['personal']): void
    {
        $read = (string) Str::uuid7();
        $blocks = array_chunk($studentIds, 100) ?: [[]];
        DB::transaction(function () use ($studentIds, $delivery, $user, $read, $blocks, $context, $groups): void {
            foreach ($blocks as $index => $ids) {
                SecurityLog::record(self::ACTION_DELIVERED_STUDENTS, $delivery->organization_id, [
                    'read_id' => $read, 'block' => $index + 1, 'blocks' => count($blocks), 'count' => count($studentIds),
                    'delivery_id' => $delivery->id, 'municipality_id' => $delivery->sending_municipality_id, 'round_id' => $delivery->transition_round_id,
                    'context' => $context, 'groups' => $groups, 'student_ids' => $ids,
                ], actor: new Actor('user', $user->id));
            }
        });
    }

    /**
     * @param  array<int, mixed>  $studentIds
     * @param  array<string, mixed>  $more
     */
    private static function record(string $action, string $context, array $studentIds, ?string $roundId, array $more = []): string
    {
        if (! in_array($context, self::CONTEXTS, true)) {
            throw new \InvalidArgumentException("Unbekannter Zusammenhang «{$context}» (".implode(', ', self::CONTEXTS).').');
        }

        return SecurityLog::record($action, Organization::id(), array_filter([
            'context' => $context,
            'round_id' => $roundId,
            'count' => count($studentIds),
            // bei Einzelzugriffen die ID des Kindes, bei Listen nur die Anzahl
            'student_id' => count($studentIds) === 1 ? (string) array_values($studentIds)[0] : null,
        ] + $more, fn (mixed $value): bool => $value !== null));
    }
}
