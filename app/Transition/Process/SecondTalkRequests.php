<?php

namespace App\Transition\Process;

use App\Access\AccountRights;
use App\Access\HouseScope;
use App\Access\Ident\IdentRoles;
use App\Access\RoleModel;
use App\Access\RoleRequests;
use App\Jobs\SendSecondTalkRequestNotice;
use App\Models\SecondaryClassAssignment;
use App\Models\SecondarySchoolHouse;
use App\Models\SecondarySchoolHouseHead;
use App\Models\SecondTalkPlan;
use App\Models\SecondTalkRequest;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Support\Organization;
use App\Support\RegistrySettings;
use App\Transition\ClassAssignment\SecondaryHouseRules;
use App\Transition\ClassAssignment\SecondarySchoolHouseHeads;
use App\Transition\Deadline;
use App\Transition\Handover\HandoverConsent;
use App\Transition\RoundLock;
use EduKSX\Core\Access\LocalStanding;
use EduKSX\Core\Eloquent\StaleModel;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection as BaseCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Anfrage der Klassenlehrperson für ein Zweitgespräch und Weiterleitung an die zuständige Schulleitung (#229,
 * Kontrollpunkte 22 und 23, Auflagen 715–722):
 *
 * - Nur für Kinder mit ZE1 «nicht einverstanden», die eintreten (wie SecondTalkPlanning::applies), vor Ablauf der Frist
 *   und in offener Einschulung. Eine Anfrage je Kind; die Nachricht lässt sich ändern, solange die Anfrage offen ist.
 * - Zuständig ist die Schulleitung des Sek-Schulhauses des Kindes: zuerst aus der Einteilung (#31), sonst aus der Regel
 *   Primarschulhaus → Sek-Schulhaus (#223). Ohne Schulhaus oder ohne aktive Schulleitung dort: die Verwaltung Sek, das
 *   heisst alle aktiven Konten mit second_talks.write und placement_decisions.read_sensitive, die diese Rechte nicht nur
 *   als Schulleitung haben, und die Funktionsadresse der Verwaltung (Auflage 717, #439). Die
 *   Zuständigkeit wird bei jeder Anzeige neu bestimmt; gespeichert wird kein Schulhaus.
 * - Speichert die Klassenlehrperson im ZE1 «nicht einverstanden», entsteht die Anfrage ohne weiteren Klick und ohne
 *   Nachricht (automatic, #703, Auflage 1915); die Mitteilung geht verzögert und nur, wenn die Uneinigkeit dann noch gilt.
 *   Stimmen die Eltern danach zu, wird eine Anfrage ohne Nachricht und ohne Planung gelöscht.
 * - Mitteilung nur beim ersten Absenden, ohne Personendaten, mit Link auf die Übersicht der Anfragen (Anmeldung nötig,
 *   kein Zugangslink; Auflage 719), je Konto ein Auftrag (SendSecondTalkRequestNotice), der vor dem Versand erneut prüft.
 * - Sicherheitsprotokoll second_talk_request.* nur mit IDs und Anzahl, nie die Nachricht (Auflage 720).
 */
final class SecondTalkRequests
{
    public const MAX_MESSAGE = 1000;

    /** Verzögerung der Mitteilung einer automatischen Anfrage: Eine Korrektur kurz nach dem Speichern löst keine Mail aus. */
    public const AUTOMATIC_NOTICE_DELAY_MINUTES = 10;

    public const NOT_ELIGIBLE = 'Ein Zweitgespräch lässt sich nur anfragen, wenn die Eltern dem Zuteilungsentscheid 1 nicht zugestimmt haben.';

    public const STALE = 'Die Anfrage wurde inzwischen geändert. Bitte die Seite neu laden.';

    public const DONE = 'Die Anfrage ist bereits erledigt.';

    public const PLANNED = 'Das Zweitgespräch ist bereits geplant. Die Anfrage lässt sich nicht mehr ändern.';

    /**
     * Vorgeladene Zuständigkeit einer Einschulung (Review: keine Abfragen je Anfrage): Einteilungen (Kind → Schulhaus),
     * Regeln, Schulhäuser und die aktiven Schulleitungen der aktiven Schulhäuser.
     *
     * @return array{assign: array<string, string>, rules: array<string, string>, houses: array<string, SecondarySchoolHouse>, heads: array<string, Collection<int, User>>}
     */
    public static function context(TransitionRound $round): array
    {
        /** @var array<string, string> $assign */
        $assign = SecondaryClassAssignment::query()
            ->whereIn('transition_student_id', TransitionStudent::query()->where('transition_round_id', $round->id)->select('id'))
            ->pluck('secondary_school_house_id', 'transition_student_id')->all();
        $houses = SecondarySchoolHouse::query()->get()->keyBy('id')->all();
        $active = array_keys(array_filter($houses, fn (SecondarySchoolHouse $house): bool => $house->archived_at === null));
        $links = SecondarySchoolHouseHead::query()->whereIn('secondary_school_house_id', $active)
            ->get(['secondary_school_house_id', 'user_id']);
        $users = AccountRights::schoolHeads()->whereIn('id', $links->pluck('user_id')->unique()->values()->all())->get();
        $heads = [];
        foreach ($links->groupBy('secondary_school_house_id') as $house => $rows) {
            $ids = $rows->pluck('user_id')->all();
            $heads[(string) $house] = $users->filter(fn (User $u): bool => in_array($u->id, $ids, true))->values();
        }

        return ['assign' => $assign, 'rules' => SecondaryHouseRules::map($round), 'houses' => $houses, 'heads' => $heads];
    }

    /**
     * Sek-Schulhaus des Kindes: Einteilung, sonst Regel. Ein archiviertes gilt als bestimmt, aber ohne Schulleitung (#439 R1).
     *
     * @param  array{assign: array<string, string>, rules: array<string, string>, houses: array<string, SecondarySchoolHouse>, heads: array<string, Collection<int, User>>}|null  $context
     */
    public static function houseOf(TransitionStudent $student, ?array $context = null): ?SecondarySchoolHouse
    {
        $student->loadMissing('transitionClass');
        if ($context === null) {
            $student->loadMissing('round');
            $context = self::context($student->round);
        }
        $school = $student->transitionClass?->sending_school_id;
        $house = $context['assign'][$student->id] ?? ($school !== null ? ($context['rules'][$school] ?? null) : null);

        return $house !== null ? ($context['houses'][$house] ?? null) : null;
    }

    /**
     * @param  array{assign: array<string, string>, rules: array<string, string>, houses: array<string, SecondarySchoolHouse>, heads: array<string, Collection<int, User>>}|null  $context
     * @return Collection<int, User> aktive Schulleitungen des Schulhauses; leer = Verwaltung Sek
     */
    public static function headsOfHouse(?SecondarySchoolHouse $house, ?array $context = null): Collection
    {
        if ($house === null) {
            /** @var Collection<int, User> $none */
            $none = new Collection;

            return $none;
        }
        if ($context === null) {
            return $house->archived_at === null ? SecondarySchoolHouseHeads::for($house) : new Collection;
        }
        /** @var Collection<int, User> $none */
        $none = new Collection;

        return $context['heads'][$house->id] ?? $none;
    }

    /**
     * @param  array{assign: array<string, string>, rules: array<string, string>, houses: array<string, SecondarySchoolHouse>, heads: array<string, Collection<int, User>>}|null  $context
     * @return Collection<int, User> zuständige Schulleitungen; leer = Verwaltung Sek
     */
    public static function heads(TransitionStudent $student, ?array $context = null): Collection
    {
        if ($context === null) {
            $student->loadMissing('round');
            $context = self::context($student->round);
        }

        return self::headsOfHouse(self::houseOf($student, $context), $context);
    }

    /** @return Collection<int, User> Verwaltung Sek: aktive Konten mit beiden Rechten, nicht nur aus der Funktion Schulleitung */
    public static function office(): Collection
    {
        return User::query()->inUse()->orderBy('name')->orderBy('id')->get()
            ->filter(fn (User $u): bool => self::canHandle($u) && ! self::onlyHead($u))->values();
    }

    private static function onlyHead(User $user): bool
    {
        return RoleModel::onlySchoolHead($user, 'second_talks.write') || RoleModel::onlySchoolHead($user, 'placement_decisions.read_sensitive');
    }

    public static function canHandle(User $user): bool
    {
        return AccountRights::has($user, 'second_talks.write') && AccountRights::has($user, 'placement_decisions.read_sensitive');
    }

    /**
     * Erhält dieses Konto die Mitteilung noch? Rollen aus Ident sind ausserhalb der eigenen Sitzung unbekannt: Dann genügt,
     * dass die Schulleitung noch zuständig und nicht gesperrt ist. Die Mail enthält nur einen Link (#432 R15).
     */
    public static function notifies(User $user, TransitionStudent $student): bool
    {
        return AccountRights::managedInIdent($user)
            ? AccountRights::stillHas($user, false) && self::heads($student)->contains('id', $user->id)
            : self::visibleTo($user, $student);
    }

    /** Funktionsadresse neben den Konten: der Schulleitung, ohne zuständige Schulleitung der Verwaltung, soweit gesetzt (1386) */
    public static function address(TransitionStudent $student): ?string
    {
        return (self::heads($student)->isEmpty() ? self::officeAddress() : null) ?? RoleRequests::schoolHeadAddress();
    }

    private static function officeAddress(): ?string
    {
        $office = RegistrySettings::officeEmail();

        return filter_var($office, FILTER_VALIDATE_EMAIL) !== false ? $office : null;
    }

    /** @return Collection<int, User> Empfänger:innen: zuständige Schulleitungen, sonst Verwaltung Sek */
    public static function recipients(TransitionStudent $student): Collection
    {
        $heads = self::heads($student);

        if ($heads->isNotEmpty()) {
            return $heads;
        }
        $office = self::office();

        // niemand in der Verwaltung und keine Adresse: wer das Kind sonst sieht, sonst bliebe die Anfrage unbemerkt
        return $office->isNotEmpty() || self::officeAddress() !== null ? $office
            : User::query()->inUse()->orderBy('name')->orderBy('id')->get()->filter(fn (User $u): bool => self::visibleTo($u, $student))->values();
    }

    /**
     * Sieht dieses Konto die Anfrage? Eine Schulleitung nur zu Kindern ihres Schulhauses und solchen ohne Schulhaus; andere Konten
     * mit dem Recht sehen alle (Auflage 718, #439).
     */
    public static function visibleTo(User $user, TransitionStudent $student): bool
    {
        return HouseScope::has($user, $student, 'second_talks.write', 'placement_decisions.read_sensitive');
    }

    /**
     * Anfragen der Einschulung, die das Konto sieht, nach Name des Kindes.
     *
     * @return BaseCollection<int, SecondTalkRequest>
     */
    public static function forUser(User $user, TransitionRound $round): BaseCollection
    {
        if (! self::canHandle($user)) {
            return new BaseCollection;
        }
        $sight = HouseScope::sight($user, 'second_talks.write', 'placement_decisions.read_sensitive');
        $requests = SecondTalkRequest::query()->where('transition_round_id', $round->id)
            ->when($sight->limited(), fn (Builder $q) => $q->whereIn('transition_student_id', $sight->idsIn($round->id)))
            ->with(['student.transitionClass.school', 'student.transitionClass.teachers', 'student.placementDecisions', 'student.secondTalkPlan'])
            ->get();
        $requests->each(fn (SecondTalkRequest $r) => $r->student->setRelation('round', $round));

        return $requests->sortBy(fn (SecondTalkRequest $r): string => mb_strtolower($r->student->family_name.'|'.$r->student->given_name))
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
    public function submit(TransitionStudent $student, ?string $message, int $version): array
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
                    // geplant: Nachricht nicht mehr änderbar (wie die Oberfläche)
                    if (SecondTalkPlan::query()->where('transition_student_id', $fresh->id)->exists()) {
                        throw ValidationException::withMessages(['second_talk_request' => self::PLANNED]);
                    }
                }
                $request->forceFill(['message' => HandoverConsent::collects($student) ? $message : null])->save();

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
     * Anfrage dem Stand des ZE1 nachführen, nach jedem Speichern und Abschliessen durch die Klassenlehrperson (#703,
     * Auflage 1915). Eigene Klasse und Frist prüft der Aufrufer vor dem Speichern: Nach einer Zustimmung gilt wieder die
     * frühere Frist ZE1, die Anfrage muss trotzdem entfallen.
     *
     * @return array{change: 'created'|'withdrawn'|null, recipients: int}
     */
    public function automatic(TransitionStudent $student): array
    {
        $none = ['change' => null, 'recipients' => 0];
        if ($student->round->isClosed()) {
            return $none;
        }
        try {
            [$change, $request, $notify] = DB::transaction(function () use ($student): array {
                /** @var TransitionStudent|null $fresh */
                $fresh = TransitionStudent::query()->whereKey($student->id)->lockForUpdate()->first();
                if ($fresh === null) {
                    return [null, null, false];
                }
                $fresh->load('placementDecisions');
                $applies = SecondTalkPlanning::applies($fresh);
                $request = SecondTalkRequest::query()->where('transition_student_id', $fresh->id)->lockForUpdate()->first();
                $untouched = $request?->done_at === null && ! SecondTalkPlan::query()->where('transition_student_id', $fresh->id)->exists();
                if ($request === null) {
                    // bereits geplant: keine Anfrage mehr nötig
                    if (! $applies || ! $untouched) {
                        return [null, null, false];
                    }
                    $request = new SecondTalkRequest;
                    $request->forceFill([
                        'transition_round_id' => $fresh->transition_round_id,
                        'transition_student_id' => $fresh->id,
                        'requested_at' => now(),
                        'lock_version' => 1,
                    ])->save();

                    return ['created', $request, true];
                }
                if (! $applies && $untouched && $request->message === null) {
                    $request->delete();

                    return ['withdrawn', $request, false];
                }

                // Mitteilung ging nicht hinaus, weil die Uneinigkeit in der Zwischenzeit nicht galt: jetzt nachholen
                return [null, $request, $applies && $untouched && $request->notified_at === null];
            });
        } catch (UniqueConstraintViolationException) {
            return $none;   // gleichzeitig von Hand angefragt
        }
        if ($request === null) {
            return $none;
        }
        $recipients = $notify ? $this->notify($request, $student, self::AUTOMATIC_NOTICE_DELAY_MINUTES) : 0;
        if ($change !== null) {
            SecurityLog::record('second_talk_request.'.$change, Organization::id(), [
                'request_id' => $request->id,
                'student_id' => $student->id,
                'round_id' => $student->transition_round_id,
                'automatic' => true,
                'recipients' => $recipients,
            ]);
        }

        return ['change' => $change, 'recipients' => $recipients];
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
                // die Nachricht galt nur dem Zweitgespräch (#1081)
                $fresh->forceFill(['done_at' => $done ? now() : null] + ($done ? ['message' => null] : []))->save();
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

    /**
     * Gilt die Uneinigkeit beim Versand noch (#703, Auflage 1916)? Sonst zählt die Mitteilung als nicht gesendet, damit
     * automatic() sie nachholt, falls sie später wieder gilt. Mit Sperre auf das Kind, weil die Klassenlehrperson
     * gleichzeitig speichern kann.
     */
    public static function stillApplies(SecondTalkRequest $request): bool
    {
        return DB::transaction(function () use ($request): bool {
            /** @var TransitionStudent|null $student */
            $student = TransitionStudent::query()->whereKey($request->transition_student_id)->lockForUpdate()->first();
            if ($student !== null && SecondTalkPlanning::applies($student->load('placementDecisions'))) {
                return true;
            }
            // ohne Modell: kein neuer Stand (lock_version) und keine Historie für diesen Vermerk
            SecondTalkRequest::query()->whereKey($request->id)->toBase()->update(['notified_at' => null]);

            return false;
        });
    }

    /** Mitteilung an die Empfänger:innen in die Warteschlange (ohne Personendaten). */
    private function notify(SecondTalkRequest $request, TransitionStudent $student, int $delayMinutes = 0): int
    {
        $recipients = self::recipients($student);
        $delay = $delayMinutes > 0 ? now()->addMinutes($delayMinutes) : null;
        foreach ($recipients as $user) {
            SendSecondTalkRequestNotice::dispatch($request->id, $request->organization_id, $user->id)->delay($delay);
        }
        // Rollen aus Ident kennt nur die Sitzung der Person: Hat keine Schulleitung eine bekannte Rolle, geht die Mitteilung auch an deren Adresse
        // (1386). Ohne zuständige Schulleitung geht sie auch an die Adresse der Verwaltung (717)
        $known = $recipients->contains(fn (User $user): bool => ! LocalStanding::isLinked($user->id));
        $responsible = self::heads($student)->isNotEmpty();
        $address = (! $responsible && self::officeAddress() !== null) || (! $known && IdentRoles::enabled()) || $recipients->isEmpty() ? self::address($student) : null;
        $address = $recipients->contains('email', $address) ? null : $address;
        if ($address !== null) {
            SendSecondTalkRequestNotice::dispatch($request->id, $request->organization_id, null)->delay($delay);
        }
        if ($recipients->isNotEmpty() || $address !== null) {
            SecondTalkRequest::query()->whereKey($request->id)->toBase()->update(['notified_at' => now()]);
        }

        return $recipients->count() + ($address !== null ? 1 : 0);
    }
}
