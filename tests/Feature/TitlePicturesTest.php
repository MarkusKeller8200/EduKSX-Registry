<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/** Titelbilder (#654, #655): Übersicht in der Administration und vollständige Ebenen je Jahreszeit. */
final class TitlePicturesTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    public function test_seite_nur_mit_recht_administration_oeffnen(): void
    {
        $this->get('/admin/titelbilder')->assertRedirect('/anmelden');

        $this->signIn('reader');
        $this->get('/admin/titelbilder')->assertForbidden();

        $this->signIn('admin');
        $this->get('/admin/titelbilder')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('admin/titelbilder'));
    }

    public function test_jedes_motiv_hat_alle_ebenen_in_vier_jahreszeiten(): void
    {
        $seasons = ['winter', 'fruehling', 'sommer', 'herbst'];
        $files = ['sekundarschule-briefkasten', 'sekundarschule-briefkasten-winter', 'bruecke-kinder', 'bruecke-kinder-winter',
            'sekundarschule-kalender', 'sekundarschule-kalender-winter', 'sekundarschule-schild', 'sekundarschule-schild-winter'];
        foreach ($seasons as $season) {
            $files[] = "sekundarschule-eltern-{$season}";
        }
        foreach (['sekundarschule', 'bruecke', 'schulgemeinde'] as $picture) {
            array_push($files, "{$picture}-wolken", "{$picture}-motiv");
            foreach ($seasons as $season) {
                array_push($files, "{$picture}-hinten-{$season}", "{$picture}-vorn-{$season}", "{$picture}-baum-{$season}");
            }
        }

        foreach ($files as $file) {
            $svg = (string) file_get_contents(resource_path("images/titelbilder/{$file}.svg"));
            $this->assertNotFalse(simplexml_load_string($svg), $file);
            $this->assertStringNotContainsString('<script', $svg, $file);
        }
    }

    public function test_jede_ebene_hat_dasselbe_format(): void
    {
        $files = (array) glob(resource_path('images/titelbilder/*.svg'));
        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            $this->assertStringContainsString('viewBox="0 0 1000 230"', (string) file_get_contents((string) $file), (string) $file);
        }
    }
}
