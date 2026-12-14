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
 * Gleichzeitige Bearbeitung über lock_version; abgeschlossene Einschulung nur lesen. Protokoll nur mit IDs.
 */
final class SecondTalkTeachers
{
    public const DUPLICATE = 'Diese Lehrperson steht schon auf der Liste.';

    public const STALE = 'Die Liste wurde inzwischen geändert. Bitte die Seite neu laden.';

    /** @return Collection<int, SecondTalkTeacher> */
    public static function of(TransitionRound $round): Collection
    {
        return SecondTalkTeacher::query()->where('transition_round_id', $round->id)->orderBy('name')->orderBy('id')->get();
    }

    /** @throws ValidationException doppelt oder Einschulung abgeschlossen */
    public function add(TransitionRound $round, string $name, string $email, ?string $phone = null, ?string $availability = null): SecondTalkTeacher
    {
        RoundLock::assertWritable($round, 'teacher');
        $teacher = new SecondTalkTeacher;
        $teacher->forceFill(['transition_round_id' => $round->id]);
        $this->store($teacher, $name, $email, $phone, $availability);
        SecurityLog::record('second_talk_teacher.added', Organization::id(), ['teacher_id' => $teacher->id, 'round_id' => $round->id]);

        return $teacher;
    }

    /** @throws ValidationException doppelt, veraltet oder Einschulung abgeschlossen */
    public function update(SecondTalkTeacher $teacher, string $name, string $email, int $version, ?string $phone = null, ?string $availability = null): void
    {
        RoundLock::assertWritable($teacher->round, 'teacher');
        try {
            $teacher->assertLockVersion($version);
        } catch (StaleModel) {
            throw ValidationException::withMessages(['teacher' => self::STALE]);
        }
        $this->store($teacher, $name, $email, $phone, $availability);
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

    private function store(SecondTalkTeacher $teacher, string $name, string $email, ?string $phone, ?string $availability): void
    {
        $email = mb_strtolower(trim($email));
        try {
            DB::transaction(function () use ($teacher, $name, $email, $phone, $availability): void {
                $teacher->forceFill([
                    'name' => trim($name), 'email' => $email, 'email_hash' => SecondTalkTeacher::emailHash($email),
                    // Telefon und Erreichbarkeit optional (#222)
                    'phone' => $phone, 'availability' => $availability,
                ])->save();
            });
        } catch (StaleModel) {
            throw ValidationException::withMessages(['teacher' => self::STALE]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => self::DUPLICATE]);
        }
    }
}
