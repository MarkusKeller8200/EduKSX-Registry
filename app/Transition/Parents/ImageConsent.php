<?php

namespace App\Transition\Parents;

use App\Models\ParentAccess;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Support\Organization;
use App\Transition\Parents\Access\ParentAccessService;
use EduKSX\Core\Security\SecurityLog;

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
        if ($guardian->image_recording === $recording && $guardian->image_sharing === $sharing) {
            return;
        }
        // direkt geschrieben: Eine Antwort der Eltern soll niemandem das Speichern der Personalien verwehren (lock_version)
        TransitionGuardian::query()->whereKey($guardian->id)->update([
            'image_recording' => $recording, 'image_sharing' => $sharing, 'image_answered_at' => now(),
        ]);
        $guardian->refresh();
        // ohne die Antwort
        SecurityLog::record('guardian.image_consent', Organization::id(), [
            'student_id' => $access->transition_student_id, 'guardian_id' => $guardian->id,
        ], null, ParentAccessService::actor($access));
    }

    /**
     * Geltendes Ergebnis für die Schule, ohne wer was geantwortet hat.
     *
     * @return array{recording: string, sharing: string, answered: int, persons: int}
     */
    public static function summary(TransitionStudent $student): array
    {
        $guardians = $student->guardians;
        $recording = self::result($guardians->pluck('image_recording')->all());
        $sharing = self::result($guardians->pluck('image_sharing')->all());

        return [
            'recording' => $recording,
            // ohne Aufnahmen gibt es auch nichts weiterzugeben
            'sharing' => $recording === self::NO ? self::NO : $sharing,
            'answered' => $guardians->whereNotNull('image_answered_at')->count(),
            'persons' => $guardians->count(),
        ];
    }

    /** Ergebnis als Text für Formular und Export; null, solange niemand geantwortet hat. */
    public static function text(TransitionStudent $student): ?string
    {
        $summary = self::summary($student);

        return $summary['recording'] === self::OPEN && $summary['sharing'] === self::OPEN ? null
            : 'Aufnahmen: '.self::LABELS[$summary['recording']].'; in der Klasse: '.self::LABELS[$summary['sharing']];
    }

    /** Andere Person erfasst: Ein Ja galt nur für die bisherige, ein Nein bleibt bis zur neuen Antwort. */
    public static function personChanged(TransitionGuardian $guardian): void
    {
        foreach (['image_recording', 'image_sharing'] as $field) {
            if ($guardian->{$field} === true) {
                $guardian->{$field} = null;
            }
        }
        if ($guardian->image_recording === null && $guardian->image_sharing === null) {
            $guardian->image_answered_at = null;
        }
    }

    /** @param array<array-key, bool|null> $answers */
    private static function result(array $answers): string
    {
        return in_array(false, $answers, true) ? self::NO : (in_array(true, $answers, true) ? self::YES : self::OPEN);
    }
}
