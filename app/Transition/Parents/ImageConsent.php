<?php

namespace App\Transition\Parents;

use App\Models\ParentAccess;
use App\Models\ParentPendingSubmission;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Support\Organization;
use App\Transition\Parents\Access\LoginWithoutLetter;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\Pending\PendingSubmissions;
use App\Transition\RoundLock;
use EduKSX\Core\Data\DataChanges;
use EduKSX\Core\Data\DataClasses;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Bildverwendung (#878, U125, Auflage 2235): Jede erziehungsberechtigte Person beantwortet im Elternzugang zwei Fragen und kann ihre
 * Antwort jederzeit ändern. Für die Schule gilt: Ein Nein geht vor, ohne Antwort ist nichts erlaubt.
 */
final class ImageConsent
{
    public const YES = 'yes';

    public const NO = 'no';

    public const OPEN = 'open';

    /** Umfang eines Widerrufs beim Sekretariat (#886) */
    public const ALL = 'all';

    public const SHARING = 'sharing';

    private const LABELS = [self::YES => 'Ja', self::NO => 'Nein', self::OPEN => 'nicht beantwortet'];

    /** In einer Transaktion und mit neu gelesener Person: Bestätigt die Schule gleichzeitig ein früheres Ja, darf das Nein nicht verloren gehen. */
    public static function answer(ParentAccess $access, bool $recording, bool $sharing): void
    {
        DB::transaction(function () use ($access, $recording, $sharing): void {
            RoundLock::assertAccessible($access->student->transition_round_id, 'recording');
            LoginWithoutLetter::lock($access);
            self::store($access, self::lockGuardian($access), $recording, $sharing);
        }, PendingSubmissions::ATTEMPTS);
    }

    /** Reihenfolge der Sperren überall gleich: Einschulung, Zugang, Person, unbestätigte Eingabe. */
    private static function lockGuardian(ParentAccess $access): TransitionGuardian
    {
        $guardian = TransitionGuardian::query()->whereKey($access->transition_guardian_id)->lockForUpdate()->firstOrFail();
        $access->setRelation('guardian', $guardian);

        return $guardian;
    }

    private static function store(ParentAccess $access, TransitionGuardian $guardian, bool $recording, bool $sharing): void
    {
        PendingSubmissions::forgetImages($guardian->id);
        // ohne Brief gilt ein Nein sofort, ein neues Ja erst nach der Bestätigung durch die Schule (#1046, RO21 c)
        if (PendingSubmissions::needed($access)) {
            $known = $guardian->image_answered_at !== null;
            $new = ['recording' => $recording && ! ($known && $guardian->image_recording === true), 'sharing' => $sharing && ! ($known && $guardian->image_sharing === true)];
            if (! $recording || ! $sharing) {
                self::record($access, $recording ? $guardian->image_recording : false, $sharing ? $guardian->image_sharing : false);
            }
            if (in_array(true, $new, true)) {
                PendingSubmissions::submit($access, ParentPendingSubmission::IMAGES_YES, $new);
            }

            return;
        }
        self::record($access, $recording, $sharing);
    }

    /** Das Ja einer Person ohne Brief ist bestätigt: Es gilt nur für die Fragen, die sie mit Ja beantwortet hat. */
    public static function confirmYes(ParentAccess $access, bool $recording, bool $sharing): void
    {
        $guardian = self::lockGuardian($access);
        self::record($access, $recording ? true : $guardian->image_recording, $sharing ? true : $guardian->image_sharing);
    }

    private static function record(ParentAccess $access, ?bool $recording, ?bool $sharing): void
    {
        $guardian = $access->guardian;
        // ohne Zeitpunkt stammt das Nein von der früheren Person
        if ($guardian->image_answered_at !== null && $guardian->image_recording === $recording && $guardian->image_sharing === $sharing) {
            return;
        }
        self::write($guardian, $recording, $sharing);
        // ohne die Antwort
        SecurityLog::record('guardian.image_consent', Organization::id(), [
            'student_id' => $access->transition_student_id, 'guardian_id' => $guardian->id,
        ], null, ParentAccessService::actor($access));
    }

    /**
     * Widerruf auf Papier, am Telefon oder per E-Mail (#886, Auflage 2255): Es gilt sofort Nein, bei `$all` für Aufnahmen und Weitergabe, sonst nur
     * für die Weitergabe. Ein Ja erfasst das Sekretariat nie. Die Person sieht ihr Nein im Elternzugang und kann es dort ändern.
     */
    public static function withdraw(TransitionGuardian $guardian, bool $all): void
    {
        DB::transaction(fn () => self::recordWithdrawal(TransitionGuardian::query()->whereKey($guardian->id)->lockForUpdate()->firstOrFail(), $all));
        $guardian->refresh();
    }

    /** Gesperrt neu gelesen: Eine eben erst geänderte Antwort zu den Aufnahmen darf nicht zurückkommen (#946). */
    private static function recordWithdrawal(TransitionGuardian $guardian, bool $all): void
    {
        PendingSubmissions::forgetImages($guardian->id);
        $recording = $all ? false : $guardian->image_recording;
        // ohne Zeitpunkt stammt das Nein von der früheren Person: Der Widerruf dieser Person wird trotzdem festgehalten
        if ($guardian->image_answered_at !== null && $guardian->image_recording === $recording && $guardian->image_sharing === false) {
            return;
        }
        self::write($guardian, $recording, false);
        SecurityLog::record('guardian.image_withdrawn', Organization::id(), [
            'student_id' => $guardian->transition_student_id, 'guardian_id' => $guardian->id,
        ]);
    }

    /** Direkt geschrieben: Eine Antwort der Eltern soll niemandem das Speichern der Personalien verwehren (lock_version). */
    private static function write(TransitionGuardian $guardian, ?bool $recording, ?bool $sharing): void
    {
        TransitionGuardian::query()->whereKey($guardian->id)->update([
            'image_recording' => $recording, 'image_sharing' => $sharing, 'image_answered_at' => now(),
        ]);
        DataChanges::write('transition_guardians', $guardian->id, 'updated', DataClasses::filterChanges('transition_guardians', [
            'image_recording' => ['old' => $guardian->image_recording, 'new' => $recording],
            'image_sharing' => ['old' => $guardian->image_sharing, 'new' => $sharing],
        ]), $guardian->organization_id);
        $guardian->refresh();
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
            : 'Aufnahmen: '.self::label($guardian->image_recording).'; in der Klasse: '.self::label($guardian->image_sharing);
    }

    /** Nur die Weitergabe widerrufen: Die Frage zu den Aufnahmen kann dann noch offen sein (#886). */
    private static function label(?bool $answer): string
    {
        return self::LABELS[$answer === null ? self::OPEN : ($answer ? self::YES : self::NO)];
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
