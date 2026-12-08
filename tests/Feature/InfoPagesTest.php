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

/** Seiten «Hilfe» (#97) und «Rechtliches» (#98), Pflichtlinks der Fusszeile (EduKSX-UI GUIDELINE §4.1). */
final class InfoPagesTest extends TestCase
{
    use RefreshDatabase;

    private const REPO = 'https://github.com/MarkusKeller8200/EduKSX-Registry';

    public function test_hilfe_ohne_anmeldung_lesbar(): void
    {
        config(['registry.contact.office' => 'Schulverwaltung Testschule, Teststrasse 1, 8000 Testort']);

        $this->withoutVite()->get('/hilfe')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('hilfe')
            ->where('contact', 'Schulverwaltung Testschule, Teststrasse 1, 8000 Testort')
            ->where('loginUrl', '/anmelden')
            ->where('auth', null)
            ->where('footer.helpHref', '/hilfe'));
    }

    public function test_rechtliches_mit_impressum_und_lizenz(): void
    {
        config(['registry.contact.office' => 'Schulverwaltung Testschule, Teststrasse 1, 8000 Testort']);

        $this->withoutVite()->get('/rechtliches')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('rechtliches')
            ->where('operator', 'Schulverwaltung Testschule, Teststrasse 1, 8000 Testort')
            ->where('licenseUrl', self::REPO.'/blob/main/LICENSE')
            ->where('thirdPartyUrl', self::REPO.'/blob/main/docs/LIZENZEN.md')
            ->where('auth', null)
            ->where('footer.legalHref', '/rechtliches'));
    }

    public function test_seiten_auch_angemeldet_erreichbar(): void
    {
        $this->signIn('admin');

        $this->withoutVite()->get('/hilfe')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('hilfe'));
        $this->withoutVite()->get('/rechtliches')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('rechtliches'));
    }

    public function test_seiten_ohne_personendaten(): void
    {
        // Einschulung mit Kind vorhanden: nichts davon darf auf den öffentlichen Seiten erscheinen
        $round = TransitionRound::factory()->open()->create(['name' => 'Einschulung Geheimtest']);
        $municipality = SendingMunicipality::factory()->create(['name' => 'Gemeinde Geheimtest']);
        $school = SendingSchool::factory()->create(['sending_municipality_id' => $municipality->id, 'name' => 'Schulhaus Geheimtest']);
        $class = TransitionClass::factory()->create(['transition_round_id' => $round->id, 'sending_school_id' => $school->id, 'name' => 'Klasse Geheimtest']);
        TransitionStudent::factory()->create(['transition_class_id' => $class->id, 'family_name' => 'Erfundenname']);

        foreach (['/hilfe', '/rechtliches'] as $url) {
            $response = $this->withoutVite()->get($url)->assertOk();
            foreach (['Geheimtest', 'Erfundenname'] as $secret) {
                $this->assertStringNotContainsString($secret, (string) $response->getContent(), $url.': '.$secret);
            }
        }
    }

    public function test_info_seiten_ohne_anmeldung_lesbar(): void
    {
        // #152: Eltern, Lehrpersonen und Schulverwaltung Primar ohne Login; kein Orts- oder Schulname
        config(['registry.contact.office' => 'Schulverwaltung Ortstest', 'registry.school.name' => 'Sekundarschule Ortstest']);
        foreach (['/info' => 'info/index', '/info/eltern' => 'info/eltern', '/info/lehrpersonen' => 'info/lehrpersonen', '/info/schritte' => 'info/schritte'] as $url => $component) {
            $response = $this->withoutVite()->get($url)->assertOk();
            $response->assertInertia(fn (AssertableInertia $page) => $page->component($component)->where('auth', null));
            $this->assertStringNotContainsString('Ortstest', (string) $response->getContent(), $url);
            $this->assertStringNotContainsString('Bülach', (string) $response->getContent(), $url);
        }
        foreach (['pages/info/index', 'pages/info/eltern', 'pages/info/lehrpersonen', 'pages/info/lehrpersonen-details', 'pages/info/primarschulverwaltung', 'pages/info/schritte', 'pages/info/verwaltung', 'pages/uebertritt/leitfaden', 'components/teacher-guide'] as $file) {
            $this->assertStringNotContainsString('Bülach', (string) file_get_contents(resource_path('js/'.$file.'.tsx')), $file);
        }
    }

    public function test_info_primarschulverwaltung_mit_kontakt_aus_einstellungen(): void
    {
        // Kontakt kommt aus den Angaben der Schule (Einstellungen/REGISTRY_SCHOOL_*), nicht aus dem Code
        $this->withoutVite()->get('/info/primarschulverwaltung')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('info/primarschulverwaltung')
            ->where('auth', null)
            ->where('loginUrl', '/anmelden')
            ->hasAll(['school.name', 'school.office', 'school.street', 'school.locality', 'school.phone', 'school.email', 'school.website'])
            ->missing('school.requests_address'));
    }

    public function test_info_verwaltung_nur_angemeldet_mit_recht(): void
    {
        $this->get('/info/verwaltung')->assertRedirect();

        $this->signIn('reader');
        $this->withoutVite()->get('/info/verwaltung')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('info/verwaltung'));
    }

    public function test_leitfaden_lehrpersonen_details_nur_angemeldet_mit_recht(): void
    {
        // #152: öffentlich nur Kurzform, Details nur angemeldet
        $this->get('/info/lehrpersonen/details')->assertRedirect();

        $this->signIn('reader');
        $this->withoutVite()->get('/info/lehrpersonen/details')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('info/lehrpersonen-details')
            ->hasAll(['school.name', 'school.email'])
            ->missing('school.requests_address'));
    }
}
