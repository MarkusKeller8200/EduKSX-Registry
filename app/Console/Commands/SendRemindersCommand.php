<?php

namespace App\Console\Commands;

use App\Models\TransitionRound;
use App\Transition\Delivery\MunicipalityDeliveries;
use App\Transition\Reminders;
use App\Transition\RoundStatus;
use App\Transition\ScheduleReminders;
use Illuminate\Console\Command;
use Throwable;

/**
 * Erinnerungen an Klassenlehrpersonen mit offenen Formularen vor der Frist (Story G2, #20) und mit fehlenden
 * Unterschriften der Eltern vor «Unterschriften der Eltern bis» (#326), an Schulgemeinden mit fehlender Liste, dazu an die verantwortliche Person
 * Administration vor nahen Fristen (#668). Läuft täglich (routes/console.php); Zeitpunkt je Einschulung über
 * `reminder_days_before`.
 */
class SendRemindersCommand extends Command
{
    protected $signature = 'registry:erinnerungen';

    protected $description = 'Erinnerungen vor der Frist an Klassenlehrpersonen, Schulgemeinden und verantwortliche Personen senden';

    public function handle(Reminders $reminders, ScheduleReminders $schedule, MunicipalityDeliveries $deliveries): int
    {
        $sent = 0;
        $failed = false;
        foreach (TransitionRound::query()->where('status', RoundStatus::Open->value)->get() as $round) {
            // ohne «Erinnerung Tage vorher» gehen nur die Hinweise auf Rückfragen und neue Elternadressen hinaus; die übrigen prüfen das selbst
            $runs = [
                fn (): int => $reminders->sendDue($round),
                // offene Rückfragen der Verwaltung zu Formularen (Schlusstest)
                fn (): int => $reminders->sendQueriesDue($round),
                // neue E-Mail-Adressen von Eltern, die zu bestätigen sind (#723)
                fn (): int => $reminders->sendParentAddressesDue($round),
                // Termine vor den Formularen und fehlende Listen der Schulgemeinden (Schlusstest)
                fn (): int => $reminders->sendTasksDue($round),
                fn (): int => $deliveries->remindDue($round),
                // fehlende Unterschriften der Eltern (#326, U69)
                fn (): int => $reminders->sendSignaturesDue($round),
                // nahe Fristen an die verantwortliche Person (#668)
                fn (): int => $schedule->sendDue($round) ? 1 : 0,
            ];
            foreach ($runs as $run) {
                try {
                    $sent += $run();
                } catch (Throwable $e) {
                    // Ein Fehler hält die übrigen Erinnerungen nicht auf
                    report($e);
                    $failed = true;
                }
            }
        }
        $this->info("Erinnerungen versandt: {$sent}.");

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
