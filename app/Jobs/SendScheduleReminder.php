<?php

namespace App\Jobs;

use App\Jobs\Middleware\InOrganization;
use App\Mail\ScheduleReminderMail;
use App\Models\TransitionRound;
use App\Models\User;
use App\Transition\Deadline;
use App\Transition\Process\RoundSchedule;
use App\Transition\ScheduleReminders;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Erinnerung vor Fristablauf an die verantwortliche Person (#668). Der Auftrag trägt nur IDs und Daten der Fristen; Adresse,
 * Bezeichnungen und Link entstehen beim Ausführen (Domain des Mandanten). Ist die Einschulung inzwischen gesperrt oder
 * abgeschlossen (Auflage 1534), die Person ersetzt oder die Frist verschoben oder vorbei, geht nichts hinaus.
 */
final class SendScheduleReminder implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @param  array<string, string>  $deadlines Terminfeld → Datum */
    public function __construct(
        public readonly string $roundId,
        public readonly string $organizationId,
        public readonly string $contactId,
        public readonly array $deadlines,
    ) {}

    /** @return list<object> */
    public function middleware(): array
    {
        return [new InOrganization($this->organizationId)];
    }

    public function handle(): void
    {
        $round = TransitionRound::query()->inOrganization($this->organizationId)->find($this->roundId);
        $contact = $round === null ? null : ScheduleReminders::recipient($round);
        if ($round === null || ! $contact instanceof User || $contact->id !== $this->contactId) {
            return;
        }
        $lines = [];
        foreach (RoundSchedule::chronological($round) as $entry) {
            if (($this->deadlines[$entry['key']] ?? null) === $entry['date'] && ! Deadline::passed(Carbon::parse($entry['date']), now())) {
                $lines[] = '- '.Carbon::parse($entry['date'])->format('d.m.Y').': '.Str::chopEnd($entry['label'], ' bis');
            }
        }
        if ($lines === []) {
            return;
        }
        Mail::to($contact->email)->send(new ScheduleReminderMail(
            $contact->name, $round->name, implode("\n", $lines), route('verwaltung.terminplan', ['einschulung' => $round->id]),
        ));
    }

    /** Nicht zugestellt: Vermerk zurücknehmen, damit der nächste tägliche Lauf nochmals erinnert. */
    public function failed(?Throwable $exception): void
    {
        DB::transaction(function (): void {
            $round = TransitionRound::query()->inOrganization($this->organizationId)->lockForUpdate()->find($this->roundId);
            if ($round === null) {
                return;
            }
            $left = array_diff_assoc($round->schedule_reminders ?? [], $this->deadlines);
            TransitionRound::query()->inOrganization($this->organizationId)->whereKey($round->id)->toBase()
                ->update(['schedule_reminders' => $left === [] ? null : json_encode($left, JSON_THROW_ON_ERROR)]);
        });
    }
}
