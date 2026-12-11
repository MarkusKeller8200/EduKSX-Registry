<?php

namespace App\Transition\Process;

use App\Jobs\SendSecondTalkRequestNotice;
use App\Models\SecondaryClassAssignment;
use App\Models\SecondarySchoolHouse;
use App\Models\SecondTalkRequest;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Support\Organization;
use App\Transition\ClassAssignment\SecondaryHouseRules;
use App\Transition\ClassAssignment\SecondarySchoolHouseHeads;
use App\Transition\Deadline;
use App\Transition\RoundLock;
use EduKSX\Core\Eloquent\StaleModel;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection as BaseCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Anfrage der Klassenlehrperson für ein Zweitgespräch und Weiterleitung an die zuständige Schulleitung (#229,
 * Kontrollpunkte 22 und 23, Auflagen 715–722):
 *
 * - Nur für Kinder mit ZE1 «nicht einverstanden», die eintreten (wie SecondTalkPlanning::applies), vor Ablauf der Frist
 *   und in offener Einschulung. Eine Anfrage je Kind; die Nachricht lässt sich ändern, solange die Anfrage offen ist.
 * - Zuständig ist die Schulleitung des Sek-Schulhauses des Kindes: zuerst aus der Einteilung (#31), sonst aus der Regel
 *   Primarschulhaus → Sek-Schulhaus (#223). Ohne Schulhaus oder ohne aktive Schulleitung dort: die Verwaltung Sek, das
 *   heisst alle aktiven Konten mit second_talks.write und placement_decisions.read_sensitive (Auflage 717). Die
 *   Zuständigkeit wird bei jeder Anzeige neu bestimmt; gespeichert wird kein Schulhaus.
 * - Mitteilung nur beim ersten Absenden, ohne Personendaten, mit Link auf die Übersicht der Anfragen (Anmeldung nötig,
 *   kein Zugangslink; Auflage 719), je Konto ein Auftrag (SendSecondTalkRequestNotice), der vor dem Versand erneut prüft.
 * - Sicherheitsprotokoll second_talk_request.* nur mit IDs und Anzahl, nie die Nachricht (Auflage 720).
 */
final class SecondTalkRequests
{
    public const MAX_MESSAGE = 1000;

    public const NOT_ELIGIBLE = 'Ein Zweitgespräch lässt sich nur anfragen, wenn die Eltern dem Zuteilungsentscheid 1 nicht zugestimmt haben.';

    public const STALE = 'Die Anfrage wurde inzwischen geändert. Bitte die Seite neu laden.';

    public const DONE = 'Die Anfrage ist bereits erledigt.';

    /** Sek-Schulhaus des Kindes: Einteilung, sonst Regel (nur aktive Schulhäuser). */
    public static function houseOf(TransitionStudent $student): ?SecondarySchoolHouse
    {
        $assignment = SecondaryClassAssignment::query()->where('transition_student_id', $student->id)->first();
        if ($assignment !== null) {
            return SecondarySchoolHouse::query()->find($assignment->secondary_school_house_id);
        }
        $student->loadMissing(['transitionClass', 'round']);
        $school = $student->transitionClass?->sending_school_id;
        if ($school === null) {
            return null;
        }
        $house = SecondaryHouseRules::activeMap($student->round)[$school] ?? null;

        return $house !== null ? SecondarySchoolHouse::query()->find($house) : null;
    }

    /** @return Collection<int, User> zuständige Schulleitungen; leer = Verwaltung Sek */
    public static function heads(TransitionStudent $student): Collection
    {
        $house = self::houseOf($student);
        /** @var Collection<int, User> $none */
        $none = new Collection;

        return $house !== null ? SecondarySchoolHouseHeads::for($house) : $none;
    }

    /** @return Collection<int, User> Verwaltung Sek: aktive Konten mit second_talks.write und placement_decisions.read_sensitive */
    public static function office(): Collection
    {
        return User::query()->whereNull('disabled_at')->orderBy('name')->orderBy('id')->get()
            ->filter(fn (User $u): bool => self::canHandle($u))->values();
    }

    public static function canHandle(User $user): bool
    {
        return $user->disabled_at === null
            && Gate::forUser($user)->allows('second_talks.write')
            && Gate::forUser($user)->allows('placement_decisions.read_sensitive');
    }

    /** @return Collection<int, User> Empfänger:innen: zuständige Schulleitungen, sonst Verwaltung Sek */
    public static function recipients(TransitionStudent $student): Collection
    {
        $heads = self::heads($student);

        return $heads->isNotEmpty() ? $heads : self::office();
    }

    /**
     * Sieht dieses Konto die Anfrage? Eine Schulleitung sieht nur Anfragen ihres Schulhauses und solche ohne zuständige
     * Schulleitung (Rückfall auf die Verwaltung); andere Konten mit dem Recht sehen alle (Auflage 718).
     */
    public static function visibleTo(User $user, TransitionStudent $student): bool
    {
        if (! self::canHandle($user)) {
            return false;
        }
        if ($user->role !== SecondarySchoolHouseHeads::ROLE) {
            return true;
        }
        $heads = self::heads($student);

        return $heads->isEmpty() || $heads->contains('id', $user->id);
    }

    /**
     * Anfragen der Einschulung, die das Konto sieht, nach Name des Kindes.
     *
     * @return BaseCollection<int, SecondTalkRequest>
     */
    public static function forUser(User $user, TransitionRound $round): BaseCollection
    {
        $requests = SecondTalkRequest::query()->where('transition_round_id', $round->id)
            ->with(['student.transitionClass.school', 'student.transitionClass.teachers', 'student.placementDecisions', 'student.secondTalkPlan'])
            ->get();
        $requests->each(fn (SecondTalkRequest $r) => $r->student->setRelation('round', $round));

        return $requests->filter(fn (SecondTalkRequest $r): bool => self::visibleTo($user, $r->student))
            ->sortBy(fn (SecondTalkRequest $r): string => mb_strtolower($r->student->family_name.'|'.$r->student->given_name))
            ->values()->toBase();
    }

    /** Status: done, planned (Planung mit Termin bzw. Lehrperson), open; cancelled, wenn die Anfrage nicht mehr gilt. */
    public static function status(SecondTalkRequest $request): string
    {
        $student = $request->student;
        if ($request->done_at !== null) {
            return 'done';
        }
        if (! SecondTalkPlanning::applies($student)) {
            return 'cancelled';
        }

        return $student->secondTalkPlan !== null ? 'planned' : 'open';
    }

    /**
     * Anfrage stellen bzw. Nachricht ändern (Klassenlehrperson). Die Prüfung «eigene Klasse» (BOLA) macht der Aufrufer.
     *
     * @return array{request: SecondTalkRequest, created: bool, recipients: int}
     *
     * @throws ValidationException nicht zulässig, Frist abgelaufen, erledigt oder veraltet
     */
    public function submit(TransitionStudent $student, string $message, int $version): array
    {
        RoundLock::assertWritable($student->round, 'second_talk_request');
        $deadline = Deadline::forStudent($student);
        if (Deadline::passed($deadline)) {
            throw ValidationException::withMessages(['second_talk_request' => Deadline::lockedMessage($deadline)]);
        }
        try {
            [$request, $created] = DB::transaction(function () use ($student, $message, $version): array {
                /** @var TransitionStudent|null $fresh */
                $fresh = TransitionStudent::query()->whereKey($student->id)->lockForUpdate()->first();
                if ($fresh === null) {
                    throw ValidationException::withMessages(['second_talk_request' => 'Das Kind gibt es nicht mehr.']);
                }
                $fresh->load('placementDecisions');
                if (! SecondTalkPlanning::applies($fresh)) {
                    throw ValidationException::withMessages(['second_talk_request' => self::NOT_ELIGIBLE]);
                }
                $request = SecondTalkRequest::query()->where('transition_student_id', $fresh->id)->lockForUpdate()->first();
                $created = $request === null;
                if ($request === null) {
                    if ($version !== 0) {
                        throw ValidationException::withMessages(['lock_version' => self::STALE]);
                    }
                    $request = new SecondTalkRequest;
                    $request->forceFill([
                        'transition_round_id' => $fresh->transition_round_id,
                        'transition_student_id' => $fresh->id,
                        'requested_at' => now(),
                        'lock_version' => 1,
                    ]);
                } else {
                    $request->assertLockVersion($version);
                    if ($request->done_at !== null) {
                        throw ValidationException::withMessages(['second_talk_request' => self::DONE]);
                    }
                }
                $request->forceFill(['message' => $message])->save();

                return [$request, $created];
            });
        } catch (StaleModel|UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['lock_version' => self::STALE]);
        }
        $recipients = 0;
        if ($created) {
            $recipients = $this->notify($request, $student);
        }
        SecurityLog::record($created ? 'second_talk_request.created' : 'second_talk_request.updated', Organization::id(), [
            'request_id' => $request->id,
            'student_id' => $student->id,
            'round_id' => $student->transition_round_id,
            'recipients' => $recipients,
        ]);

        return ['request' => $request, 'created' => $created, 'recipients' => $recipients];
    }

    /**
     * «erledigt» setzen oder zurücknehmen (Schulleitung bzw. Verwaltung Sek). Sichtbarkeit prüft der Aufrufer.
     *
     * @throws ValidationException veraltet oder Einschulung abgeschlossen
     */
    public function markDone(SecondTalkRequest $request, bool $done, int $version): void
    {
        $request->loadMissing('student.round');
        RoundLock::assertWritable($request->student->round, 'second_talk_request');
        try {
            DB::transaction(function () use ($request, $done, $version): void {
                /** @var SecondTalkRequest $fresh */
                $fresh = SecondTalkRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
                $fresh->assertLockVersion($version);
                $fresh->forceFill(['done_at' => $done ? now() : null])->save();
            });
        } catch (StaleModel) {
            throw ValidationException::withMessages(['lock_version' => self::STALE]);
        }
        SecurityLog::record($done ? 'second_talk_request.done' : 'second_talk_request.reopened', Organization::id(), [
            'request_id' => $request->id,
            'student_id' => $request->transition_student_id,
            'round_id' => $request->transition_round_id,
        ]);
    }

    /** Mitteilung an die Empfänger:innen in die Warteschlange (ohne Personendaten). */
    private function notify(SecondTalkRequest $request, TransitionStudent $student): int
    {
        $recipients = self::recipients($student);
        foreach ($recipients as $user) {
            SendSecondTalkRequestNotice::dispatch($request->id, $request->organization_id, $user->id);
        }
        if ($recipients->isNotEmpty()) {
            SecondTalkRequest::query()->whereKey($request->id)->toBase()->update(['notified_at' => now()]);
        }

        return $recipients->count();
    }
}
