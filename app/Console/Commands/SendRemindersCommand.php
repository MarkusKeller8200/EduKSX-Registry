<?php

namespace App\Console\Commands;

use App\Models\TransitionRound;
use App\Transition\Reminders;
use App\Transition\RoundStatus;
use Illuminate\Console\Command;

/**
 * Erinnerungen an Klassenlehrpersonen mit offenen Formularen vor der Frist (Story G2, #20). Läuft täglich
 * (routes/console.php); Zeitpunkt je Einschulung über `reminder_days_before`.
 */
class SendRemindersCommand extends Command
{
    protected $signature = 'registry:erinnerungen';

    protected $description = 'Erinnerungen an Klassenlehrpersonen mit offenen Formularen vor der Frist senden';

    public function handle(Reminders $reminders): int
    {
        $sent = 0;
        TransitionRound::query()->where('status', RoundStatus::Open->value)->whereNotNull('reminder_days_before')->get()
            ->each(function (TransitionRound $round) use ($reminders, &$sent): void {
                $sent += $reminders->sendDue($round);
            });
        $this->info("Erinnerungen versandt: {$sent}.");

        return self::SUCCESS;
    }
}
