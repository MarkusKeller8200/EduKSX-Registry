<?php

namespace App\Transition;

use App\Jobs\SendTransitionMail;
use App\Mail\ReminderMail;
use App\Models\AccessLink;
use App\Models\EmailDispatch;
use App\Models\TransitionClass;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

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
        if ($round->status !== RoundStatus::Open || $round->reminder_days_before === null) {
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
        if ($round->status !== RoundStatus::Open) {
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

    /** Erinnerung an jede Lehrperson der Klasse mit gültigem Link, sofern seit `$since` keine an sie ging. */
    private function remind(TransitionClass $class, Carbon $deadline, Carbon $since): int
    {
        $links = AccessLink::query()->where('transition_class_id', $class->id)
            ->whereNull('revoked_at')->whereNull('locked_at')->where('expires_at', '>', now())
            ->with('teacher')->get();
        $sent = 0;
        foreach ($links as $link) {
            // gleiche Klasse und Lehrperson, auch über einen früheren Link (neu senden)
            $already = EmailDispatch::query()->where('message_type', 'reminder')->where('created_at', '>=', $since)
                ->whereIn('access_link_id', AccessLink::query()->where('transition_class_id', $class->id)
                    ->where('transition_teacher_id', $link->transition_teacher_id)->select('id'))
                ->exists();
            if ($already) {
                continue;
            }
            $teacher = $link->teacher;
            DB::transaction(function () use ($class, $link, $teacher, $deadline): void {
                $dispatch = EmailDispatch::query()->create([
                    'transition_round_id' => $class->transition_round_id,
                    'access_link_id' => $link->id,
                    'message_type' => 'reminder',
                    'recipient_email' => $teacher->email,
                    'status' => 'queued',
                ]);
                SendTransitionMail::dispatch($dispatch->id, $dispatch->organization_id, (new ReminderMail(
                    trim($teacher->given_name.' '.$teacher->family_name),
                    $class->name,
                    $class->school->name,
                    $deadline->format('d.m.Y'),
                    ($link->sent_at ?? $link->created_at ?? now())->format('d.m.Y'),
                ))->signedBy($class->sending_municipality_id))->afterCommit();
            });
            $sent++;
        }

        return $sent;
    }
}
