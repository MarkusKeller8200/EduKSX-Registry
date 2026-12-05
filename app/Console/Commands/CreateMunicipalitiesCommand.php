<?php

namespace App\Console\Commands;

use App\Models\SendingMunicipality;
use Illuminate\Console\Command;

/**
 * Die fünf Kreisgemeinden (Primarschulgemeinden) der Sekundarschule Bülach anlegen (#44, KONZEPT-ADMIN AD14).
 * Öffentliche Namen, ohne Kontaktdaten; bestehende Gemeinden bleiben unverändert (mehrfach ausführbar).
 */
class CreateMunicipalitiesCommand extends Command
{
    /** Name → Reihenfolge. */
    public const MUNICIPALITIES = [
        'Bachenbülach' => 10,
        'Bülach' => 20,
        'Hochfelden' => 30,
        'Höri' => 40,
        'Winkel' => 50,
    ];

    protected $signature = 'registry:gemeinden-anlegen';

    protected $description = 'Die fünf Kreisgemeinden (Bachenbülach, Bülach, Hochfelden, Höri, Winkel) anlegen, falls sie fehlen';

    public function handle(): int
    {
        $created = 0;
        foreach (self::MUNICIPALITIES as $name => $order) {
            $municipality = SendingMunicipality::query()->firstOrNew(['name' => $name]);
            if ($municipality->exists) {
                continue;
            }
            $municipality->forceFill(['sort_order' => $order])->save();
            $created++;
        }
        $this->info($created === 0 ? 'Alle fünf Gemeinden bestehen schon.' : "Angelegt: {$created} Gemeinde(n).");

        return self::SUCCESS;
    }
}
