<?php

namespace App\Console\Commands;

use App\Transition\Delivery\DeliveredState;
use App\Transition\Delivery\DeliveryReviews;
use App\Transition\Delivery\MunicipalityDeliveries;
use Illuminate\Console\Command;

/**
 * Lieferungen der Primarschulgemeinden nach Ablauf der Frist schliessen: 30 Tage nach dem Liefertermin, spätestens am Stichtag
 * der Einschulung (#322, DB-Standard RS9, Auflage 1421). Läuft täglich (routes/console.php); gesperrt sind sie schon ab der Frist.
 */
class CloseExpiredDeliveriesCommand extends Command
{
    protected $signature = 'registry:lieferungen-abschliessen';

    protected $description = 'Lieferungen der Gemeinden nach Ablauf der Frist schliessen';

    public function handle(MunicipalityDeliveries $deliveries): int
    {
        $this->info('Geschlossene Lieferungen: '.$deliveries->closeExpired().'.');
        $this->info('Gelöschte Kopien des gelieferten Stands: '.DeliveredState::sweep().'.');
        $this->info('Beendete Freigaben geschützter Angaben: '.DeliveryReviews::sweep().'.');

        return self::SUCCESS;
    }
}
