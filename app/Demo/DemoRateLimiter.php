<?php

namespace App\Demo;

use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;

/**
 * Drosseln je Spielwiese (#240): In der Demo arbeiten alle Besuche als dieselben Testpersonen (gleiche IDs in jeder
 * Kopie der Vorlage). Damit sich Besuche nicht gegenseitig sperren (z. B. Bestätigungscode, Drossel je Konto), erhält
 * jeder Schlüssel während einer aktiven Spielwiese deren Dateischlüssel als Präfix. Ohne Spielwiese (immer ausserhalb
 * der Demo) bleibt jeder Schlüssel unverändert, ebenso beim Einstieg und beim Senden des Interesse-Formulars: Deren
 * Drosseln je IP und je Instanz (Auflagen 807, 814) gelten über alle Spielwiesen.
 */
final class DemoRateLimiter extends RateLimiter
{
    public function cleanRateLimiterKey($key)
    {
        $id = DemoSandbox::current();
        if ($id !== null && ! self::sharedRoute()) {
            $key = 'spielwiese:'.substr(DemoSandbox::key($id), 0, 24).':'.$key;
        }

        return parent::cleanRateLimiterKey($key);
    }

    private static function sharedRoute(): bool
    {
        $request = app()->bound('request') ? app('request') : null;

        return $request instanceof Request && $request->isMethod('POST') && $request->is('demo', 'demo/interesse');
    }
}
