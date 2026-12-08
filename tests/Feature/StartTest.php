<?php

namespace Tests\Feature;

use App\Models\SendingMunicipality;
use App\Models\SendingSchool;
use App\Models\TransitionClass;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class StartTest extends TestCase
{
    use RefreshDatabase;

    public function test_startseite_zeigt_version(): void
    {
        $this->withoutVite()
            ->get('/')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('start')
                ->where('footer.version', trim((string) file_get_contents(base_path('VERSION')))));
    }

    public function test_startseite_ist_wegweiser_ohne_zahlen_und_namen(): void
    {
        // Einschulung mit Kind vorhanden: nichts davon darf auf der öffentlichen Startseite erscheinen (#15, AD22)
        $round = TransitionRound::factory()->open()->create(['name' => 'Einschulung Geheimtest']);
        $municipality = SendingMunicipality::factory()->create(['name' => 'Gemeinde Geheimtest']);
        $school = SendingSchool::factory()->create(['sending_municipality_id' => $municipality->id, 'name' => 'Schulhaus Geheimtest']);
        $class = TransitionClass::factory()->create(['transition_round_id' => $round->id, 'sending_school_id' => $school->id, 'name' => 'Klasse Geheimtest']);
        TransitionStudent::factory()->create(['transition_class_id' => $class->id, 'family_name' => 'Erfundenname']);

        $response = $this->get('/')->assertOk();
        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->component('start')
            ->where('loginUrl', '/anmelden')
            ->where('auth', null)
            ->missing('contact')
            ->missing('round')
            ->missing('municipalities')
            ->missing('totals'));
        $props = [];
        $response->assertInertia(function (AssertableInertia $page) use (&$props): void {
            $props = (array) $page->toArray()['props'];
        });
        $json = (string) json_encode($props, JSON_UNESCAPED_UNICODE);
        foreach (['Geheimtest', 'Erfundenname'] as $secret) {
            $this->assertStringNotContainsString($secret, (string) $response->getContent(), $secret);
            $this->assertStringNotContainsString($secret, $json, $secret);
        }
    }

    public function test_startseite_nennt_keinen_ortsnamen(): void
    {
        // Eröffnungsbildschirm (#148): Registry ist mandantenfähig, deshalb weder Orts- noch Schulname der Instanz
        config(['registry.contact.office' => 'Schulverwaltung Ortstest', 'registry.school.name' => 'Sekundarschule Ortstest']);
        $response = $this->withoutVite()->get('/')->assertOk();
        $this->assertStringNotContainsString('Ortstest', (string) $response->getContent());
        $this->assertStringNotContainsString('Bülach', (string) $response->getContent());
        $this->assertStringNotContainsString('Bülach', (string) file_get_contents(resource_path('js/pages/start.tsx')));
    }

    public function test_startseite_angemeldet_mit_rechten_fuer_kacheln(): void
    {
        $this->signIn('school_head');
        $this->get('/')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('start')
            ->where('auth.can', fn ($can): bool => ($can['administration.access'] ?? null) === true
                && ($can['transition_rounds.read'] ?? null) === true));

        $this->signIn('reader');
        $this->get('/')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('auth.can', fn ($can): bool => ($can['administration.access'] ?? null) === false
                && ($can['transition_rounds.read'] ?? null) === true));
    }

    public function test_up_antwortet(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_openapi_wird_ausgeliefert(): void
    {
        $this->get('/openapi/registry-v1.json')
            ->assertOk()
            ->assertJsonPath('info.x-eduksx-module', 'registry');
    }
}
