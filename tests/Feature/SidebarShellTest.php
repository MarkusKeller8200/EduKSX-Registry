<?php

namespace Tests\Feature;

use App\Support\RegistrySettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Angaben für die Seitenleiste (#165, EDX-UI:menue): Name der Schule aus den Einstellungen (kein fester Ortsname),
 * kurzer Commit nur bei gültigem Wert, Rolle als Text; alles nur angemeldet (öffentliche Seiten ohne Schulname). Nur erfundene Daten.
 */
final class SidebarShellTest extends TestCase
{
    use RefreshDatabase;

    public function test_gast_bekommt_keine_angaben(): void
    {
        $this->withoutVite()->get('/')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('shell', null));
    }

    public function test_angemeldet_mit_schule_und_rolle_als_text(): void
    {
        config(['registry.footer.build' => '']);
        $this->signIn('reader');

        $this->withoutVite()->get('/verwaltung/einschulungen')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('shell.organization', RegistrySettings::school()['name'])
            ->where('shell.build', null)
            ->where('shell.roleLabel', 'Lesen'));
    }

    public function test_build_kurz_und_nur_gueltig(): void
    {
        $this->signIn('reader');
        config(['registry.footer.build' => '8E95F27aaaabbbbccccddddeeeeffff000011112']);
        $this->withoutVite()->get('/verwaltung/einschulungen')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('shell.build', '8e95f27'));

        config(['registry.footer.build' => 'main/../../evil']);
        $this->withoutVite()->get('/verwaltung/einschulungen')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('shell.build', null));
    }
}
