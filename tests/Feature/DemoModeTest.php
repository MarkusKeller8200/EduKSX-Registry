<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Demo\DemoMailbox;
use App\Demo\DemoMode;
use App\Demo\DemoSandbox;
use App\Escola\EscolaClient;
use App\Escola\FakeEscolaClient;
use App\Http\Middleware\UseDemoSandbox;
use App\Models\SendingMunicipality;
use App\Models\TransitionClass;
use App\Models\User;
use App\Testing\TestMode;
use App\Transition\Access\InvitationService;
use App\Transition\Parents\Access\ParentSession;
use EduKSX\Core\Auth\Totp;
use EduKSX\Core\Mail\MailConnections;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Symfony\Component\Mime\Email;
use Tests\Concerns\DemoFixtures;
use Tests\TestCase;

/**
 * Demo-Modus (#162, #240, KONZEPT-ADMIN AD25, AD26): Einstieg ohne Angaben in eine eigene Spielwiese, Arbeit als
 * «Test Alle Rollen», Rollenwechsel wie im Testmodus, Mails nur im Postfach der Spielwiese, Trennung der Besuche
 * (Auflage 820) und statischer Link von Produktion (Auflage 822). Erfundene Daten.
 */
final class DemoModeTest extends TestCase
{
    use DemoFixtures, RefreshDatabase;

    private function sentMessages(): int
    {
        $transport = Mail::mailer()->getSymfonyTransport();

        return $transport instanceof ArrayTransport ? $transport->messages()->count() : -1;
    }

    private function visitor(string $id): User
    {
        return $this->inSandbox($id, fn (): User => User::query()->where('email', DemoMode::VISITOR_EMAIL)->sole());
    }

    public function test_aus_ohne_schalter_in_produktion_und_auf_fremdem_host(): void
    {
        $this->get('/demo')->assertNotFound();
        $this->get('/')->assertInertia(fn ($page) => $page->where('demo', null)->where('demoUrl', null));

        $this->enableDemo();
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

    public function test_link_auf_die_demo_instanz_nur_https_ohne_parameter_und_nicht_der_eigene_host(): void
    {
        // Produktion ohne REGISTRY_DEMO: nur der statische Link (Auflage 822)
        $this->app['env'] = 'production';
        config(['registry.demo.enabled' => false, 'app.url' => 'https://registry.schule.example']);
        $cases = [
            'https://demo-registry.schule.example' => 'https://demo-registry.schule.example',
            'https://demo-registry.schule.example/' => 'https://demo-registry.schule.example/',
            'http://demo-registry.schule.example' => null,
            'https://demo-registry.schule.example/?ref=prod' => null,
            'https://demo-registry.schule.example/#oben' => null,
            'https://jemand:geheim@demo-registry.schule.example' => null,
            'https://registry.schule.example' => null,
            'https://demo.registry.schule.example' => null,
            'javascript:alert(1)' => null,
            '' => null,
        ];
        foreach ($cases as $link => $expected) {
            config(['registry.demo.link' => $link]);
            $this->assertSame($expected, DemoMode::externalLink(), 'Link '.$link);
        }
        config(['registry.demo.link' => 'https://demo-registry.schule.example']);
        $this->assertFalse(DemoMode::enabled());
        $this->get('/')->assertOk()->assertInertia(fn ($page) => $page
            ->where('demoUrl', 'https://demo-registry.schule.example')
            ->where('demoInstance', false)
            ->where('demo', null));
        $this->get('/demo')->assertNotFound();
    }

    public function test_einstieg_ohne_code_und_ohne_angaben_als_test_alle_rollen(): void
    {
        $this->enableDemo();
        $this->prepareTemplate();
        $this->get('/demo')->assertOk()->assertInertia(fn ($page) => $page->component('demo/start')
            ->where('entered', false)->where('codeRequired', false)->where('ready', true));
        $this->get('/')->assertInertia(fn ($page) => $page->where('demoUrl', '/demo')->where('demoCodeRequired', false)
            ->where('demo.entered', false));

        $id = $this->startDemo();
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $id, '128 Bit, nur in der Sitzung');
        $this->assertFileExists(DemoSandbox::databasePath($id));
        $this->assertStringNotContainsString($id, DemoSandbox::databasePath($id), 'Kennung nicht im Pfad (Auflage 820)');
        $this->assertSame(0, $this->sentMessages(), 'keine Meldung beim Einstieg');

        $user = auth()->user();
        $this->assertInstanceOf(User::class, $user);
        $this->assertSame(User::TEST_ALL, $user->role, 'Start als «Test Alle Rollen»');
        $this->assertTrue(TestMode::isPersona($user));
        $visitor = $this->visitor($id);
        $this->assertTrue($this->inSandbox($id, fn (): bool => TestMode::isTester($visitor)));
        $this->assertFalse($this->inSandbox($id, fn (): bool => User::query()->where('is_test_persona', false)->exists()), 'kein Konto des Besuchs');

        // Banner: Demo mit Bestätigungscode, Rollenwechsel ohne «Zurück zu mir»
        $this->get('/verwaltung/einschulungen')->assertOk()->assertInertia(fn ($page) => $page
            ->where('demo.entered', true)
            ->where('demo.code', Totp::code((string) $visitor->two_factor_secret))
            ->where('demo.interest', false)
            ->where('testMode.demo', true)
            ->where('testMode.persona.name', 'Test Alle Rollen'));
        $this->post('/testmodus/zurueck')->assertNotFound();

        $head = $this->inSandbox($id, fn (): User => User::query()->where('email', 'test.schulleitung@'.TestMode::PERSONA_DOMAIN)->sole());
        $this->post('/testmodus/person/'.$head->id)->assertRedirect();
        $this->assertSame($head->id, auth()->id());
        $this->get('/verwaltung/einschulungen')->assertOk()->assertInertia(fn ($page) => $page->where('testMode.persona.name', 'Test Schulleitung'));
    }

    public function test_einstieg_mit_code_nur_wenn_gesetzt(): void
    {
        $this->enableDemo(['registry.demo.code' => 'demo-code-2026-xyz']);
        $this->prepareTemplate();
        $this->get('/demo')->assertInertia(fn ($page) => $page->where('codeRequired', true));
        $this->post('/demo')->assertSessionHasErrors('code');
        $this->post('/demo', ['code' => 'falsch'])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->assertSame(0, DemoSandbox::count());

        config(['registry.demo.code' => 'kurz']);
        $this->post('/demo', ['code' => 'kurz'])->assertSessionHasErrors('code');
        $this->assertGuest();

        config(['registry.demo.code' => 'demo-code-2026-xyz']);
        $this->post('/demo', ['code' => 'demo-code-2026-xyz'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertAuthenticated();
    }

    public function test_ohne_spielwiese_nur_start_einstieg_info_und_hilfe(): void
    {
        $this->enableDemo();
        $this->prepareTemplate();
        foreach (['/', '/demo', '/info', '/info/eltern', '/hilfe', '/rechtliches'] as $path) {
            $this->get($path)->assertOk();
        }
        foreach (['/verwaltung/einschulungen', '/admin', '/demo/postfach', '/uebertritt/uebersicht'] as $path) {
            $this->get($path)->assertRedirect('/demo');
        }
        $this->post('/testmodus/zuruecksetzen')->assertRedirect('/demo');
        $this->get('/anmelden')->assertRedirect('/demo');
        $this->assertSame(0, DemoSandbox::count());
    }

    public function test_besuch_x_erreicht_die_spielwiese_von_besuch_y_nicht(): void
    {
        $this->enableDemo();
        $this->prepareTemplate();
        $x = $this->startDemo();
        $municipality = $this->inSandbox($x, function (): string {
            DemoMailbox::store((new Email)->from('a@b.example')->to('c@d.example')->subject('Nur bei X')->text('x'));

            return SendingMunicipality::query()->create(['name' => 'Primarschule nur bei X'])->id;
        });
        $this->get('/verwaltung/schulen/'.$municipality)->assertOk();
        $this->get('/verwaltung/einschulungen')->assertInertia(fn ($page) => $page->where('demo.mails', 1));

        $this->newVisitor();
        $y = $this->startDemo();
        $this->assertNotSame($x, $y);
        $this->get('/verwaltung/schulen/'.$municipality)->assertNotFound();
        $this->get('/verwaltung/einschulungen')->assertInertia(fn ($page) => $page->where('demo.mails', 0));
        $this->get('/demo/postfach')->assertOk()->assertInertia(fn ($page) => $page->has('mails', 0));
        $this->assertFalse($this->inSandbox($y, fn (): bool => SendingMunicipality::query()->whereKey($municipality)->exists()));
        $this->assertTrue($this->inSandbox($x, fn (): bool => SendingMunicipality::query()->whereKey($municipality)->exists()));
        // Vorlage bleibt unverändert
        $this->assertStringNotContainsString('nur bei X', (string) file_get_contents(DemoSandbox::templatePath()));
    }

    public function test_escola_datei_aus_spielwiese_x_ist_in_y_unsichtbar(): void
    {
        $this->enableDemo();
        $this->prepareTemplate();
        $x = $this->startDemo();
        $this->newVisitor();
        $y = $this->startDemo();
        $escola = app(EscolaClient::class);
        $this->assertInstanceOf(FakeEscolaClient::class, $escola);

        $token = $this->inSandbox($x, function () use ($escola): string {
            $login = $escola->login('demo.besuch', 'beliebig');
            $escola->verifyCode($login->token, FakeEscolaClient::CODE);
            $escola->upload($login->token, 649, 64, 'Nur-bei-X.pdf', '%PDF-1.4 erfunden', false);
            Cache::put('demo-test:inhalt', 'nur bei X');

            return $login->token;
        });

        $this->assertSame(['Nur-bei-X.pdf'], $this->inSandbox($x, fn (): array => $escola->storedFiles(649, 64)));
        $this->assertTrue($this->inSandbox($x, fn (): bool => $escola->isActive($token)));
        // andere Spielwiese und Cache der Instanz sehen nichts davon
        $this->assertSame([], $this->inSandbox($y, fn (): array => $escola->storedFiles(649, 64)));
        $this->assertFalse($this->inSandbox($y, fn (): bool => $escola->isActive($token)));
        $this->assertNull($this->inSandbox($y, fn (): mixed => Cache::get('demo-test:inhalt')));
        $this->assertSame([], $escola->storedFiles(649, 64));
        $this->assertNull(Cache::get('demo-test:inhalt'));

        // Cache liegt im Ordner der Spielwiese und geht mit ihr
        $this->assertDirectoryExists(DemoSandbox::sandboxDirectory().'/'.DemoSandbox::key($x).'/cache');
        DemoSandbox::delete($x);
        $this->assertDirectoryDoesNotExist(DemoSandbox::sandboxDirectory().'/'.DemoSandbox::key($x));
    }

    public function test_abgelaufene_spielwiese_meldet_ab_und_behaelt_das_csrf_token(): void
    {
        $this->enableDemo();
        $this->prepareTemplate();
        $id = $this->startDemo();
        $token = session()->token();
        session([TestMode::SESSION_PARENT => 'x', ParentSession::KEY => ['access_id' => 'x']]);
        DemoSandbox::delete($id);

        $this->get('/demo')->assertOk()->assertInertia(fn ($page) => $page->where('entered', false));
        $this->assertGuest();
        $this->assertNull(session(DemoSandbox::SESSION_KEY));
        $this->assertNull(session(TestMode::SESSION_TESTER));
        $this->assertNull(session(TestMode::SESSION_PARENT));
        $this->assertNull(session(ParentSession::KEY));
        $this->assertSame(UseDemoSandbox::EXPIRED_MESSAGE, session('status'));
        $this->assertSame($token, session()->token(), 'Formular «Demo starten» bleibt gültig (kein 419)');

        // Neustart aus dem offenen Formular mit demselben Token
        $this->post('/demo', ['_token' => $token])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTrue(DemoSandbox::exists(session(DemoSandbox::SESSION_KEY)));
    }

    public function test_waehrend_des_zuruecksetzens_kein_einstieg_und_keine_spielwiese(): void
    {
        $this->enableDemo();
        $this->prepareTemplate();
        $this->startDemo();
        touch(DemoSandbox::resetFlagPath());

        $this->get('/verwaltung/einschulungen')->assertRedirect('/demo');
        $this->assertGuest();
        $this->assertSame(UseDemoSandbox::RESETTING_MESSAGE, session('status'));
        $this->post('/demo')->assertSessionHasErrors(['demo' => 'Die Demo wird gerade vorbereitet. Bitte versuchen Sie es in einer Minute nochmals.']);
        $this->assertSame(1, DemoSandbox::count());

        // veraltete Marke (abgebrochener Lauf) sperrt nicht
        touch(DemoSandbox::resetFlagPath(), time() - 3600);
        $this->startDemo();
    }

    public function test_einstieg_wartet_nicht_endlos_auf_die_sperre(): void
    {
        $this->enableDemo();
        $this->prepareTemplate();
        $other = fopen(DemoSandbox::lockPath(), 'c');
        $this->assertNotFalse($other);
        try {
            // fremder Prozess hält die Sperre exklusiv (z. B. Zurücksetzen)
            $this->assertTrue(flock($other, LOCK_EX | LOCK_NB));
            $this->post('/demo')->assertSessionHasErrors('demo');
            $this->assertSame(0, DemoSandbox::count());
        } finally {
            flock($other, LOCK_UN);
            fclose($other);
        }
        $this->startDemo();
        $this->assertSame(1, DemoSandbox::count());
    }

    public function test_einstieg_trotz_laufender_anfragen_anderer_besuche(): void
    {
        $this->enableDemo();
        $this->prepareTemplate();
        $other = fopen(DemoSandbox::lockPath(), 'c');
        $this->assertNotFalse($other);
        try {
            // anderer Besuch hält die Anfrage-Sperre geteilt (laufende Anfrage): der Einstieg geht trotzdem
            $this->assertTrue(flock($other, LOCK_SH | LOCK_NB));
            $this->startDemo();
            $this->assertSame(1, DemoSandbox::count());
        } finally {
            flock($other, LOCK_UN);
            fclose($other);
        }
    }

    public function test_pfad_der_spielwiese_streng_geprueft(): void
    {
        $this->enableDemo();
        $this->prepareTemplate();
        foreach (['../../etc/passwd', str_repeat('a', 32).'/..', strtoupper(bin2hex(random_bytes(16))), bin2hex(random_bytes(15)), '', null, ['x']] as $bad) {
            $this->assertFalse(DemoSandbox::validId($bad));
            $this->assertFalse(DemoSandbox::exists($bad));
        }
        try {
            DemoSandbox::databasePath('../vorlage');
            $this->fail('Pfad mit ungültiger Kennung');
        } catch (\InvalidArgumentException) {
        }

        // Gefälschte Kennung in der Sitzung: keine Spielwiese, Einstieg neu
        $this->withSession([DemoSandbox::SESSION_KEY => '../vorlage'])->get('/verwaltung/einschulungen')->assertRedirect('/demo');
        $this->assertNull(session(DemoSandbox::SESSION_KEY));
        $this->withSession([DemoSandbox::SESSION_KEY => bin2hex(random_bytes(16))])->get('/verwaltung/einschulungen')->assertRedirect('/demo');
        $this->assertSame(0, DemoSandbox::count());
    }

    public function test_obergrenze_und_fehlende_vorlage(): void
    {
        $this->enableDemo(['registry.demo.max_sandboxes' => 1]);
        $this->post('/demo')->assertSessionHasErrors('demo');
        $this->assertGuest();

        $this->prepareTemplate();
        $this->startDemo();
        $this->newVisitor();
        $this->post('/demo')->assertSessionHasErrors(['demo' => 'Die Demo ist im Moment ausgelastet. Bitte versuchen Sie es später nochmals.']);
        $this->assertSame(1, DemoSandbox::count());
    }

    public function test_neustart_ersetzt_die_spielwiese(): void
    {
        $this->enableDemo();
        $this->prepareTemplate();
        $first = $this->startDemo();
        session([TestMode::SESSION_PARENT => 'x', ParentSession::KEY => ['access_id' => 'x']]);
        $second = $this->startDemo();
        $this->assertNotSame($first, $second);
        $this->assertNull(session(TestMode::SESSION_PARENT), 'Sicht der Eltern endet mit der Spielwiese');
        $this->assertNull(session(ParentSession::KEY));
        $this->post('/testmodus/zuruecksetzen')->assertNotFound();
        $this->assertFalse(DemoSandbox::exists($first));
        $this->assertSame(1, DemoSandbox::count());
    }

    public function test_bestaetigung_mit_dem_code_aus_dem_banner(): void
    {
        $this->enableDemo();
        $this->prepareTemplate();
        $visitor = $this->visitor($this->startDemo());

        $this->post('/bestaetigen', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post('/bestaetigen', ['code' => Totp::code((string) $visitor->two_factor_secret)])->assertSessionHasNoErrors()
            ->assertSessionHas(TwoFactor::SESSION_STEP_UP);
    }

    public function test_drosseln_je_spielwiese_getrennt(): void
    {
        $this->enableDemo();
        $this->prepareTemplate();
        $this->startDemo();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/bestaetigen', ['code' => '000000'])->assertSessionHasErrors('code');
        }
        $this->post('/bestaetigen', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertStringContainsString('Zu viele Versuche', (string) session('errors')->first('code'));

        // anderer Besuch mit derselben Testperson (gleiche ID in jeder Kopie): nicht gesperrt
        $this->newVisitor();
        $visitor = $this->visitor($this->startDemo());
        $this->post('/bestaetigen', ['code' => Totp::code((string) $visitor->two_factor_secret)])->assertSessionHasNoErrors()
            ->assertSessionHas(TwoFactor::SESSION_STEP_UP);
    }

    public function test_mails_landen_im_postfach_der_spielwiese_mit_klickbaren_links_der_demo(): void
    {
        $this->enableDemo();
        $this->prepareTemplate();
        $id = $this->startDemo();
        $before = $this->sentMessages();

        $this->inSandbox($id, function (): void {
            $class = TransitionClass::query()->whereHas('teachers')->orderBy('name')->firstOrFail();
            app(InvitationService::class)->issue($class, $class->teachers()->firstOrFail());
        });

        $this->assertSame($before, $this->sentMessages(), 'keine Mail verlässt den Server');
        $list = $this->inSandbox($id, fn (): array => DemoMailbox::all());
        $this->assertCount(1, $list);
        $this->assertMatchesRegularExpression('/@primar-[a-z]+\.example/', implode(',', $list[0]['to']));
        $this->assertDirectoryExists(DemoSandbox::mailDirectory($id));

        $this->get('/demo/postfach')->assertOk()->assertInertia(fn ($page) => $page->component('demo/postfach')->has('mails', 1));
        $this->get('/demo/postfach/'.$list[0]['id'])->assertOk()->assertInertia(fn ($page) => $page
            ->component('demo/mail')
            ->where('origin', rtrim(url('/'), '/'))
            ->where('mail.id', $list[0]['id'])
            ->where('mail.text', fn (?string $text): bool => is_string($text) && str_contains($text, rtrim(url('/'), '/').'/uebertritt#t=')));
        $this->get('/demo/postfach/'.fake()->uuid())->assertNotFound();
    }

    public function test_ohne_spielwiese_wird_eine_mail_verworfen(): void
    {
        $this->enableDemo();
        Mail::raw('Erfunden', fn ($m) => $m->to('jemand@schule.example')->subject('Ohne Spielwiese'));
        $this->assertSame(0, $this->sentMessages());
        $this->assertSame(0, DemoMailbox::count());
    }

    public function test_beispieldateien_ohne_einstieg(): void
    {
        $this->enableDemo();
        $this->get('/demo/beispieldateien/demo-primarschule-ahorn.csv')->assertOk();
        $this->get('/demo/beispieldateien/..%2F..%2F.env')->assertNotFound();
        $this->get('/demo/beispieldateien/andere.csv')->assertNotFound();
    }

    public function test_testmodus_auf_dev_bleibt_unveraendert(): void
    {
        config(['registry.test_mode.enabled' => true, 'registry.test_mode.testers' => ['tester@schule.example'], 'app.url' => 'http://localhost']);
        TestMode::markInstance(true);
        $this->assertFalse(DemoMode::enabled());
        $all = collect(TestMode::personas())->firstOrFail(fn (User $u): bool => $u->role === User::TEST_ALL);
        $this->assertFalse(TestMode::isTester($all), '«Test Alle Rollen» ist ausserhalb der Demo keine Tester:in');
        $this->assertFalse(DemoMode::isVisitorAccount($all));
        $this->get('/demo')->assertNotFound();
    }

    public function test_konto_des_besuchs_laesst_sich_nicht_aendern(): void
    {
        $this->enableDemo();
        $this->prepareTemplate();
        $id = $this->startDemo();
        $this->inSandbox($id, function (): void {
            $visitor = User::query()->where('email', DemoMode::VISITOR_EMAIL)->sole();
            $admin = User::query()->where('email', 'test.admin@'.TestMode::PERSONA_DOMAIN)->sole();
            $this->assertNotNull(TestMode::denial($admin, $visitor));
            $this->assertNull(TestMode::denial($visitor, $admin));
        });
    }

    public function test_versand_fest_ueber_die_umgebung_und_sitzungen_nicht_in_der_datenbank(): void
    {
        config(['session.driver' => 'database', 'cache.default' => 'database', 'queue.default' => 'database']);
        $this->enableDemo();
        // Auflage 470: E-Mail-Versand fest über die Umgebung; Spielwiese: Sitzung, Cache und Warteschlange ohne Datenbank
        $this->assertTrue(MailConnections::locked());
        $this->assertSame('file', config('session.driver'));
        $this->assertSame('file', config('cache.default'));
        $this->assertSame('sync', config('queue.default'));
        $this->assertSame('fake', config('registry.signature.driver'));
        $this->assertSame('fake', config('registry.escola.driver'));
        $this->assertStringStartsNotWith('__Host-', (string) config('session.cookie'), 'lokal ohne https');

        // Auflage 821: auf der Demo-Instanz (https) Sitzungscookie nur für den eigenen Host
        config(['app.url' => 'https://registry.demo.eduksx.ch', 'session.domain' => '.eduksx.ch']);
        DemoMode::applyConfig();
        DemoMode::applyConfig();
        $this->assertStringStartsWith('__Host-', (string) config('session.cookie'));
        $this->assertStringStartsNotWith('__Host-__Host-', (string) config('session.cookie'));
        $this->assertNull(config('session.domain'));
        $this->assertTrue(config('session.secure'));
    }

    public function test_keine_anmeldung_mit_eigenem_konto_in_der_demo(): void
    {
        $this->enableDemo();
        $this->prepareTemplate();
        $this->startDemo();
        $this->post('/abmelden');
        $this->get('/anmelden')->assertRedirect('/demo');
        $this->post('/anmelden', ['email' => 'a@b.example', 'password' => 'x'])->assertRedirect('/demo');
    }

    public function test_anhang_als_download(): void
    {
        $this->enableDemo();
        $this->prepareTemplate();
        $sandbox = $this->startDemo();
        $id = $this->inSandbox($sandbox, function (): string {
            DemoMailbox::store((new Email)->from('a@b.example')->to('c@d.example')->subject('Mit Anhang')
                ->text('x')->attach('%PDF-1.4 erfunden', "Formular\nÜbertritt.pdf", 'application/pdf'));

            return DemoMailbox::all()[0]['id'];
        });
        $this->get('/demo/postfach/'.$id.'/anhang/0')->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Type', 'application/octet-stream')
            ->assertHeaderContains('Content-Disposition', 'attachment;');
        $this->get('/demo/postfach/'.$id.'/anhang/7')->assertNotFound();
    }
}
