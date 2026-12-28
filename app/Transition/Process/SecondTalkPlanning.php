<?php

namespace App\Transition\Process;

use App\Access\HouseSight;
use App\Jobs\SendSecondTalkNotice;
use App\Models\PlacementDecision;
use App\Models\SecondTalkPlan;
use App\Models\SendingSchoolHead;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\TransitionTeacher;
use App\Support\Organization;
use App\Support\RegistrySettings;
use App\Transition\Access\TeacherEmailDomains;
use App\Transition\Deadline;
use App\Transition\ParentConsent;
use App\Transition\RoundLock;
use EduKSX\Core\Eloquent\StaleModel;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Planung des zweiten Übertrittsgesprächs mit einer Lehrperson der Sekundarschule (#114, Schritt 9, Datenschutz-Auflagen
 * 261–264):
 *
 * - Betroffen sind Kinder mit ZE1 «nicht einverstanden» (auch Formular noch in Arbeit, in der Liste als «Entwurf»),
 *   ohne «nicht eintretend». Stimmen die Eltern dem ZE1 später doch zu, «entfällt» die Planung: sie bleibt sichtbar,
 *   lässt sich aber weder ändern noch mitteilen (Auflage 262).
 * - Mitteilung ohne Link an die Sek-Lehrperson und alle Primar-Klassenlehrpersonen der Klasse, je Empfänger:in ein
 *   Auftrag in der Warteschlange (SendSecondTalkNotice), der den Zustand vor dem Versand erneut prüft (Auflage 262).
 *   Empfänger:innen nur aus erlaubten Domains (Sek-LP: Domains der Sek-Lehrpersonen; KLP wie TeacherEmailDomains).
 * - Die Schulleitungen des Primarschulhauses erhalten dieselben Angaben zur Information (#703, Auflagen 1917 und 1918,
 *   PrimarySchoolHeads); ohne hinterlegte oder anschreibbare Schulleitung geht dorthin nichts.
 * - Termin optional (#215, U51): Die Verwaltung teilt die Lehrperson zu; die Mitteilung geht auch ohne Termin («vorgesehen»,
 *   mit dienstlicher Adresse der jeweils anderen Lehrperson für das Vorgespräch, Auflage 678). Den Termin trägt danach
 *   die Klassenlehrperson ein (scheduleByTeacher); die Sek-Lehrperson erhält dann eine Mitteilung.
 * - Gleichzeitige Bearbeitung über lock_version (0 = noch keine Planung). Abgeschlossene Einschulung: nur lesen.
 * - Sicherheitsprotokoll second_talk.planned / second_talk.notified nur mit IDs und Anzahl.
 */
final class SecondTalkPlanning
{
    public const NOT_ELIGIBLE = 'Ein zweites Gespräch lässt sich nur planen, wenn die Eltern dem Zuteilungsentscheid 1 nicht zugestimmt haben.';

    public const CANCELLED = 'Die Planung entfällt: Die Eltern haben dem Zuteilungsentscheid 1 inzwischen zugestimmt oder das Kind tritt nicht in die Sekundarschule ein.';

    public const STALE = 'Die Planung wurde inzwischen geändert. Bitte die Seite neu laden und erneut erfassen.';

    public const FIRST_CLASS = 'Diese Lehrperson übernimmt nach den Sommerferien eine 1. Klasse und steht für Zweitgespräche nicht zur Verfügung.';

    public const NO_DATE = 'Bitte zuerst den Termin eintragen.';

    /** Verzögerung der Mitteilung nach dem Eintrag der Klassenlehrperson: mehrfaches Speichern ergibt eine Mail (679). */
    public const TEACHER_NOTICE_DELAY_MINUTES = 3;

    /**
     * Gilt die Planung noch (Auflage 262)? ZE1 «nicht einverstanden» und Kind tritt ein. Die Relation
     * placementDecisions sollte geladen sein.
     */
    public static function applies(TransitionStudent $student): bool
    {
        if ($student->not_entering_at !== null) {
            return false;
        }
        /** @var PlacementDecision|null $first */
        $first = $student->placementDecisions->firstWhere('stage', 1);

        return $first?->parent_consent === ParentConsent::Disagreed->value;
    }

    /**
     * Kinder der Liste: ZE1 «nicht einverstanden» oder schon geplant, ohne «nicht eintretend». Elternerklärung ist
     * verschlüsselt: Filter in PHP (Vorauswahl über die Datenbank: ZE1 vorhanden oder Planung vorhanden).
     *
     * @return Collection<int, TransitionStudent>
     */
    public static function students(TransitionRound $round, HouseSight $sight): Collection
    {
        $students = $sight->students(TransitionStudent::query())->where('transition_round_id', $round->id)->entering()
            ->where(fn (Builder $q) => $q->whereHas('placementDecisions', fn (Builder $d) => $d->where('stage', 1))->orWhereHas('secondTalkPlan'))
            ->with(['transitionClass.school', 'transitionClass.teachers', 'form', 'placementDecisions', 'secondTalkPlan'])
            ->orderBy('family_name')->orderBy('given_name')->get();
        // Runde ist bekannt: nicht je Kind nachladen (notifyPending, RoundLock)
        $students->each(fn (TransitionStudent $s) => $s->setRelation('round', $round));

        return $students->filter(fn (TransitionStudent $s): bool => self::applies($s) || $s->secondTalkPlan !== null)->values();
    }

    /** Adresse der Sek-Lehrperson nur aus den Domains der Sek-Lehrpersonen (Domain oder Subdomain, Auflage 263, #320). */
    public static function allowsSecondaryEmail(string $email): bool
    {
        return TeacherEmailDomains::matches($email, self::allowedDomains());
    }

    /**
     * Domains der Sek-Lehrpersonen (#320): Administration › Einstellungen (früher REGISTRY_TEACHER_EMAIL_DOMAINS).
     *
     * @return list<string>
     */
    public static function allowedDomains(): array
    {
        return RegistrySettings::secondaryTeacherDomains();
    }

    /**
     * Planung speichern (validierte Angaben: secondary_teacher_name, secondary_teacher_email, scheduled_at als
     * Carbon|null, place).
     *
     * @param  array{secondary_teacher_name: string, secondary_teacher_email: string, scheduled_at: Carbon|null, place: string|null}  $data
     *
     * @throws ValidationException nicht zulässig oder veralteter Stand
     */
    public function save(TransitionStudent $student, array $data, int $version): SecondTalkPlan
    {
        RoundLock::assertWritable($student->round, 'plan');
        try {
            $plan = DB::transaction(function () use ($student, $data, $version): SecondTalkPlan {
                $fresh = $this->lockStudent($student);
                if (! self::applies($fresh)) {
                    throw ValidationException::withMessages(['plan' => self::NOT_ELIGIBLE]);
                }
                $plan = SecondTalkPlan::query()->where('transition_student_id', $fresh->id)->lockForUpdate()->first();
                if ($plan === null) {
                    if ($version !== 0) {
                        throw ValidationException::withMessages(['lock_version' => self::STALE]);
                    }
                    $plan = new SecondTalkPlan;
                    // Stand 1 beim Anlegen: 0 heisst «noch keine Planung», ein zweites Fenster mit 0 verliert
                    $plan->forceFill(['transition_student_id' => $fresh->id, 'lock_version' => 1]);
                } else {
                    $plan->assertLockVersion($version);
                }
                // nur bei neuer oder geänderter Zuteilung: Der Termin einer bestehenden bleibt änderbar (Auflage 1912)
                if (mb_strtolower((string) $plan->secondary_teacher_email) !== mb_strtolower($data['secondary_teacher_email'])
                    && SecondTalkTeachers::takesFirstClass($fresh->transition_round_id, $data['secondary_teacher_email'])) {
                    throw ValidationException::withMessages(['secondary_teacher_email' => self::FIRST_CLASS]);
                }
                $dateChanged = ! self::sameMoment($plan->scheduled_at, $data['scheduled_at']) || $plan->place !== $data['place'];
                $plan->forceFill([
                    'secondary_teacher_name' => $data['secondary_teacher_name'],
                    'secondary_teacher_email' => $data['secondary_teacher_email'],
                    'scheduled_at' => $data['scheduled_at'],
                    'place' => $data['place'],
                    // Termin oder Ort durch die Verwaltung geändert: nicht mehr «von der Klassenlehrperson» (#215)
                    'scheduled_by_teacher' => $dateChanged || $data['scheduled_at'] === null ? false : $plan->scheduled_by_teacher,
                ])->save();

                return $plan;
            });
        } catch (StaleModel|UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['lock_version' => self::STALE]);
        }
        SecurityLog::record('second_talk.planned', Organization::id(), [
            'plan_id' => $plan->id,
            'student_id' => $student->id,
            'round_id' => $student->transition_round_id,
        ]);

        return $plan;
    }

    /**
     * Mitteilung an Sek-LP und Primar-KLP in die Warteschlange stellen (Auflagen 262, 263); ohne Termin als «vorgesehen»
     * mit gegenseitigem Kontakt (#215, Auflage 678).
     *
     * @return array{recipients: int, skipped: int, heads: int} Anzahl Lehrpersonen, übersprungene Adressen (Domain nicht erlaubt), Schulleitungen Primar
     *
     * @throws ValidationException entfällt oder keine erlaubte Adresse
     */
    public function notify(TransitionStudent $student): array
    {
        RoundLock::assertWritable($student->round, 'plan');
        RoundLock::assertNotHeld($student->round, 'plan');
        try {
            $result = DB::transaction(function () use ($student): array {
                $fresh = $this->lockStudent($student);
                $plan = SecondTalkPlan::query()->where('transition_student_id', $fresh->id)->lockForUpdate()->first();
                if ($plan === null) {
                    throw ValidationException::withMessages(['plan' => 'Für dieses Kind ist noch kein zweites Gespräch geplant.']);
                }
                if (! self::applies($fresh)) {
                    throw ValidationException::withMessages(['plan' => self::CANCELLED]);
                }
                $recipients = [];
                $skipped = 0;
                if (self::allowsSecondaryEmail($plan->secondary_teacher_email)) {
                    $recipients[] = SendSecondTalkNotice::SECONDARY;
                } else {
                    $skipped++;
                }
                $fresh->load('transitionClass.teachers');
                foreach ($fresh->transitionClass->teachers ?? [] as $teacher) {
                    /** @var TransitionTeacher $teacher */
                    if (TeacherEmailDomains::allows($teacher, $teacher->email)) {
                        $recipients[] = $teacher->id;
                    } else {
                        $skipped++;
                    }
                }
                if ($recipients === []) {
                    throw ValidationException::withMessages(['plan' => 'Keine Adresse aus einer erlaubten Domain. Bitte die Administration informieren.']);
                }
                $heads = self::headRecipients($fresh);
                $repeated = $plan->notified_at !== null;
                // «Angaben geändert» nur, wenn seit der letzten Mitteilung etwas geändert wurde
                $changed = $repeated && $plan->changedSinceNotice();
                // Stand der Mitteilung = Stand nach diesem Speichern (jede Änderung erhöht lock_version)
                $plan->forceFill(['notified_at' => now(), 'notified_version' => $plan->lock_version + 1])->save();
                foreach ([...$recipients, ...$heads] as $recipient) {
                    // Auftrag sendet nur, wenn die Planung beim Ausführen noch diesen Stand hat
                    SendSecondTalkNotice::dispatch($plan->id, $plan->organization_id, $recipient, $changed, $plan->lock_version)->afterCommit();
                }

                return ['plan_id' => $plan->id, 'recipients' => count($recipients), 'skipped' => $skipped, 'heads' => count($heads), 'repeated' => $repeated];
            });
        } catch (StaleModel) {
            throw ValidationException::withMessages(['lock_version' => self::STALE]);
        }
        SecurityLog::record('second_talk.notified', Organization::id(), [
            'plan_id' => $result['plan_id'],
            'student_id' => $student->id,
            'round_id' => $student->transition_round_id,
            'recipients' => $result['recipients'],
            'skipped' => $result['skipped'],
            'primary_heads' => $result['heads'],
            'repeated' => $result['repeated'],
        ]);

        return ['recipients' => $result['recipients'], 'skipped' => $result['skipped'], 'heads' => $result['heads']];
    }

    /**
     * Alle Planungen ohne bisherige Mitteilung mitteilen (noch zutreffend; Termin optional, #215).
     *
     * @return array{plans: int, recipients: int, skipped: int, heads: int, failed: int}
     */
    public function notifyPending(TransitionRound $round, HouseSight $sight): array
    {
        RoundLock::assertWritable($round, 'plan');
        RoundLock::assertNotHeld($round, 'plan');
        $totals = ['plans' => 0, 'recipients' => 0, 'skipped' => 0, 'heads' => 0, 'failed' => 0];
        foreach (self::students($round, $sight) as $student) {
            $plan = $student->secondTalkPlan;
            if ($plan === null || $plan->notified_at !== null || ! self::applies($student)) {
                continue;
            }
            try {
                $result = $this->notify($student);
                $totals['plans']++;
                $totals['recipients'] += $result['recipients'];
                $totals['skipped'] += $result['skipped'];
                $totals['heads'] += $result['heads'];
            } catch (ValidationException) {
                $totals['failed']++;
            }
        }

        return $totals;
    }

    /**
     * Anzahl Planungen, die «Mitteilungen senden» erfasst.
     *
     * @param  Collection<int, TransitionStudent>  $students
     */
    public static function pendingCount(Collection $students): int
    {
        return $students->filter(fn (TransitionStudent $s): bool => $s->secondTalkPlan !== null
            && $s->secondTalkPlan->notified_at === null && self::applies($s))->count();
    }

    /**
     * Termin und Ort durch die Klassenlehrperson (#215, U51, Auflagen 676–680): nur Datum, Zeit und Ort, nie Lehrperson
     * oder Adresse. Die Prüfung «eigene Klasse» (BOLA) macht der Aufrufer. Nur solange die Planung gilt, vor Ablauf der
     * Frist und in offener Einschulung. Danach eine Mitteilung an die Sek-Lehrperson und die Schulleitung Primar, verzögert, damit mehrfaches
     * Speichern nur eine Mail ergibt (der Auftrag sendet nur den letzten Stand, Auflage 679).
     *
     * @throws ValidationException keine Planung, entfällt, Frist abgelaufen, Einschulung abgeschlossen, veraltet
     */
    public function scheduleByTeacher(TransitionStudent $student, Carbon $scheduledAt, ?string $place, int $version): SecondTalkPlan
    {
        RoundLock::assertWritable($student->round, 'second_talk');
        $deadline = Deadline::forStudent($student);
        if (Deadline::passed($deadline)) {
            throw ValidationException::withMessages(['second_talk' => Deadline::lockedMessage($deadline)]);
        }
        try {
            $result = DB::transaction(function () use ($student, $scheduledAt, $place, $version): array {
                $fresh = $this->lockStudent($student);
                $plan = SecondTalkPlan::query()->where('transition_student_id', $fresh->id)->lockForUpdate()->first();
                if ($plan === null) {
                    throw ValidationException::withMessages(['second_talk' => 'Die Sekundarschule hat noch keine Lehrperson zugeteilt.']);
                }
                if (! self::applies($fresh)) {
                    throw ValidationException::withMessages(['second_talk' => self::CANCELLED]);
                }
                $plan->assertLockVersion($version);
                $queued = self::allowsSecondaryEmail($plan->secondary_teacher_email);
                $plan->forceFill([
                    'scheduled_at' => $scheduledAt,
                    'place' => $place,
                    'scheduled_by_teacher' => true,
                ]);
                if ($queued) {
                    // Stand der Mitteilung = Stand nach diesem Speichern; «mitgeteilt» nur, wenn eine Mitteilung folgt
                    $plan->forceFill(['notified_at' => now(), 'notified_version' => $plan->lock_version + 1]);
                }
                $plan->save();
                // «geändert» entscheidet der Auftrag beim Versand (secondary_notified_at)
                foreach ([...($queued ? [SendSecondTalkNotice::SECONDARY] : []), ...self::headRecipients($fresh)] as $recipient) {
                    SendSecondTalkNotice::dispatch($plan->id, $plan->organization_id, $recipient, false, $plan->lock_version, true)
                        ->delay(now()->addMinutes(self::TEACHER_NOTICE_DELAY_MINUTES))->afterCommit();
                }

                return [$plan, $queued];
            });
        } catch (StaleModel) {
            throw ValidationException::withMessages(['second_talk' => self::STALE]);
        }
        /** @var SecondTalkPlan $plan */
        [$plan, $queued] = $result;
        SecurityLog::record('second_talk.scheduled_by_teacher', Organization::id(), [
            'plan_id' => $plan->id,
            'student_id' => $student->id,
            'round_id' => $student->transition_round_id,
            'notice_queued' => $queued,
        ]);

        return $plan;
    }

    /** @return list<string> Empfänger:innen für SendSecondTalkNotice */
    private static function headRecipients(TransitionStudent $student): array
    {
        return array_values(PrimarySchoolHeads::reachable($student)
            ->map(fn (SendingSchoolHead $head): string => SendSecondTalkNotice::PRIMARY_HEAD.$head->id)->all());
    }

    private static function sameMoment(?Carbon $a, ?Carbon $b): bool
    {
        return $a === null || $b === null ? $a === $b : $a->equalTo($b);
    }

    private function lockStudent(TransitionStudent $student): TransitionStudent
    {
        /** @var TransitionStudent|null $fresh */
        $fresh = TransitionStudent::query()->whereKey($student->id)->lockForUpdate()->first();
        if ($fresh === null) {
            throw ValidationException::withMessages(['plan' => 'Das Kind gibt es nicht mehr.']);
        }
        $fresh->load('placementDecisions');

        return $fresh;
    }
}
