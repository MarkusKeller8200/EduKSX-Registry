<?php

namespace Tests\Feature;

use App\Demo\DemoMailbox;
use App\Demo\DemoMode;
use App\Models\SendingMunicipality;
use App\Models\User;
use App\Testing\TestMode;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/**
 * Demo zurücksetzen (#162, Entscheid 3): baut die Datenbank neu auf (migrate:fresh), deshalb ohne Transaktion
 * (DatabaseMigrations statt RefreshDatabase).
 */
final class DemoResetTest extends TestCase
{
    use DatabaseMigrations;

    /** Nur aufbauen: die Migrationen lassen sich unter SQLite nicht vollständig zurückrollen; die Datenbank ist im Speicher. */
    public function runDatabaseMigrations(): void
    {
        $this->artisan('migrate:fresh');
    }

    private function enable(): void
    {
        config(['registry.demo.enabled' => true, 'registry.demo.code' => 'demo-code-2026-xyz', 'app.url' => 'http://localhost']);
        DemoMode::applyConfig();
    }

    public function test_zuruecksetzen_nur_auf_der_demo_instanz(): void
    {
        $this->artisan('registry:demo-zuruecksetzen', ['--force' => true])->assertFailed();

        $this->enable();
        $this->assertTrue(DemoMode::enabled());
        DemoMailbox::store((new Email)->from('a@b.example')->to('c@d.example')->subject('Alt')->text('x'));
        $this->assertSame(1, DemoMailbox::count());
        DemoMode::createAccessUser();
        $this->artisan('registry:demo-zuruecksetzen', ['--force' => true])->assertSuccessful();
        $this->assertTrue(TestMode::instanceMarked());
        $this->assertSame(['Primarschule Ahorn', 'Primarschule Linde'], SendingMunicipality::query()->orderBy('sort_order')->pluck('name')->all());
        $this->assertTrue(User::query()->where('role', User::TEST_ALL)->exists());
        $this->assertSame(0, DemoMailbox::count());
        $this->assertFalse(User::query()->where('email', 'like', '%@'.DemoMode::ACCESS_DOMAIN)->exists(), 'keine Zugangskonten');
    }
}
