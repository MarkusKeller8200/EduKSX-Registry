<?php

namespace Tests\Concerns;

use App\Access\EmergencyAccounts;
use App\Models\User;
use EduKSX\Core\Access\EmergencyAccountSetup;

/** Notfallkonten wie mit `eduksx:notfallkonto` anlegen, ohne die Eingabe am Bildschirm (#531). */
trait EmergencyFixtures
{
    protected const EMERGENCY_ORDER = '2026-432';

    protected function emergencyContacts(string $addresses = 'betrieb@schule.example, Aufsicht@schule.example'): void
    {
        config(['eduksx.federation.emergency_contacts' => $addresses]);
    }

    /** @param  array{login: string, password: string, secret: string}|null  $access */
    protected function emergency(int $number = 1, ?array $access = null): User
    {
        EmergencyAccountSetup::store($number, $access ?? EmergencyAccountSetup::credentials($number), 1, self::EMERGENCY_ORDER);

        return EmergencyAccounts::find($number) ?? $this->fail('Notfallkonto fehlt.');
    }
}
