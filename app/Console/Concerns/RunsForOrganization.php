<?php

namespace App\Console\Concerns;

use App\Support\Organization;

/**
 * Befehle von Hand mit mehreren Schulen (KONZEPT-MANDANTEN §4, #123): Die Schule muss mit `--organization=` genannt sein, nie stillschweigend
 * die Vorgabe der Instanz. Der Zeitplan setzt sie selbst.
 */
trait RunsForOrganization
{
    /** @param  callable(): int  $callback */
    private function forOrganization(callable $callback): int
    {
        $id = strtolower(trim((string) $this->option('organization')));
        if ($id === '' && (Organization::current() !== null || ! Organization::multiTenant())) {
            return $callback();
        }
        $known = Organization::multiTenant() ? Organization::tenants() : [Organization::instanceId()];
        if (! in_array($id, $known, true)) {
            $this->error($id === '' ? 'Bitte die Schule mit --organization= angeben.' : 'Diese Schule gibt es auf dieser Installation nicht.');

            return self::FAILURE;
        }

        return Organization::run($id, $callback);
    }
}
