<?php

namespace App\Console\Commands;

use App\Standards\StandardPackages;
use App\Standards\StandardSettings;
use App\Support\Organization;
use Illuminate\Console\Command;

/** Anpassungen ohne Vermerk der Grundlage nachtragen (#960); läuft nach jedem Update (docker/entrypoint.sh). */
final class AdoptStandardsCommand extends Command
{
    protected $signature = 'registry:standardwerte-nachtragen';

    protected $description = 'Bestehende Anpassungen für den Vergleich mit dem Standard von EduKSX vormerken';

    public function handle(StandardSettings $standards, StandardPackages $packages): int
    {
        // ein Update mit neuerem Standard löst die Eildatei ab (#969)
        $packages->prune();
        $count = 0;
        Organization::eachTenant(function () use ($standards, &$count): void {
            $count += $standards->adopt();
        });
        $this->info("Standardwerte: {$count} Anpassungen vorgemerkt.");

        return self::SUCCESS;
    }
}
