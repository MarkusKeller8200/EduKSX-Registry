<?php

namespace App\Transition\Parents;

use App\Models\ParentAccess;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Support\Organization;
use App\Transition\Parents\Access\ParentAccessService;
use EduKSX\Core\Data\DataChanges;
use EduKSX\Core\Data\DataClasses;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Collection;

/**
 * Bildverwendung (#878, U125, Auflage 2235): Jede erziehungsberechtigte Person beantwortet im Elternzugang zwei Fragen und kann ihre
 * Antwort jederzeit ändern. Für die Schule gilt: Ein Nein geht vor, ohne Antwort ist nichts erlaubt.
 */
final class ImageConsent
{
    public const YES = 'yes';

    public const NO = 'no';

    public const OPEN = 'open';

    private const LABELS = [self::YES => 'Ja', self::NO => 'Nein', self::OPEN => 'nicht beantwortet'];

    public static function answer(ParentAccess $access, bool $recording, bool $sharing): void
    {
        $guardian = $access->guardian;
        // ohne Zeitpunkt stammt das Nein von der früheren Person
        if ($guardian->image_answered_at !== null && $guardian->image_recording === $recording && $guardian->image_sharing === $sharing) {
            return;
        }
        // direkt geschrieben: Eine Antwort der Eltern soll niemandem das Speichern der Personalien verwehren (lock_version)
        TransitionGuardian::query()->whereKey($guardian->id)->update([
            'image_recording' => $recording, 'image_sharing' => $sharing, 'image_answered_at' => now(),
        ]);
        DataChanges::write('transition_guardians', $guardian->id, 'updated', DataClasses::filterChanges('transition_guardians', [
            'image_recording' => ['old' => $guardian->image_recording, 'new' => $recording],
            'image_sharing' => ['old' => $guardian->image_sharing, 'new' => $sharing],
        ]), $guardian->organization_id);
        $guardian->refresh();
        // ohne die Antwort
        SecurityLog::record('guardian.image_consent', Organization::id(), [
            'student_id' => $access->transition_student_id, 'guardian_id' => $guardian->id,
        ], null, ParentAccessService::actor($access));
    }

    /**
     * Geltendes Ergebnis für die Schule, ohne wer was geantwortet hat.
     *
     * @return array{recording: string, sharing: string, answered: int, persons: int, recorded: string|null}
     */
    public static function summary(TransitionStudent $student): array
    {
        // nur Erziehungsberechtigte willigen ein (#877); das Nein einer anderen Person zählt weiter
        $guardians = $student->guardians->filter(fn (TransitionGuardian $g): bool => $g->parental() || $g->image_recording === false || $g->image_sharing === false);
        $recording = self::result($guardians, 'image_recording');
        $sharing = self::result($guardians, 'image_sharing');

        return [
            'recording' => $recording,
            // ohne Aufnahmen gibt es auch nichts weiterzugeben
            'sharing' => $recording === self::NO ? self::NO : $sharing,
            'answered' => $guardians->whereNotNull('image_answered_at')->count(),
            'persons' => $guardians->count(),
            // Angabe aus der Gemeindeliste, nur solange niemand geantwortet hat
            'recorded' => $recording === self::OPEN && $sharing === self::OPEN ? ($student->details->personal['image_use'] ?? null) : null,
        ];
    }

    /** Ergebnis als Text für Export und Auskunft des Kindes; null, solange niemand geantwortet hat. Nie an eine einzelne Person: Es verrät die andere Antwort. */
    public static function text(TransitionStudent $student): ?string
    {
        $summary = self::summary($student);

        return $summary['recording'] === self::OPEN && $summary['sharing'] === self::OPEN ? null
            : 'Aufnahmen: '.self::LABELS[$summary['recording']].'; in der Klasse: '.self::LABELS[$summary['sharing']]
                .' ('.$summary['answered'].' von '.$summary['persons'].' Antworten)';
    }

    /** Eigene Antworten für das Blatt «Personaldaten» dieser Person; null, solange sie nicht geantwortet hat. */
    public static function own(TransitionGuardian $guardian): ?string
    {
        return $guardian->image_answered_at === null ? null
            : 'Aufnahmen: '.($guardian->image_recording ? 'Ja' : 'Nein').'; in der Klasse: '.($guardian->image_sharing ? 'Ja' : 'Nein');
    }

    /** Andere Person erfasst: Ein Ja galt nur für die bisherige, ein Nein bleibt bis zur neuen Antwort. */
    public static function personChanged(TransitionGuardian $guardian): void
    {
        foreach (['image_recording', 'image_sharing'] as $field) {
            if ($guardian->{$field} === true) {
                $guardian->{$field} = null;
            }
        }
        // ohne Zeitpunkt sieht die neue Person das Nein nicht als eigene Antwort
        $guardian->image_answered_at = null;
    }

    /**
     * Das Ja einer nicht sorgeberechtigten Person zählt nicht, ihr Nein schon (sicherer Fall).
     *
     * @param  Collection<int, TransitionGuardian>  $guardians
     */
    private static function result(Collection $guardians, string $field): string
    {
        $answers = $guardians->reject(fn (TransitionGuardian $g): bool => $g->{$field} === true && (! $g->parental() || ($g->details['custody'] ?? null) === 'no'))->pluck($field)->all();

        return in_array(false, $answers, true) ? self::NO : (in_array(true, $answers, true) ? self::YES : self::OPEN);
    }
}
