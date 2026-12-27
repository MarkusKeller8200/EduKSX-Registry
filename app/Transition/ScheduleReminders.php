<?php

namespace App\Transition;

use App\Access\AccountRights;
use App\Jobs\SendScheduleReminder;
use App\Models\TransitionRound;
use App\Models\User;
use App\Transition\Assistant\Assistant;
use App\Transition\Assistant\StepRegistry;
use App\Transition\Assistant\StepState;
use App\Transition\Overview\ScheduleSteps;
use App\Transition\Process\RoundSchedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Erinnerung der Verwaltung Sek vor Fristablauf (#668, Entscheid Projektverantwortliche:r 27.12.2026, Auflagen 1809, 1810):
 * eine Mail an die verantwortliche Person Administration (#571), so viele Tage vor der Frist wie bei den Klassenlehrpersonen
 * (`reminder_days_before`), mit allen Fristen, deren Schritt im Ablauf noch offen ist. Je Frist und Datum höchstens einmal;
 * eine verschobene Frist zählt neu.
 */
final class ScheduleReminders
{
    public function __construct(
        private readonly Assistant $assistant,
        private readonly StepRegistry $registry,
    ) {}

    /** Automatischer Lauf für eine Einschulung: Wurde erinnert? */
    public function sendDue(TransitionRound $round, ?Carbon $now = null): bool
    {
        $now ??= now();

        return DB::transaction(function () use ($round, $now): bool {
            // Sperre und frischer Stand: kein doppelter Versand bei zwei Läufen, keine inzwischen verschobene Frist
            $round = TransitionRound::query()->lockForUpdate()->find($round->id);
            $contact = $round === null ? null : self::recipient($round);
            if ($round === null || $contact === null || $round->reminder_days_before === null) {
                return false;
            }
            $sent = $round->schedule_reminders ?? [];
            $due = array_filter(
                array_column($this->due($round, $contact, $now), 'date', 'key'),
                fn (string $date, string $key): bool => ($sent[$key] ?? null) !== $date, ARRAY_FILTER_USE_BOTH,
            );
            if ($due === []) {
                return false;
            }
            // ohne lock_version: Der Vermerk des Zeitplans soll keine offene Bearbeitung stören
            TransitionRound::query()->whereKey($round->id)->toBase()
                ->update(['schedule_reminders' => json_encode($due + $sent, JSON_THROW_ON_ERROR)]);
            SendScheduleReminder::dispatch($round->id, $round->organization_id, $contact->id, $due)->afterCommit();

            return true;
        });
    }

    /**
     * Verantwortliche Person, wenn die Einschulung offen und nicht gesperrt ist (Auflage 1534) und das Konto benutzbar und weiterhin
     * berechtigt ist; Testpersonen erhalten keine Mail. Bei Rollen aus EduKSX-Ident genügt ein nicht gesperrtes Konto (Auflage 1809).
     */
    public static function recipient(TransitionRound $round): ?User
    {
        $contact = $round->isAccessible() ? User::query()->find($round->administration_contact_id) : null;

        return $contact !== null && $contact->isInUse() && ! $contact->is_test_persona
            && AccountRights::stillHas($contact, AccountRights::has($contact, 'transition_rounds.read')) ? $contact : null;
    }

    /**
     * Nahe Fristen, deren Schritt noch offen ist. Fragt nur die Schritte dieser Fristen; keiner davon braucht ein Recht mit
     * erhöhtem Schutz, es entsteht also kein Zugriff im Namen der Person.
     *
     * @return list<array{key: string, label: string, date: string}>
     */
    private function due(TransitionRound $round, User $contact, Carbon $now): array
    {
        $snapshot = $this->assistant->snapshot($round, $contact);
        $steps = [];
        foreach ($this->registry->steps() as $step) {
            $steps[$step->key()] = $step;
        }

        return array_values(array_filter(RoundSchedule::chronological($round), function (array $entry) use ($round, $steps, $snapshot, $now): bool {
            $step = $steps[ScheduleSteps::dueStep($entry['key']) ?? ''] ?? null;
            $date = Carbon::parse($entry['date']);

            return $step !== null && ! Deadline::passed($date, $now)
                && $now->greaterThanOrEqualTo($date->copy()->subDays((int) $round->reminder_days_before)->startOfDay())
                && in_array($step->state($snapshot), [StepState::Open, StepState::Running], true);
        }));
    }
}
