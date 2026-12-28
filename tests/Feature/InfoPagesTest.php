<?php

namespace Tests\Feature;

use App\Models\SendingMunicipality;
use App\Models\SendingSchool;
use App\Models\TransitionClass;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use EduKSX\Core\Settings\Settings;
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
        // Kontakt aus «Kontakt und Anschrift Sekundarschule» (#314), nicht mehr aus REGISTRY_CONTACT
        app(Settings::class)->set(['school.name' => 'Sekundarschule Testschule', 'school.street' => 'Teststrasse 1', 'school.locality' => '8000 Testort', 'school.phone' => '044 000 00 00']);

        $this->withoutVite()->get('/hilfe')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('hilfe')
            ->where('school.name', 'Sekundarschule Testschule')
            ->where('school.street', 'Teststrasse 1')
            ->where('school.locality', '8000 Testort')
            ->where('school.phone', '044 000 00 00')
            ->missing('school.requests_address')
            ->where('loginUrl', '/anmelden')
            ->where('auth', null)
            ->where('footer.helpHref', '/hilfe'));
    }

    public function test_rechtliches_mit_lizenz_und_impressum_als_eigene_seite(): void
    {
        app(Settings::class)->set(['school.name' => 'Sekundarschule Testschule', 'school.office' => 'Schulverwaltung', 'school.locality' => '8000 Testort']);

        $this->withoutVite()->get('/impressum')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('impressum')
            ->where('school.name', 'Sekundarschule Testschule')
            ->where('school.office', 'Schulverwaltung')
            ->where('school.locality', '8000 Testort'));
        $this->withoutVite()->get('/rechtliches')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('rechtliches')->missing('school')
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

        foreach (['/hilfe', '/rechtliches', '/versionen', '/datenschutz', '/impressum', '/api/docs', '/entwickler', '/ki-hinweise'] as $url) {
            $response = $this->withoutVite()->get($url)->assertOk();
            foreach (['Geheimtest', 'Erfundenname'] as $secret) {
                $this->assertStringNotContainsString($secret, (string) $response->getContent(), $url.': '.$secret);
            }
        }
    }

    public function test_info_seiten_ohne_anmeldung_lesbar(): void
    {
        // #152: Eltern, Lehrpersonen und Schulverwaltung Primar ohne Login; Übersicht und Schritte ohne Orts- oder
        // Schulname. Eltern und Lehrpersonen zeigen seit #314 den Kontakt aus den Einstellungen (nie aus dem Code).
        config(['registry.school.name' => 'Sekundarschule Ortstest', 'registry.school.locality' => '9999 Ortstest']);
        foreach (['/info/eltern' => 'info/eltern', '/info/lehrpersonen' => 'info/lehrpersonen'] as $url => $component) {
            $this->withoutVite()->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
                ->component($component)
                ->where('auth', null)
                ->where('school.name', 'Sekundarschule Ortstest')
                ->where('school.locality', '9999 Ortstest'));
        }
        foreach (['/info' => 'info/index', '/info/schritte' => 'info/schritte'] as $url => $component) {
            $response = $this->withoutVite()->get($url)->assertOk();
            $response->assertInertia(fn (AssertableInertia $page) => $page->component($component)->where('auth', null));
            $this->assertStringNotContainsString('Ortstest', (string) $response->getContent(), $url);
            $this->assertStringNotContainsString('Bülach', (string) $response->getContent(), $url);
        }
        foreach (['pages/hilfe', 'pages/rechtliches', 'pages/versionen', 'pages/datenschutz', 'pages/impressum', 'pages/api-docs', 'pages/entwickler', 'pages/ki-hinweise', 'components/school-address', 'pages/info/index', 'pages/info/eltern', 'pages/info/lehrpersonen', 'pages/info/lehrpersonen-details', 'pages/info/primarschulverwaltung', 'pages/info/schritte', 'pages/info/verwaltung', 'pages/uebertritt/leitfaden', 'components/teacher-guide', 'components/guide-blocks'] as $file) {
            $this->assertStringNotContainsString('Bülach', (string) file_get_contents(resource_path('js/'.$file.'.tsx')), $file);
        }
        // Text des Leitfadens (#685)
        $this->assertStringNotContainsString('Bülach', (string) file_get_contents(resource_path('js/lib/guide-content.ts')));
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
