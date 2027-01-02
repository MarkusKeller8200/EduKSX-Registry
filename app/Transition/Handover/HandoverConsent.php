<?php

namespace App\Transition\Handover;

use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Support\Organization;
use App\Transition\ClassStatus;
use App\Transition\SchoolModel;
use App\Transition\SocialSecurityNumbers;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Data\DataChanges;
use EduKSX\Core\Data\DataClasses;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Dürfen weitere Angaben eines Kindes an die neue Schule (#1081, EduKSX-Architektur KONZEPT-IDENT UT13)? Einzige Stelle dafür; was «weitere
 * Angaben» sind, steht in HandoverFields.
 *
 * - Ohne Antwort ist alles Weitere gesperrt, ein Nein geht vor. Ein Ja zählt nur von einer erziehungs- und sorgeberechtigten Person und nur
 *   für die Fassung des Textes, der sie zugestimmt hat.
 * - Auch mit Ja erst nach dem Abschluss der Klasse und der Information der Eltern, und nie bei eingeschränkter Bearbeitung.
 * - Hinweise hängen nur vom Stand ab, nie davon, ob etwas erfasst ist.
 */
final class HandoverConsent
{
    /** Fassung des Einwilligungstexts; neue Kategorien in HandoverFields::WITH_CONSENT brauchen eine neue Fassung und damit ein neues Ja */
    public const TEXT = '2027-01';

    public const YES = 'yes';

    public const NO = 'no';

    public const OPEN = 'open';

    /** für alle Kinder ohne Ja derselbe Hinweis */
    public const HINT = 'Weitere Angaben: keine Einwilligung. Ob etwas erfasst ist, wird nicht angezeigt.';

    public static function state(TransitionStudent $student): string
    {
        if ($student->handover_refused_at !== null) {
            return self::NO;
        }
        $answers = [];
        foreach ($student->guardians as $guardian) {
            if ($guardian->handover_consent === false) {
                return self::NO;
            }
            $answers[] = $guardian->handover_consent === true && $guardian->handover_text === self::TEXT
                && $guardian->parental() && ($guardian->details['custody'] ?? null) !== 'no';
        }

        return in_array(true, $answers, true) ? self::YES : self::OPEN;
    }

    /** Sieht die neue Schule die weiteren Angaben? */
    public static function allows(TransitionStudent $student): bool
    {
        return $student->handover_informed_at !== null && $student->not_entering_at === null && self::state($student) === self::YES
            && $student->form?->submitted_at !== null && ($student->transition_class_id === null || $student->transitionClass?->status === ClassStatus::Submitted)
            && ! SocialSecurityNumbers::withheld($student);
    }

    /** Gibt es für die neue Schule die Beilage «Fördermassnahmen»? Auch ob sie erforderlich ist, verrät weitere Angaben. */
    public static function specialNeeds(TransitionStudent $student): bool
    {
        return self::allows($student) && SchoolModel::specialNeedsRequiredFor($student);
    }

    /** Lassen sich weitere Angaben noch erfassen? Nach einem Nein nicht mehr, auch nicht durch Import oder Lieferung. */
    public static function collects(TransitionStudent $student): bool
    {
        return $student->handover_erased_at === null && self::state($student) !== self::NO;
    }

    /**
     * Werte einer Tabelle für die neue Schule: Ohne Ja fehlen die weiteren Angaben, auch unbekannte.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public static function limit(TransitionStudent $student, string $table, array $values): array
    {
        return self::allows($student) ? $values
            : array_filter($values, fn (string $field): bool => ! HandoverFields::needsConsent($table, $field), ARRAY_FILTER_USE_KEY);
    }

    /**
     * Fehlende Angaben der Statistik für die neue Schule: Ob die Sonderschulung (ISR) erfasst ist, zeigt sie erst mit Ja.
     *
     * @param  list<string>  $missing
     * @return list<string>
     */
    public static function visibleMissing(TransitionStudent $student, array $missing): array
    {
        return self::allows($student) ? $missing : array_values(array_diff($missing, ['isr']));
    }

    /** Die Eltern wissen, was weitergeht. */
    public static function informed(TransitionStudent $student, ?Actor $actor = null): void
    {
        DB::transaction(function () use ($student, $actor): void {
            $fresh = self::lock($student);
            if ($fresh->handover_informed_at !== null) {
                return;
            }
            self::writeStudent($fresh, 'handover_informed_at');
            self::log('informed', $fresh, null, $actor);
        });
        $student->refresh();
    }

    /** Antwort einer Person ab dem unterschriebenen Blatt. Nach einem Nein braucht ein Ja von allen Nein-Sagenden eine neue Antwort. */
    public static function answer(TransitionGuardian $guardian, bool $consent, ?Actor $actor = null): void
    {
        DB::transaction(function () use ($guardian, $consent, $actor): void {
            $student = self::lock($guardian->student);
            $fresh = TransitionGuardian::query()->whereKey($guardian->id)->lockForUpdate()->firstOrFail();
            if ($consent && ! $fresh->parental()) {
                throw new LogicException('Nur Erziehungsberechtigte willigen ein.');
            }
            self::writeGuardian($fresh, $consent, now(), self::TEXT);
            self::log($consent ? 'consented' : 'refused', $student, $fresh->id, $actor);
        });
        $guardian->refresh();
    }

    /** Andere Person erfasst: Ein Ja galt nur für die bisherige, ein Nein bleibt bis zur neuen Antwort. Direkt in der Datenbank, das Modell kann veraltet sein. */
    public static function personChanged(TransitionGuardian $guardian): void
    {
        $query = TransitionGuardian::query()->whereKey($guardian->id)->toBase();
        (clone $query)->where('handover_consent', true)->update(['handover_consent' => null, 'handover_answered_at' => null, 'handover_text' => null]);
        (clone $query)->whereNotNull('handover_answered_at')->update(['handover_answered_at' => null, 'handover_text' => null]);
    }

    /** Vor dem Löschen einer Person: Ihr Nein darf nicht verschwinden und damit das Ja der anderen wirksam werden. */
    public static function personDeleted(TransitionGuardian $guardian): void
    {
        if (TransitionGuardian::query()->whereKey($guardian->id)->where('handover_consent', false)->exists()) {
            TransitionStudent::query()->whereKey($guardian->transition_student_id)->whereNull('handover_refused_at')->toBase()->update(['handover_refused_at' => now()]);
        }
    }

    private static function lock(TransitionStudent $student): TransitionStudent
    {
        return TransitionStudent::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();
    }

    /** Direkt geschrieben wie ImageConsent: Eine Antwort soll niemandem das Speichern der Personalien verwehren (lock_version). */
    private static function writeGuardian(TransitionGuardian $guardian, ?bool $consent, mixed $at, ?string $text): void
    {
        $new = ['handover_consent' => $consent, 'handover_answered_at' => $at, 'handover_text' => $text];
        $changes = array_map(fn (string $field): array => ['old' => $guardian->getAttribute($field), 'new' => $new[$field]], array_combine(array_keys($new), array_keys($new)));
        TransitionGuardian::query()->whereKey($guardian->id)->toBase()->update($new);
        DataChanges::write('transition_guardians', $guardian->id, 'updated', DataClasses::filterChanges('transition_guardians', $changes), $guardian->organization_id);
    }

    private static function writeStudent(TransitionStudent $student, string $field): void
    {
        $now = now();
        TransitionStudent::query()->whereKey($student->id)->toBase()->update([$field => $now]);
        DataChanges::write('transition_students', $student->id, 'updated', DataClasses::filterChanges('transition_students', [
            $field => ['old' => $student->getAttribute($field), 'new' => $now],
        ]), $student->organization_id);
    }

    /** Nachweis, wer wann wozu: Kennungen und Fassung, nie ob oder wie viel erfasst ist. */
    private static function log(string $event, TransitionStudent $student, ?string $guardianId, ?Actor $actor): void
    {
        SecurityLog::record('handover_consent.'.$event, Organization::id(), array_filter([
            'student_id' => $student->id, 'round_id' => $student->transition_round_id, 'guardian_id' => $guardianId, 'text' => self::TEXT,
        ]), null, $actor);
    }
}
