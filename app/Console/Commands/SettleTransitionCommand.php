<?php

namespace App\Console\Commands;

use App\Console\Concerns\RunsForOrganization;
use App\Transition\TransitionDelivery;
use Illuminate\Console\Command;

/** Einen Abschluss, den EduKSX-Ident nach 12 Monaten nicht bestätigt hat, von Hand erledigen (#510, Auflage 1512). */
class SettleTransitionCommand extends Command
{
    use RunsForOrganization;

    protected $signature = 'registry:uebertritt-erledigen 
        {einschulung : ID der Einschulung oder, wenn sie gelöscht ist, des Übertritts}
        {--in-ident-geprueft : Das Ende der Zugänge in EduKSX-Ident ist geprüft}
        {--organization= : Schule, wenn die Installation mehrere hat}';

    protected $description = 'Ausstehenden Abschluss eines Übertritts nach 12 Monaten von Hand erledigen';

    public function handle(): int
    {
        return $this->forOrganization($this->settle(...));
    }

    private function settle(): int
    {
        if (! $this->option('in-ident-geprueft')) {
            $this->error('Bitte zuerst in EduKSX-Ident prüfen, dass zu diesem Übertritt keine Zuweisung mehr gilt, dann mit --in-ident-geprueft wiederholen.');

            return self::FAILURE;
        }
        if (! TransitionDelivery::settle((string) $this->argument('einschulung'))) {
            $this->error('Kein Abschluss dieser Einschulung, der seit '.TransitionDelivery::SETTLE_MONTHS.' Monaten aussteht.');

            return self::FAILURE;
        }
        $this->info('Der Abschluss ist erledigt und im Sicherheitsprotokoll festgehalten. Bitte im Betrieb festhalten, wer das Ende in EduKSX-Ident geprüft hat.');

        return self::SUCCESS;
    }
}
