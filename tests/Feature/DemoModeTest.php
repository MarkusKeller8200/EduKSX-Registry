<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Demo\DemoMailbox;
use App\Demo\DemoMode;
use App\Models\User;
use App\Support\MailRouting;
use App\Testing\TestMode;
use App\Transition\Access\InvitationService;
use EduKSX\Core\Auth\Totp;
use EduKSX\Core\Mail\MailConnections;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Symfony\Component\Mime\Email;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Demo-Modus (#162, KONZEPT-ADMIN AD25): Einstieg mit Demo-Code und Meldung, Rollenwechsel wie im Testmodus, Mails nur
 * im Demo-Postfach, simulierte Dienste und nächtliches Zurücksetzen. Erfundene Daten.
 */
final class DemoModeTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    private const CODE = 'demo-code-2026-xyz';

    protected function setUp(): void
    {
        parent::setUp();
        DemoMailbox::clear();
    }

    protected function tearDown(): void
    {
        DemoMailbox::clear();
        parent::tearDown();
    }

    private function enable(): void
    {
        config([
            'registry.demo.enabled' => true,
            'registry.demo.code' => self::CODE,
            'registry.demo.notify_to' => 'entwickler@demo-meldung.example',
            'app.url' => 'http://localhost',
        ]);
        DemoMode::applyConfig();
        TestMode::markInstance(true, true);
    }

    /** @return array<string, mixed> */
    private function entry(array $override = []): array
    {
        return [...[
            'code' => self::CODE,
            'school' => 'Sekundarschule Irgendwo',
            'name' => 'Erika Beispiel',
            'email' => 'erika.beispiel@schule.example',
            'accepted' => true,
        ], ...$override];
    }

    private function sentMessages(): int
    {
        $transport = Mail::mailer()->getSymfonyTransport();

        return $transport instanceof ArrayTransport ? $transport->messages()->count() : -1;
    }

    public function test_aus_ohne_schalter_in_produktion_und_auf_fremdem_host(): void
    {
        $this->get('/demo')->assertNotFound();
        $this->get('/')->assertInertia(fn ($page) => $page->where('demo', null)->where('demoUrl', null));

        $this->enable();
        $this->assertTrue(DemoMode::enabled());
        config(['app.url' => 'https://registry-dev.markussx.ch']);
        $this->assertFalse(DemoMode::enabled(), 'dev-Host ist kein Demo-Host');
        config(['app.url' => 'https://registry.demo.eduksx.ch']);
        $this->assertTrue(DemoMode::enabled(), 'Demo-Host');

        $this->app['env'] = 'staging';
        $this->assertFalse(DemoMode::enabled(), 'dev-Umgebung');
        try {
            DemoMode::assertNotInProduction();
            $this->fail('Auf dev (staging) darf die Anwendung mit REGISTRY_DEMO nicht starten');
        } catch (RuntimeException) {
        }
        $this->app['env'] = 'production';
        $this->assertFalse(DemoMode::enabled(), 'Produktion');
        $this->expectException(RuntimeException::class);
        DemoMode::assertNotInProduction();
    }

    public function test_einstieg_braucht_code_und_angaben_und_meldet_den_besuch(): void
    {
        $this->enable();
        $this->get('/demo')->assertOk()->assertInertia(fn ($page) => $page->component('demo/start')->where('entered', false));
        $this->get('/')->assertInertia(fn ($page) => $page->where('demoUrl', '/demo')->where('demo.entered', false));

        $this->post('/demo', $this->entry(['code' => 'falsch']))->assertSessionHasErrors('code');
        $this->post('/demo', $this->entry(['accepted' => false]))->assertSessionHasErrors('accepted');
        $this->post('/demo', $this->entry(['email' => 'keine-adresse']))->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertSame(0, $this->sentMessages());

        // Ohne gesetzten Code ist kein Einstieg möglich
        config(['registry.demo.code' => '']);
        $this->post('/demo', $this->entry(['code' => '']))->assertSessionHasErrors('code');
        config(['registry.demo.code' => self::CODE]);

        $this->post('/demo', $this->entry())->assertRedirect();
        $user = auth()->user();
        $this->assertInstanceOf(User::class, $user);
        $this->assertSame(User::TEST_ALL, $user->role, 'Start als «Test Alle Rollen»');
        $this->assertTrue(TestMode::isPersona($user));

        // Meldung an den Entwickler ist die einzige echte Mail; die Angaben bleiben nicht in der Datenbank
        $this->assertSame(1, $this->sentMessages());
        $message = Mail::mailer()->getSymfonyTransport()->messages()->first()->getOriginalMessage();
        $this->assertSame('entwickler@demo-meldung.example', $message->getTo()[0]->getAddress());
        $this->assertStringContainsString('Sekundarschule Irgendwo', $message->getTextBody());
        $this->assertSame(0, DemoMailbox::count());
        $this->assertFalse(DB::table('users')->where('email', 'erika.beispiel@schule.example')->exists());
        $this->assertFalse(DB::table('users')->where('name', 'Erika Beispiel')->exists());
        $this->assertFalse(DB::table('security_events')->where('details', 'like', '%Erika%')->exists());
        $this->assertStringNotContainsString('Erika', (string) json_encode(session()->all()));
        $this->assertStringNotContainsString('Irgendwo', (string) json_encode(session()->all()));

        $access = User::query()->where('email', 'like', '%@'.DemoMode::ACCESS_DOMAIN)->sole();
        $this->assertSame('Demo-Besuch', $access->name);
        $this->assertTrue(TestMode::isTester($access));

        // Banner: Demo mit Bestätigungscode des Zugangskontos, Rollenwechsel ohne «Zurück zu mir»
        $this->get('/verwaltung/einschulungen')->assertOk()->assertInertia(fn ($page) => $page
            ->where('demo.entered', true)
            ->where('demo.code', Totp::code((string) $access->two_factor_secret))
            ->where('testMode.demo', true)
            ->where('testMode.persona.name', 'Test Alle Rollen'));
        $this->post('/testmodus/zurueck')->assertNotFound();

        $head = User::query()->where('email', 'test.schulleitung@'.TestMode::PERSONA_DOMAIN)->sole();
        $this->post('/testmodus/person/'.$head->id)->assertRedirect();
        $this->assertSame($head->id, auth()->id());
        $this->assertTrue(DB::table('security_events')->where('action', 'demo.entered')->exists());
    }

    public function test_bestaetigung_mit_dem_code_aus_dem_banner(): void
    {
        $this->enable();
        $this->post('/demo', $this->entry());
        $access = User::query()->where('email', 'like', '%@'.DemoMode::ACCESS_DOMAIN)->sole();

        $this->post('/bestaetigen', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post('/bestaetigen', ['code' => Totp::code((string) $access->two_factor_secret)])->assertSessionHasNoErrors()
            ->assertSessionHas(TwoFactor::SESSION_STEP_UP);
    }

    public function test_mails_landen_im_demo_postfach_statt_versendet(): void
    {
        $this->enable();
        $this->createClassWithStudents();
        $this->post('/demo', $this->entry());
        $before = $this->sentMessages();

        app(InvitationService::class)->issue($this->class, $this->teacher);

        $this->assertSame($before, $this->sentMessages(), 'keine Mail verlässt den Server');
        $this->assertSame(1, DemoMailbox::count());
        $list = DemoMailbox::all();
        $this->assertStringContainsString('klp.6a@example.org', implode(',', $list[0]['to']));
        $this->assertStringNotContainsString('Bülach', (string) DemoMailbox::find($list[0]['id'])['text'], 'kein Ortsname in der Demo');

        $this->get('/demo/postfach')->assertOk()->assertInertia(fn ($page) => $page->component('demo/postfach')->has('mails', 1));
        $this->get('/demo/postfach/'.$list[0]['id'])->assertOk()->assertInertia(fn ($page) => $page
            ->component('demo/mail')
            ->where('mail.id', $list[0]['id'])
            ->where('mail.text', fn (?string $text): bool => is_string($text) && str_contains($text, '#t=')));
        $this->get('/demo/postfach/'.fake()->uuid())->assertNotFound();
    }

    public function test_postfach_nur_nach_dem_einstieg(): void
    {
        $this->enable();
        $this->get('/demo/postfach')->assertForbidden();
        $this->get('/demo/beispieldateien/demo-primarschule-ahorn.csv')->assertOk();
        $this->get('/demo/beispieldateien/..%2F..%2F.env')->assertNotFound();
        $this->get('/demo/beispieldateien/andere.csv')->assertNotFound();
    }

    public function test_testmodus_auf_dev_bleibt_unveraendert(): void
    {
        config(['registry.test_mode.enabled' => true, 'registry.test_mode.testers' => ['tester@schule.example'], 'app.url' => 'http://localhost']);
        TestMode::markInstance(true);
        $this->assertFalse(DemoMode::enabled());
        $access = DemoMode::createAccessUser();
        $this->assertFalse(TestMode::isTester($access), 'Demo-Zugang gilt ausserhalb der Demo nicht');
        $this->get('/demo')->assertNotFound();
    }

    public function test_demo_code_braucht_mindestlaenge(): void
    {
        $this->enable();
        config(['registry.demo.code' => 'kurz']);
        $this->post('/demo', $this->entry(['code' => 'kurz']))->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_meldung_immer_ueber_die_server_einstellung_und_verbindungen_gesperrt(): void
    {
        $this->enable();
        // Auflage 450: E-Mail-Versand fest über die Umgebung; eine andere Standard-Verbindung erhält die Meldung nie
        $this->assertTrue(MailConnections::locked());
        config(['mail.default' => 'log']);
        $this->post('/demo', $this->entry())->assertRedirect();
        $this->assertSame(1, Mail::mailer('array')->getSymfonyTransport()->messages()->count());
    }

    public function test_einstieg_auch_wenn_die_meldung_scheitert(): void
    {
        $this->enable();
        app()->instance(MailRouting::SERVER, ['mail.default' => 'gibt-es-nicht']);
        $this->post('/demo', $this->entry())->assertRedirect();
        $this->assertAuthenticated();
    }

    public function test_keine_anmeldung_mit_eigenem_konto_in_der_demo(): void
    {
        $this->enable();
        $this->get('/anmelden')->assertRedirect('/demo');
        $this->post('/anmelden', ['email' => 'a@b.example', 'password' => 'x'])->assertNotFound();
    }

    public function test_anhang_als_download(): void
    {
        $this->enable();
        $this->post('/demo', $this->entry());
        DemoMailbox::store((new Email)->from('a@b.example')->to('c@d.example')->subject('Mit Anhang')
            ->text('x')->attach('%PDF-1.4 erfunden', "Formular\nÜbertritt.pdf", 'application/pdf'));
        $id = DemoMailbox::all()[0]['id'];
        $this->get('/demo/postfach/'.$id.'/anhang/0')->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Type', 'application/octet-stream')
            ->assertHeaderContains('Content-Disposition', 'attachment;');
        $this->get('/demo/postfach/'.$id.'/anhang/7')->assertNotFound();
    }
}
