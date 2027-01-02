<?php

namespace App\Transition;

use App\Access\HouseSight;
use App\Jobs\SendTransitionMail;
use App\Mail\ParentAddressNoticeMail;
use App\Mail\QueryNoticeMail;
use App\Mail\ReminderMail;
use App\Mail\SignatureReminderMail;
use App\Mail\TaskReminderMail;
use App\Models\AccessLink;
use App\Models\EmailDispatch;
use App\Models\ParentAccess;
use App\Models\ParentReportItem;
use App\Models\TransitionClass;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Support\HashKey;
use App\Transition\Assistant\TeacherChecklist;
use App\Transition\Form\ReviewState;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Process\RoundSchedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Erinnerungen an Klassenlehrpersonen mit offenen Formularen (Story G2, #20).
 *
 * - Automatisch (täglich, `registry:erinnerungen`): ab `reminder_days_before` Tagen vor der Frist der noch offenen Kinder,
 *   höchstens einmal je Frist und Lehrperson.
 * - Von Hand durch die Verwaltung: sofort, höchstens einmal am selben Tag je Klasse und Lehrperson.
 *
 * Nur offene Einschulungen, nur Klassen mit Kindern ohne abgeschlossenes Formular, nur gültige und nicht gesperrte
 * Links, nur vor Fristende. Jede Erinnerung steht im Versandprotokoll (`email_dispatches`, Art «reminder»).
 */
final class Reminders
{
    /** Automatischer Lauf für eine Einschulung; gibt die Anzahl versandter Erinnerungen zurück. */
    public function sendDue(TransitionRound $round, ?Carbon $now = null): int
    {
        $now ??= now();
        if (! $round->isAccessible() || $round->reminder_days_before === null) {
            return 0;
        }
        $sent = 0;
        foreach ($this->classes($round) as $class) {
            $deadline = $this->nextDeadline($class, $now);
            if ($deadline === null) {
                continue;
            }
            $windowStart = $deadline->copy()->subDays($round->reminder_days_before)->startOfDay();
            if ($now->lessThan($windowStart)) {
                continue;
            }
            $sent += $this->remind($class, $deadline, $windowStart);
        }

        return $sent;
    }

    /** Sofort erinnern (Verwaltung), für eine Klasse oder alle Klassen der Einschulung. */
    public function sendNow(TransitionRound $round, ?TransitionClass $only = null, ?Carbon $now = null): int
    {
        $now ??= now();
        if (! $round->isAccessible()) {
            return 0;
        }
        $sent = 0;
        foreach ($this->classes($round, $only) as $class) {
            $deadline = $this->nextDeadline($class, $now);
            if ($deadline !== null) {
                $sent += $this->remind($class, $deadline, $now->copy()->startOfDay());
            }
        }

        return $sent;
    }

    /**
     * Früheste noch nicht abgelaufene Frist der Kinder ohne abgeschlossenes Formular; null, wenn keines offen ist.
     */
    public function nextDeadline(TransitionClass $class, Carbon $now): ?Carbon
    {
        $deadlines = $class->students
            // «nicht eintretend» (#67): keine Erinnerung
            ->filter(fn (TransitionStudent $s): bool => $s->not_entering_at === null && $s->form?->submitted_at === null)
            ->map(function (TransitionStudent $s) use ($class): Carbon {
                $s->setRelation('transitionClass', $class);

                return Deadline::forStudent($s);
            })
            ->reject(fn (Carbon $d): bool => Deadline::passed($d, $now))
            ->sortBy(fn (Carbon $d): int => $d->getTimestamp());

        return $deadlines->first();
    }

    /**
     * Erinnerung an fehlende Unterschriften der Eltern (#326, U69, Auflagen 1239, 1240), automatisch: ab
     * `reminder_days_before` Tagen vor «Unterschriften der Eltern bis», höchstens einmal je Frist, Klasse und Lehrperson.
     * Gibt die Anzahl versandter Erinnerungen zurück.
     */
    public function sendSignaturesDue(TransitionRound $round, ?Carbon $now = null): int
    {
        $now ??= now();
        $due = $round->signatures_due_on;
        if (! $round->isAccessible() || $round->reminder_days_before === null || $due === null || $now->greaterThan($due->copy()->endOfDay())) {
            return 0;
        }
        $windowStart = $due->copy()->subDays($round->reminder_days_before)->startOfDay();
        if ($now->lessThan($windowStart)) {
            return 0;
        }

        // dieselbe Sperre wie beim Versand von Hand, sonst gingen gleichzeitig zwei Erinnerungen hinaus (Auflage 2001)
        return DB::transaction(function () use ($round, $windowStart): int {
            TransitionRound::query()->whereKey($round->id)->lockForUpdate()->first();

            return $this->remindSignatures($round, null, $windowStart);
        });
    }

    /** Sofort an fehlende Unterschriften erinnern (Verwaltung), höchstens einmal am selben Tag je Klasse und Lehrperson. */
    public function sendSignaturesNow(TransitionRound $round, ?TransitionClass $only = null, ?Carbon $now = null): int
    {
        $now ??= now();
        $due = $round->signatures_due_on;
        if (! $round->isAccessible() || $due === null || $now->greaterThan($due->copy()->endOfDay())) {
            return 0;
        }

        return $this->remindSignatures($round, $only, $now->copy()->startOfDay());
    }

    /**
     * Sofort erinnern nach der Vorschau (#758, Auflage 2001): nur, wenn noch genau die gezeigten Zugänge an der Reihe sind, sonst geht
     * nichts hinaus. Die Einschulung ist dabei gesperrt, ein Doppelklick versendet nicht zweimal.
     *
     * @throws InvalidArgumentException
     */
    public function sendSignaturesExpected(TransitionRound $round, string $expected): int
    {
        return DB::transaction(function () use ($round, $expected): int {
            /** @var TransitionRound $locked */
            $locked = TransitionRound::query()->lockForUpdate()->findOrFail($round->id);
            $blocked = $this->signaturesBlocked($locked);
            if ($blocked !== null) {
                throw new InvalidArgumentException($blocked);
            }
            if (! hash_equals($this->signaturePreview($locked)['key'], $expected)) {
                throw new InvalidArgumentException('Seit der Vorschau hat sich etwas geändert. Es wurde nichts versendet. Bitte die Vorschau erneut öffnen.');
            }

            return $this->sendSignaturesNow($locked);
        });
    }

    /** Warum zurzeit keine Erinnerung an fehlende Unterschriften möglich ist; null = möglich. */
    public function signaturesBlocked(TransitionRound $round, ?Carbon $now = null): ?string
    {
        return match (true) {
            ! $round->isAccessible() => 'Erinnerungen gehen nur bei offener Einschulung.',
            $round->signatures_due_on === null => 'Bitte zuerst im Terminplan «Unterschriften der Eltern bis» setzen.',
            Deadline::passed($round->signatures_due_on, $now) => 'Die Frist für die Unterschriften ist vorbei. Setzen Sie im Terminplan eine neue Frist, um erneut zu erinnern.',
            default => null,
        };
    }

    /**
     * Vorschau der Erinnerung an fehlende Unterschriften (#758, Auflagen 2000, 2001): wer sie erhält, wer nicht und warum, und
     * die E-Mail an die erste Lehrperson. Keine Namen von Kindern, nur die Zahl je Klasse. `key` steht für genau diesen Stand.
     *
     * @return array{key: string, recipients: list<array{key: string, class: string, school: string, name: string, email: string, missing: int}>, excluded: list<array{key: string, class: string, school: string, name: string|null, missing: int, reason: 'no_link'|'reminded'}>, mail: array{subject: string, body: string}|null}
     */
    public function signaturePreview(TransitionRound $round): array
    {
        $recipients = [];
        $excluded = [];
        $state = [];
        $mail = null;
        // ohne möglichen Versand keine Namen und Adressen
        $classes = $this->signaturesBlocked($round) === null ? $this->signatureClasses($round) : [];
        foreach ($classes as $class) {
            $missing = $this->missingCount($class);
            if ($missing === 0) {
                continue;
            }
            $base = ['class' => $class->name, 'school' => $class->school->name, 'missing' => $missing];
            $links = $this->links($class, now()->startOfDay(), 'signature_reminder');
            if ($links['send'] === [] && $links['reminded'] === []) {
                $excluded[] = $base + ['key' => $class->id, 'name' => null, 'reason' => 'no_link'];
            }
            foreach ($links['reminded'] as $link) {
                $excluded[] = $base + ['key' => $link->id, 'name' => self::teacherName($link), 'reason' => 'reminded'];
            }
            foreach ($links['send'] as $link) {
                $recipients[] = $base + ['key' => $link->id, 'name' => self::teacherName($link), 'email' => $link->teacher->email];
                $state[] = $link->id.'|'.$link->teacher->email.'|'.$missing;
                $mail ??= $this->signatureMail($class, $link, $round->signatures_due_on ?? now(), $missing);
            }
        }
        sort($state);

        return [
            'key' => hash_hmac('sha256', 'signature-reminder|'.$round->signatures_due_on?->toDateString()."\n".implode("\n", $state), HashKey::get()),
            'recipients' => $recipients,
            'excluded' => $excluded,
            'mail' => $mail === null ? null : ['subject' => (string) $mail->envelope()->subject, 'body' => (string) ($mail->content()->with['body'] ?? '')],
        ];
    }

    /**
     * Fehlende Unterschriften je Klasse (#326): eingeteilte Kinder (nicht «nicht eintretend», nicht «nicht einzuteilen»)
     * ohne alle nötigen Unterschriften ausser der Rückseite, digital, vor Ort oder auf Papier (TeacherChecklist::signed,
     * Auflage 1240). Nur Zahlen, keine Namen.
     *
     * @return array<string, array{missing: int, total: int}> Klasse → Zahlen
     */
    public function missingSignatures(TransitionRound $round, HouseSight $sight): array
    {
        $counts = [];
        foreach ($this->signatureClasses($round, sight: $sight) as $class) {
            $counts[$class->id] = ['missing' => $this->missingCount($class), 'total' => $class->students->count()];
        }

        return $counts;
    }

    private function remindSignatures(TransitionRound $round, ?TransitionClass $only, Carbon $since): int
    {
        $sent = 0;
        foreach ($this->signatureClasses($round, $only) as $class) {
            $missing = $this->missingCount($class);
            if ($missing > 0) {
                $sent += $this->remind($class, $round->signatures_due_on ?? now(), $since, $missing, 'signature_reminder');
            }
        }

        return $sent;
    }

    private function missingCount(TransitionClass $class): int
    {
        return $class->students->reject(fn (TransitionStudent $s): bool => TeacherChecklist::signed($s))->count();
    }

    /**
     * Hinweis auf offene Rückfragen der Verwaltung (Schlusstest, Auflage 240), am Morgen danach und einmal je Stand: Weitere
     * Rückfragen lösen am nächsten Tag wieder eine Mail aus. Ohne Kind, Klasse und Grund.
     */
    public function sendQueriesDue(TransitionRound $round): int
    {
        if (! $round->isAccessible()) {
            return 0;
        }
        $sent = 0;
        foreach ($this->classes($round) as $class) {
            $latest = $class->students
                ->filter(fn (TransitionStudent $s): bool => $s->not_entering_at === null && ReviewState::of($s->form) === ReviewState::Query)
                ->max(fn (TransitionStudent $s): ?Carbon => $s->form?->reopened_at);
            if ($latest instanceof Carbon) {
                $sent += $this->remind($class, $round->submission_due_on, $latest, type: 'query_notice');
            }
        }

        return $sent;
    }

    /**
     * Hinweis auf neue E-Mail-Adressen von Eltern, welche die Schulverwaltung übernommen hat und die noch nicht bestätigt
     * sind (#723, Auflage 2152), am Morgen danach und einmal je Stand. Ohne Kind, Person und Adresse.
     */
    public function sendParentAddressesDue(TransitionRound $round): int
    {
        if (! $round->isAccessible() || $round->isReopened() || ! ParentAccessService::enabled()) {
            return 0;
        }
        $items = ParentReportItem::query()->where('transition_round_id', $round->id)
            ->where('field', 'email')->where('status', ParentReportItem::ACCEPTED)
            ->with(['guardian', 'student'])->get()
            ->filter(fn (ParentReportItem $i): bool => $i->guardian !== null && $i->student->not_entering_at === null);
        $accesses = ParentAccess::query()->whereIn('transition_guardian_id', $items->pluck('transition_guardian_id'))->get()->keyBy('transition_guardian_id');
        $latest = $items->filter(fn (ParentReportItem $i): bool => self::confirmable($i->guardian, $accesses->get($i->transition_guardian_id)))
            ->groupBy('student.transition_class_id')
            ->map(fn (Collection $group): ?Carbon => $group->max('decided_at'));
        $sent = 0;
        foreach ($latest->isEmpty() ? [] : $this->classes($round) as $class) {
            $at = $latest->get($class->id);
            if ($at instanceof Carbon) {
                $sent += $this->remind($class, $round->submission_due_on, $at, type: 'parent_new_address');
            }
        }

        return $sent;
    }

    /** Kann und muss die Klassenlehrperson für diese Person eine Bestätigung anfordern? */
    private static function confirmable(?TransitionGuardian $guardian, ?ParentAccess $access): bool
    {
        if ($guardian === null || $guardian->blocked() || ! ParentAccessService::validEmail($guardian->email)) {
            return false;
        }
        if ($access === null) {
            return true;
        }
        // für diese Adresse schon angefordert und noch gültig: Es liegt an den Eltern
        $requested = $access->confirm_expires_at?->isFuture() === true && $access->email_hash !== null
            && hash_equals($access->email_hash, ParentAccessService::emailHash((string) $guardian->email));

        return $access->no_access_at === null && $access->revoked_at === null && ! $requested && ! ParentAccessService::confirmed($access, $guardian);
    }

    /**
     * Erinnerung an die Termine vor den Formularen (Schlusstest): Gespräch zur voraussichtlichen Zuteilung und
     * Übertrittsempfehlung, wenn sie nahe sind und in der Klasse noch Kinder offen sind. Beide zusammen in einer Mail,
     * höchstens einmal je Fenster und Lehrperson; nur Zahlen, keine Namen. Gibt die Anzahl versandter Erinnerungen zurück.
     */
    public function sendTasksDue(TransitionRound $round, ?Carbon $now = null): int
    {
        $now ??= now();
        if (! $round->isAccessible() || $round->reminder_days_before === null) {
            return 0;
        }
        $near = [];
        $since = null;
        foreach (['preliminary_talk_due_on', 'assessment_due_on'] as $field) {
            $due = $round->{$field};
            $start = $due?->copy()->subDays($round->reminder_days_before)->startOfDay();
            if ($due !== null && ! Deadline::passed($due, $now) && $now->greaterThanOrEqualTo($start)) {
                $near[$field] = $due;
                $since = $since === null || $start->greaterThan($since) ? $start : $since;
            }
        }
        if ($since === null) {
            return 0;
        }
        $sent = 0;
        foreach ($this->classes($round) as $class) {
            $lines = [];
            foreach ($near as $field => $due) {
                $open = $class->students->filter(fn (TransitionStudent $s): bool => $s->not_entering_at === null && ! self::taskDone($s, $field))->count();
                if ($open > 0) {
                    $lines[] = '- '.$due->format('d.m.Y').': '.Str::chopEnd(RoundSchedule::FIELDS[$field], ' bis').' (offen: '.($open === 1 ? '1 Kind' : $open.' Kinder').')';
                }
            }
            if ($lines !== []) {
                $sent += $this->remind($class, $round->submission_due_on, $since, type: 'task_reminder', tasks: implode("\n", $lines));
            }
        }

        return $sent;
    }

    private static function taskDone(TransitionStudent $student, string $field): bool
    {
        // Mit der Abteilung im Zuteilungsentscheid 1 sind beide Termine erledigt; die provisorische Zuteilung wird nicht
        // gelesen (Auflagen 1102, 1830)
        return $student->placementDecisions->firstWhere('stage', 1)?->division !== null
            || ($field === 'preliminary_talk_due_on' && $student->form?->preliminary_talk_on !== null);
    }

    /** @return iterable<TransitionClass> Klassen mit den eingeteilten Kindern und allem für die Unterschrift */
    private function signatureClasses(TransitionRound $round, ?TransitionClass $only = null, ?HouseSight $sight = null): iterable
    {
        $sight ??= HouseSight::everyone();
        $query = $sight->classes(TransitionClass::query())->where('transition_round_id', $round->id)
            ->with(['school', 'students' => fn ($q) => $sight->students($q)->placeable()->with(['form', 'placementDecisions', 'signatureRequests', 'onsiteSignatures', 'round'])]);
        if ($only !== null) {
            $query->whereKey($only->id);
        }

        return $query->orderBy('name')->get()->each(fn (TransitionClass $c) => $c->setRelation('round', $round));
    }

    /** @return iterable<TransitionClass> */
    private function classes(TransitionRound $round, ?TransitionClass $only = null): iterable
    {
        $query = TransitionClass::query()->where('transition_round_id', $round->id)
            ->with(['school', 'students.form', 'students.placementDecisions']);
        if ($only !== null) {
            $query->whereKey($only->id);
        }

        return $query->orderBy('name')->get()->each(fn (TransitionClass $c) => $c->setRelation('round', $round));
    }

    /**
     * Erinnerung an jede Lehrperson der Klasse mit gültigem Link, sofern seit `$since` keine derselben Art an sie ging.
     * `$type` wählt die Mail; `$missing` gehört zu fehlenden Unterschriften (#326), `$tasks` zu nahen Terminen.
     */
    private function remind(TransitionClass $class, Carbon $deadline, Carbon $since, ?int $missing = null, string $type = 'reminder', string $tasks = ''): int
    {
        $sent = 0;
        foreach ($this->links($class, $since, $type)['send'] as $link) {
            $teacher = $link->teacher;
            DB::transaction(function () use ($class, $link, $teacher, $deadline, $type, $missing, $tasks): void {
                $dispatch = EmailDispatch::query()->create([
                    'transition_round_id' => $class->transition_round_id,
                    'access_link_id' => $link->id,
                    'message_type' => $type,
                    'recipient_email' => $teacher->email,
                    'status' => 'queued',
                ]);
                $name = self::teacherName($link);
                $invitedOn = self::invitedOn($link);
                $mail = match ($type) {
                    'query_notice' => new QueryNoticeMail($name, $invitedOn),
                    'parent_new_address' => new ParentAddressNoticeMail($name, $invitedOn),
                    'task_reminder' => new TaskReminderMail($name, $class->name, $class->school->name, $tasks, $invitedOn),
                    'signature_reminder' => $this->signatureMail($class, $link, $deadline, (int) $missing),
                    default => new ReminderMail($name, $class->name, $class->school->name, $deadline->format('d.m.Y'), $invitedOn),
                };
                SendTransitionMail::dispatch($dispatch->id, $dispatch->organization_id, $mail->signedBy($class->sending_municipality_id))->afterCommit();
            });
            $sent++;
        }

        return $sent;
    }

    /**
     * Gültige Zugänge der Klasse: noch zu erinnern oder seit `$since` schon mit derselben Art erinnert.
     *
     * @return array{send: list<AccessLink>, reminded: list<AccessLink>}
     */
    private function links(TransitionClass $class, Carbon $since, string $type): array
    {
        $result = ['send' => [], 'reminded' => []];
        $links = AccessLink::query()->where('transition_class_id', $class->id)
            ->whereNull('revoked_at')->whereNull('locked_at')->where('expires_at', '>', now())
            ->with('teacher')->get();
        foreach ($links as $link) {
            // gleiche Klasse und Lehrperson, auch über einen früheren Link (neu senden)
            $already = EmailDispatch::query()->where('message_type', $type)->where('created_at', '>=', $since)
                ->where(fn ($query) => $query->whereNull('error_code')->orWhere('error_code', '!=', 'skipped_stale'))   // überholt, nie gesendet (#1071)
                ->whereIn('access_link_id', AccessLink::query()->where('transition_class_id', $class->id)
                    ->where('transition_teacher_id', $link->transition_teacher_id)->select('id'))
                ->exists();
            $result[$already ? 'reminded' : 'send'][] = $link;
        }

        return $result;
    }

    /** Fehlende Unterschriften (#326): nur die Zahl, keine Namen von Kindern (Auflage 1239). */
    private function signatureMail(TransitionClass $class, AccessLink $link, Carbon $deadline, int $missing): SignatureReminderMail
    {
        return (new SignatureReminderMail(self::teacherName($link), $class->name, $class->school->name, $deadline->format('d.m.Y'), $missing, self::invitedOn($link)))
            ->signedBy($class->sending_municipality_id);
    }

    private static function teacherName(AccessLink $link): string
    {
        return trim($link->teacher->given_name.' '.$link->teacher->family_name);
    }

    private static function invitedOn(AccessLink $link): string
    {
        return ($link->sent_at ?? $link->created_at ?? now())->format('d.m.Y');
    }
}
