<?php

namespace App\Transition;

use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Data\SocialSecurityNumber;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Collection;

/**
 * Kontrolle der AHV-Nummer durch Klassenlehrperson, Eltern und Schulgemeinde (#1081, AH4, Auflagen 2753–2757): Sie tragen eine fehlende Nummer nach
 * oder melden, dass die angezeigte nicht stimmt. Vermerkt werden nur Art und Zeitpunkt, nie eine Nummer.
 *
 * Ein Nachtrag überschreibt nie. Ob er gespeichert oder wegen einer schon erfassten, vielleicht gesperrten Nummer nur vermerkt wurde, erfährt
 * nur das Sekretariat; die Antwort und der Stand danach sind immer gleich.
 *
 * Der Aufrufer sperrt das Kind vorher ({@see TransitionStudent} mit lockForUpdate) und prüft den Zugang.
 */
final class SocialSecurityNumberNotes
{
    public const SUPPLEMENT = 'supplement';

    public const SUPPLEMENT_IGNORED = 'supplement_ignored';

    public const MISMATCH = 'mismatch';

    public const KINDS = [self::SUPPLEMENT, self::SUPPLEMENT_IGNORED, self::MISMATCH];

    /** Antwort an alle, die nachtragen: verrät nicht, ob schon eine Nummer da war */
    public const RECEIVED = 'Der Nachtrag ist eingegangen. Die Schulverwaltung prüft ihn.';

    public static function supplement(TransitionStudent $student, string $number, ?Actor $actor): void
    {
        $stored = trim((string) $student->social_security_number) !== '';
        if (! $stored) {
            $student->forceFill(['social_security_number' => SocialSecurityNumber::format(trim($number))]);
        }
        self::note($student, $stored ? self::SUPPLEMENT_IGNORED : self::SUPPLEMENT);
        SecurityLog::record($stored ? 'social_security_numbers.supplement_ignored' : 'social_security_numbers.recorded', $student->organization_id,
            ['student_id' => $student->id], actor: $actor);
    }

    public static function mismatch(TransitionStudent $student, ?Actor $actor): void
    {
        self::note($student, self::MISMATCH);
        SecurityLog::record('social_security_numbers.mismatch_reported', $student->organization_id, ['student_id' => $student->id], actor: $actor);
    }

    /**
     * Das Sekretariat hat geprüft. Bei einer gesperrten Nummer bleibt der Zeitpunkt stehen: Sonst erschiene sie nach dem Nachtrag wieder als
     * fehlend und verriete die Sperre.
     */
    public static function settle(TransitionStudent $student): void
    {
        $student->forceFill(['social_security_number_note' => null]
            + (SocialSecurityNumbers::withheld($student) ? [] : ['social_security_number_noted_at' => null]))->save();
    }

    /** @return Collection<int, TransitionStudent> Kinder mit offenem Vermerk, nur für das Sekretariat */
    public static function open(TransitionRound $round): Collection
    {
        return TransitionStudent::query()->where('transition_round_id', $round->id)->entering()->whereNotNull('social_security_number_note')
            ->with('transitionClass')->orderBy('family_name')->orderBy('given_name')->get()->toBase();
    }

    private static function note(TransitionStudent $student, string $kind): void
    {
        // eine gemeldete Abweichung bleibt bestehen, bis das Sekretariat sie geprüft hat
        $student->forceFill([
            'social_security_number_note' => $student->social_security_number_note === self::MISMATCH ? self::MISMATCH : $kind,
            'social_security_number_noted_at' => now(),
        ])->save();
    }
}
