<?php

namespace Tests\Feature;

use App\Demo\DemoSandbox;
use App\Demo\DemoTour;
use App\Models\User;
use App\Testing\TestMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\DemoFixtures;
use Tests\TestCase;

/**
 * Geführter Rundgang in der Demo (#271, KONZEPT-ADMIN AD27, Auflagen 980–985): nur in der Demo nach dem Einstieg,
 * Schritte wechseln Rolle und Seite ohne Eingaben, Beispiele aus der eigenen Spielwiese, Fortschritt nur in der Sitzung.
 */
final class DemoTourTest extends TestCase
{
    use DemoFixtures, RefreshDatabase;

    public function test_ausserhalb_der_demo_gibt_es_den_rundgang_nicht(): void
    {
        // ohne Anmeldung greift zuerst «auth» (Weiterleitung), angemeldet «demo» (404); nie ein Rundgang
        foreach (['/demo/rundgang', '/demo/rundgang/3', '/demo/rundgang/beenden'] as $path) {
            $this->assertContains($this->post($path)->getStatusCode(), [302, 404], $path);
        }
        $this->assertNull(session(DemoTour::SESSION_KEY));

        // angemeldet, Demo aus (z. B. dev): 404
        $this->actingAs(User::factory()->create());
        $this->post('/demo/rundgang')->assertNotFound();
        $this->post('/demo/rundgang/1')->assertNotFound();
    }

    public function test_ohne_einstieg_kein_rundgang(): void
    {
        $this->enableDemo();
        $this->prepareTemplate();

        $response = $this->post('/demo/rundgang');
        $this->assertContains($response->getStatusCode(), [302, 404]);
        $this->assertNull(session(DemoTour::SESSION_KEY));
    }

    public function test_einstieg_mit_rundgang_beginnt_bei_schritt_eins(): void
    {
        $this->enableDemo();
        $this->prepareTemplate();

        $this->post('/demo', ['rundgang' => true])
            ->assertRedirect(DemoTour::STEPS[0]['path'])
            ->assertSessionHasNoErrors();
        $this->assertSame(0, session(DemoTour::SESSION_KEY));
        $this->assertIsString(session(DemoSandbox::SESSION_KEY));

        $this->get('/verwaltung/einschulungen')->assertOk()->assertInertia(fn ($page) => $page
            ->where('demo.tour.index', 0)
            ->where('demo.tour.step.id', 'ablauf')
            ->where('demo.tour.total', count(DemoTour::steps())));
    }

    public function test_frei_ausprobieren_ohne_rundgang(): void
    {
        $this->enableDemo();
        $this->prepareTemplate();
        $this->startDemo();

        $this->assertNull(session(DemoTour::SESSION_KEY));
        $this->get('/verwaltung/einschulungen')->assertOk()->assertInertia(fn ($page) => $page->where('demo.tour', null));
    }

    public function test_jeder_schritt_oeffnet_rolle_und_seite(): void
    {
        $this->enableDemo();
        $this->prepareTemplate();
        $this->startDemo();
        $this->post('/demo/rundgang')->assertRedirect();

        foreach (DemoTour::steps() as $index => $step) {
            $response = $this->post('/demo/rundgang/'.$index);
            $response->assertRedirect();
            $this->assertSame($index, session(DemoTour::SESSION_KEY), $step['id']);
            $user = auth()->user();
            $this->assertNotNull($user, $step['id']);
            $this->assertTrue(TestMode::isPersona($user), 'nur Testpersonen der Spielwiese: '.$step['id']);

            if ($step['persona'] === DemoTour::PERSONA_TEACHER) {
                $this->assertIsString(session(TestMode::SESSION_TRANSITION), 'Sicht KLP offen');
                $this->assertSame('test.alle@'.TestMode::PERSONA_DOMAIN, $user->email, 'KLP-Sicht aus «Alle Rollen»');
                $this->assertStringStartsWith('/uebertritt/', (string) parse_url((string) $response->headers->get('Location'), PHP_URL_PATH));
            } else {
                $this->assertNull(session(TestMode::SESSION_TRANSITION), 'Sicht KLP geschlossen: '.$step['id']);
                $this->assertSame('test.'.$step['persona'].'@'.TestMode::PERSONA_DOMAIN, $user->email, $step['id']);
                $this->assertSame($step['path'], parse_url((string) $response->headers->get('Location'), PHP_URL_PATH), $step['id']);
            }

            // Zielseite öffnet sich ohne Fehler (Weiterleitungen der festen Menüadressen folgen)
            $page = $this->followingRedirects()->get((string) $response->headers->get('Location'));
            $this->assertContains($page->getStatusCode(), [200], $step['id'].': '.$page->getStatusCode());
        }
    }

    public function test_beispiele_kommen_aus_der_spielwiese(): void
    {
        $this->enableDemo();
        $this->prepareTemplate();
        $id = $this->startDemo();

        $this->inSandbox($id, function (): void {
            $this->assertNotEmpty(DemoTour::examples('municipalities'));
            $this->assertNotEmpty(DemoTour::examples('samples'));
            $teacher = DemoTour::examples('teacher');
            $this->assertNotEmpty($teacher);
            $this->assertNotNull(DemoTour::teacherClass());
            foreach (['municipalities', 'samples', 'teacher', 'submitted', 'second_talk', 'board', 'unassigned'] as $kind) {
                foreach (DemoTour::examples($kind) as $example) {
                    $this->assertTrue($example['href'] === null || str_starts_with($example['href'], '/'), 'nur eigene Seiten');
                }
                $this->assertLessThanOrEqual(3, count(DemoTour::examples($kind)));
            }
        });
    }

    public function test_beispiele_nur_in_der_rolle_des_schritts(): void
    {
        $this->enableDemo();
        $this->prepareTemplate();
        $id = $this->startDemo();
        $this->post('/demo/rundgang/6')->assertRedirect();
        $this->get('/demo')->assertInertia(fn ($page) => $page->where('demo.tour.step.inRole', true));

        // über das Banner zur Primar-Verwaltung: Kinder der Sek-Seiten nicht mehr in der Karte
        $primar = $this->inSandbox($id, fn () => DemoTour::persona(DemoTour::PERSONA_PRIMARY));
        $this->assertNotNull($primar);
        $this->post('/testmodus/person/'.$primar->id)->assertRedirect();
        $this->get('/demo')->assertInertia(fn ($page) => $page
            ->where('demo.tour.step.inRole', false)
            ->where('demo.tour.step.examples', []));
    }

    public function test_einklappen_springen_und_beenden(): void
    {
        $this->enableDemo();
        $this->prepareTemplate();
        $this->startDemo();
        $this->post('/demo/rundgang')->assertRedirect();

        $this->post('/demo/rundgang/klappen')->assertRedirect();
        $this->assertTrue(session(DemoTour::SESSION_COLLAPSED));
        $this->post('/demo/rundgang/2')->assertRedirect();
        $this->assertNull(session(DemoTour::SESSION_COLLAPSED), 'ein Schritt klappt die Karte wieder auf');

        $this->post('/demo/rundgang/'.count(DemoTour::steps()))->assertNotFound();
        $this->post('/demo/rundgang/99999999999999999999999')->assertNotFound();
        $this->post('/demo/rundgang/beenden')->assertRedirect();
        $this->assertNull(session(DemoTour::SESSION_KEY));
        $this->get('/demo')->assertOk()->assertInertia(fn ($page) => $page->where('demo.tour', null));
    }
}
