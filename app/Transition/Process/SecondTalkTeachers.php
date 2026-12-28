<?php

namespace App\Transition\Process;

use App\Models\SecondTalkTeacher;
use App\Models\TransitionRound;
use App\Support\Organization;
use App\Transition\RoundLock;
use EduKSX\Core\Eloquent\StaleModel;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Lehrpersonen der Sekundarschule für Zweitgespräche (#216, Entscheid U52, Auflagen 681–684): Die Schulleitung der Sek
 * meldet je Einschulung, wer zur Verfügung steht. Name und dienstliche Adresse aus den Domains der Sek-Lehrpersonen (Einstellungen), dazu
 * optional dienstliches Telefon und Erreichbarkeit (#222, Auflagen 704–707)
 * (wie die ZE2-Planung, Auflage 263). Keine Mail beim Erfassen. Entfernen ändert keine Planung (Auflage 684).
 * Schulhaus, Abteilungen und «übernimmt eine 1. Klasse» helfen bei der Zuteilung (#702, Auflage 1912).
 * «Auch für Standortgespräche» gibt sie zusätzlich für die Mail mit dem Datum frei (#744, Auflage 2072).
 * Gleichzeitige Bearbeitung über lock_version; abgeschlossene Einschulung nur lesen. Protokoll nur mit IDs.
 *
 * @phpstan-type TeacherData array{name: string, email: string, phone: string|null, availability: string|null, secondary_school_house_id: string|null, divisions: string|null, takes_first_class: bool, joins_location_talks: bool}
 */
final class SecondTalkTeachers
{
    public const DUPLICATE = 'Diese Lehrperson steht schon auf der Liste.';

    public const STALE = 'Die Liste wurde inzwischen geändert. Bitte die Seite neu laden.';

    /** @return Collection<int, SecondTalkTeacher> */
    public static function of(TransitionRound $round): Collection
    {
        return SecondTalkTeacher::query()->where('transition_round_id', $round->id)->with('house')->orderBy('name')->orderBy('id')->get();
    }

    /** Steht diese Adresse auf der Liste und übernimmt die Lehrperson nach den Sommerferien eine 1. Klasse? */
    public static function takesFirstClass(string $roundId, string $email): bool
    {
        return SecondTalkTeacher::query()->where('transition_round_id', $roundId)
            ->where('email_hash', SecondTalkTeacher::emailHash($email))->where('takes_first_class', true)->exists();
    }

    /**
     * @param  TeacherData  $data
     *
     * @throws ValidationException doppelt oder Einschulung abgeschlossen
     */
    public function add(TransitionRound $round, array $data): SecondTalkTeacher
    {
        RoundLock::assertWritable($round, 'teacher');
        $teacher = new SecondTalkTeacher;
        $teacher->forceFill(['transition_round_id' => $round->id]);
        $this->store($teacher, $data);
        SecurityLog::record('second_talk_teacher.added', Organization::id(), ['teacher_id' => $teacher->id, 'round_id' => $round->id]);

        return $teacher;
    }

    /**
     * @param  TeacherData  $data
     *
     * @throws ValidationException doppelt, veraltet oder Einschulung abgeschlossen
     */
    public function update(SecondTalkTeacher $teacher, array $data, int $version): void
    {
        RoundLock::assertWritable($teacher->round, 'teacher');
        try {
            $teacher->assertLockVersion($version);
        } catch (StaleModel) {
            throw ValidationException::withMessages(['teacher' => self::STALE]);
        }
        $this->store($teacher, $data);
        SecurityLog::record('second_talk_teacher.changed', Organization::id(), ['teacher_id' => $teacher->id, 'round_id' => $teacher->transition_round_id]);
    }

    /** Entfernen; bestehende Planungen bleiben unverändert (Auflage 684). */
    public function remove(SecondTalkTeacher $teacher, int $version): void
    {
        RoundLock::assertWritable($teacher->round, 'teacher');
        try {
            $teacher->assertLockVersion($version);
            $teacher->delete();
        } catch (StaleModel) {
            throw ValidationException::withMessages(['teacher' => self::STALE]);
        }
        SecurityLog::record('second_talk_teacher.removed', Organization::id(), ['teacher_id' => $teacher->id, 'round_id' => $teacher->transition_round_id]);
    }

    /** @param  TeacherData  $data */
    private function store(SecondTalkTeacher $teacher, array $data): void
    {
        $email = mb_strtolower($data['email']);
        try {
            DB::transaction(fn () => $teacher->forceFill(['email' => $email, 'email_hash' => SecondTalkTeacher::emailHash($email)] + $data)->save());
        } catch (StaleModel) {
            throw ValidationException::withMessages(['teacher' => self::STALE]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => self::DUPLICATE]);
        }
    }
}
