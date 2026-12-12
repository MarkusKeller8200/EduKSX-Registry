<?php

namespace App\Console\Commands;

use App\Demo\DemoData;
use App\Demo\DemoMode;
use App\Models\TransitionRound;
use App\Testing\TestMode;
use Illuminate\Console\Command;

/**
 * Zufallsdaten für Demo und Testinstanz (#240, Auflage 824): erfundene Primarschulgemeinden, Schulhäuser und eine
 * laufende Einschulung mit Kindern in allen Ständen (DemoData) in der aktuellen Datenbank. Nur im Demo-Modus oder auf
 * einer als Testinstanz markierten dev-Datenbank (Testmodus), nie in Produktion; nur in eine Datenbank ohne
 * Einschulung desselben Schuljahrs. Die Demo erzeugt ihre Vorlage selbst (`registry:demo-zuruecksetzen`).
 */
class DemoDataCommand extends Command
{
    protected $signature = 'registry:demo-daten
        {--seed= : Fester Startwert (gleicher Bestand bei gleichem Wert)}
        {--kinder= : Zahl der Kinder (Vorgabe '.DemoData::DEFAULT_CHILDREN.')}';

    protected $description = 'Erfundene Zufallsdaten in allen Ständen erzeugen (nur Demo bzw. Testinstanz auf dev)';

    public function handle(): int
    {
        if (! DemoMode::enabled() && ! TestMode::enabled()) {
            $this->error('Nur auf der Demo-Instanz oder auf einer als Testinstanz markierten dev-Datenbank (registry:testinstanz).');

            return self::FAILURE;
        }
        if (TransitionRound::query()->where('school_year_start', DemoData::schoolYear())->exists()) {
            $this->error('Es gibt schon eine Einschulung für dieses Schuljahr; Zufallsdaten nur in eine Datenbank ohne sie.');

            return self::FAILURE;
        }
        $seed = $this->option('seed');
        $children = $this->option('kinder');
        $round = DemoData::generate(
            is_numeric($seed) ? (int) $seed : null,
            is_numeric($children) ? (int) $children : DemoData::DEFAULT_CHILDREN,
        );
        $this->info('Zufallsdaten erzeugt: '.$round->name.' mit '.$round->students()->count().' Kindern.');

        return self::SUCCESS;
    }
}
