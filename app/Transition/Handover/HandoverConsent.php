<?php

namespace App\Transition\Handover;

use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Support\Organization;
use App\Transition\Bista;
use App\Transition\ClassStatus;
use App\Transition\RoundLock;
use App\Transition\SchoolModel;
use App\Transition\SocialSecurityNumbers;
use Closure;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Data\DataChanges;
use EduKSX\Core\Data\DataClasses;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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
                && self::decides($guardian);
        }

        return in_array(true, $answers, true) ? self::YES : self::OPEN;
    }

    /** Kann diese Person einwilligen: erziehungs- und sorgeberechtigt? */
    private static function decides(TransitionGuardian $guardian): bool
    {
        return $guardian->parental() && ($guardian->details['custody'] ?? null) !== 'no';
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

    /** Lassen sich weitere Angaben erfassen? Nach einem Nein und nach dem Löschen nicht, auch nicht durch Import oder Lieferung. */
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

    /** Ja oder Nein aus der Anfrage; die erfassende Person bestätigt, dass das Blatt unterschrieben vorliegt. */
    public static function validated(Request $request): bool
    {
        $data = $request->validate(['consent' => ['required', 'boolean'], 'signed' => ['accepted_if:consent,true,1']], [
            'consent.*' => 'Bitte Ja oder Nein wählen.',
            'signed.*' => 'Ein Ja gilt nur ab dem unterschriebenen Blatt. Bitte bestätigen, dass es vorliegt.',
        ]);

        return (bool) $data['consent'];
    }

    public static function message(TransitionStudent $student, bool $consent, bool $erased): string
    {
        return match (true) {
            $consent && self::state($student->refresh()) === self::NO => 'Ja gespeichert. Das Nein einer anderen Person gilt weiter: Die weiteren Angaben bleiben gesperrt, bis alle heute erfassten Personen mit elterlicher Sorge neu mit Ja geantwortet haben.',
            $consent => 'Ja gespeichert.',
            $erased => 'Nein gespeichert. Die weiteren Angaben sind gelöscht. Blätter auf Papier mit weiteren Angaben bitte vernichten.',
            default => 'Nein gespeichert. Die weiteren Angaben sind ab sofort gesperrt und werden gelöscht, sobald es möglich ist.',
        };
    }

    /**
     * Antworten für die Stelle, welche sie erfasst (Klassenlehrperson, Sekretariat), sonst für niemanden.
     *
     * @return array{state: string, earlier_refusal: bool, persons: list<array{position: int, name: string, answer: string, answered_on: string|null, printable: bool}>}
     */
    public static function props(TransitionStudent $student): array
    {
        return [
            'state' => self::state($student),
            'earlier_refusal' => $student->handover_refused_at !== null,
            'persons' => array_values($student->guardians->sortBy('position')->filter(fn (TransitionGuardian $g): bool => $g->parental() || $g->handover_consent === false)
                ->map(fn (TransitionGuardian $g): array => [
                    'position' => $g->position,
                    'name' => trim($g->first_name.' '.$g->last_name),
                    'answer' => match (true) {
                        $g->handover_consent === false => self::NO,
                        $g->handover_consent === true && $g->handover_text === self::TEXT && self::decides($g) => self::YES,
                        default => self::OPEN,
                    },
                    'answered_on' => $g->handover_answered_at?->copy()->setTimezone('Europe/Zurich')->toDateString(),
                    'printable' => self::decides($g) && $g->no_delivery_at === null,
                ])->all()),
        ];
    }

    /** Die Eltern wissen, was weitergeht. */
    public static function informed(TransitionStudent $student, ?Actor $actor = null): void
    {
        DB::transaction(function () use ($student, $actor): void {
            $fresh = self::lock($student);
            if ($fresh->handover_informed_at !== null) {
                return;
            }
            self::writeStudent($fresh, 'handover_informed_at', now());
            self::log('informed', $fresh, null, $actor);
        });
        $student->refresh();
    }

    /**
     * Antwort einer Person ab dem unterschriebenen Blatt; das Blatt enthält auch die Information, was weitergeht. Nach einem Nein braucht ein
     * Ja von allen Nein-Sagenden eine neue Antwort. Ein Nein löscht die weiteren Angaben, ausser sie sind noch gehalten (HandoverErasure).
     *
     * @param  Closure(TransitionStudent): void|null  $check  prüft das gesperrte Kind nochmals
     * @return bool gelöscht
     */
    public static function answer(TransitionGuardian $guardian, bool $consent, ?Actor $actor = null, ?Closure $check = null): bool
    {
        DB::transaction(function () use ($guardian, $consent, $actor, $check): void {
            if ($consent || $check !== null) {
                RoundLock::assertAccessible($guardian->student->transition_round_id, 'consent');
            }
            $student = self::lock($guardian->student);
            $check?->__invoke($student);
            $fresh = TransitionGuardian::query()->whereKey($guardian->id)->lockForUpdate()->firstOrFail();
            if ($consent && ! self::decides($fresh)) {
                throw ValidationException::withMessages(['consent' => 'Nur eine Person mit elterlicher Sorge kann einwilligen.']);
            }
            self::writeGuardian($fresh, $consent, now(), self::TEXT);
            self::log($consent ? 'consented' : 'refused', $student, $fresh->id, $actor);
            if ($student->handover_informed_at === null) {
                self::writeStudent($student, 'handover_informed_at', now());
            }
            $student->unsetRelation('guardians');
            if ($consent && self::supersedesEarlierRefusal($student)) {
                self::writeStudent($student, 'handover_refused_at', null);
                self::log('refusal_lifted', $student, $fresh->id, $actor);
            }
            // mit dem Ja lässt sich wieder erfassen; Gelöschtes kommt nicht zurück
            if ($student->handover_erased_at !== null && self::state($student) === self::YES) {
                self::collectAgain($student);
            }
        });
        $guardian->refresh();

        return ! $consent && HandoverErasure::afterRefusal($guardian->student);
    }

    /** Das Nein einer inzwischen gelöschten Person gilt, bis alle mit elterlicher Sorge danach neu mit Ja geantwortet haben. */
    private static function supersedesEarlierRefusal(TransitionStudent $student): bool
    {
        $refused = $student->handover_refused_at;
        $deciding = $student->guardians->filter(self::decides(...));

        return $refused !== null && $deciding->isNotEmpty()
            && $deciding->every(fn (TransitionGuardian $g): bool => $g->handover_consent === true && $g->handover_text === self::TEXT && $g->handover_answered_at?->gte($refused) === true);
    }

    private static function collectAgain(TransitionStudent $student): void
    {
        self::writeStudent($student, 'handover_erased_at', null);
        Bista::refresh($student->id);
    }

    /** Die weiteren Angaben des gesperrten Kindes sind gelöscht. */
    public static function erased(TransitionStudent $student): void
    {
        self::writeStudent($student, 'handover_erased_at', now());
        Bista::refresh($student->id);
        self::log('erased', $student, null, null);
    }

    /** Die Klasse erfasst wieder: Ohne Nein lassen sich weitere Angaben neu erfassen. */
    public static function reopened(TransitionStudent $student): void
    {
        if ($student->handover_erased_at !== null && self::state($student) !== self::NO) {
            self::collectAgain($student);
        }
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
            TransitionStudent::query()->whereKey($guardian->transition_student_id)->toBase()->update(['handover_refused_at' => now()]);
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

    private static function writeStudent(TransitionStudent $student, string $field, ?Carbon $value): void
    {
        TransitionStudent::query()->whereKey($student->id)->toBase()->update([$field => $value]);
        DataChanges::write('transition_students', $student->id, 'updated', DataClasses::filterChanges('transition_students', [
            $field => ['old' => $student->getAttribute($field), 'new' => $value],
        ]), $student->organization_id);
        $student->setAttribute($field, $value)->syncOriginalAttribute($field);
    }

    /** Nachweis, wer wann wozu: Kennungen und Fassung, nie ob oder wie viel erfasst ist. */
    private static function log(string $event, TransitionStudent $student, ?string $guardianId, ?Actor $actor): void
    {
        SecurityLog::record('handover_consent.'.$event, Organization::id(), array_filter([
            'student_id' => $student->id, 'round_id' => $student->transition_round_id, 'guardian_id' => $guardianId, 'text' => self::TEXT,
        ]), null, $actor);
    }
}
