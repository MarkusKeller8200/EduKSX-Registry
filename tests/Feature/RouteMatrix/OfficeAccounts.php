<?php

namespace Tests\Feature\RouteMatrix;

use App\Models\SendingMunicipality;
use App\Models\User;
use App\Support\Organization;
use EduKSX\Core\Testing\RouteMatrix;

/**
 * Konten der Verwaltung für die Testmatrix: je Rolle eines der eigenen und eines einer anderen Schule, alle mit bestätigtem und frischem
 * zweitem Faktor. Die andere Schule hat eine eigene Domain; ihr Konto ruft dieselbe Adresse mit der Kennung der eigenen Schule auf.
 */
trait OfficeAccounts
{
    private const OWN_SCHOOL = '01937a00-0000-7000-8000-000000000001';

    private const OTHER_SCHOOL = '01937a00-0000-7000-8000-0000000000bb';

    /** @var array<string, string> Bezeichnung → Rolle */
    private const ROLES = [
        'Administration' => 'admin', 'Sekretariat' => 'secretariat', 'Bearbeiten' => 'editor', 'Lesen' => 'reader',
        'Schulleitung' => 'school_head', 'Sonderpädagogik' => 'special_needs', 'Auskunft' => 'admin',
        'Schulverwaltung Primar' => 'primary_office',
    ];

    /** @var array<string, string> Schule und Bezeichnung → Kennung des Kontos */
    private array $accounts = [];

    protected function officeMatrix(): RouteMatrix
    {
        $matrix = RouteMatrix::make(login: '/anmelden');
        foreach (array_keys(self::ROLES) as $name) {
            $matrix->actor($name, fn () => $this->enter(self::OWN_SCHOOL, $name));
            $matrix->actor($name.', andere Schule', fn () => $this->enter(self::OTHER_SCHOOL, $name));
        }

        return $matrix;
    }

    protected function createAccounts(): void
    {
        foreach ([self::OTHER_SCHOOL, self::OWN_SCHOOL] as $school) {
            $this->openSchool($school);
            foreach (self::ROLES as $name => $role) {
                $user = User::factory()->role($role)->withTwoFactor()->create([
                    'name' => 'Konto '.$name, 'subject_access_at' => $name === 'Auskunft' ? now() : null,
                    'sending_municipality_id' => $role === 'primary_office' ? SendingMunicipality::factory()->create(['name' => 'Primarschule Musterwil'])->id : null,
                ]);
                $this->accounts[$school.$name] = $user->id;
            }
        }
    }

    protected function office(string $name): User
    {
        return User::query()->findOrFail($this->accounts[self::OWN_SCHOOL.$name]);
    }

    /** Die Adresse des Tests gehört zu dieser Schule. */
    private function openSchool(string $school): void
    {
        $other = $school === self::OWN_SCHOOL ? self::OTHER_SCHOOL : self::OWN_SCHOOL;
        config(['registry.tenants' => [(string) parse_url(url('/'), PHP_URL_HOST) => $school, 'andere-schule.example' => $other]]);
        Organization::set($school);
    }

    private function enter(string $school, string $name): void
    {
        $this->openSchool($school);
        $this->enterAs($this->accounts[$school.$name]);
    }
}
