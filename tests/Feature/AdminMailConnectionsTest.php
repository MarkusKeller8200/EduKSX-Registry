<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Jobs\SendTransitionMail;
use App\Models\EmailDispatch;
use App\Models\TransitionRound;
use App\Support\MailFailureReason;
use App\Support\MailHostGuard;
use App\Support\MailRouting;
use App\Support\RegistrySettings;
use App\Testing\TestMode;
use EduKSX\Core\Mail\MailConnection;
use EduKSX\Core\Mail\MailConnections;
use EduKSX\Core\Mail\Transport\SmtpHost;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/**
 * Administration › Einstellungen › E-Mail-Versand (#107, #108): Baustein von eduksx/core unter den Routen von registry
 * mit den Datenschutz-Auflagen 280–285. Nur erfundene Daten, Adressen unter .example, Passwörter erfunden.
 */
final class AdminMailConnectionsTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/admin/einstellungen/e-mail-verbindungen';

    private const PASSWORD = 'Erfundenes-Passwort-4711';

    protected function setUp(): void
    {
        parent::setUp();
        config(['eduksx.mail.environment' => false, 'registry.accounts.allowed_domains' => ['schule.example']]);
        // keine echte DNS-Abfrage in Tests
        MailHostGuard::resolveUsing(fn (string $host): array => match ($host) {
            'intern.schule.example' => ['192.168.10.5'],
            'loopback.schule.example' => ['127.0.0.1'],
            'ula.schule.example' => ['fd12:3456:789a::25'],
            'linklocal.schule.example' => ['169.254.10.1'],
            'messnetz.schule.example' => ['198.18.0.1'],
            default => ['9.9.9.9'],
        });
    }

    protected function tearDown(): void
    {
        MailHostGuard::resolveUsing(null);
        SmtpHost::resolveUsing(null);
        parent::tearDown();
    }

    /** @return array<string, mixed> */
    private function smtp(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Schulverwaltung SMTP',
            'provider' => 'smtp',
            'from_address' => 'registry@schule.example',
            'from_name' => 'Registry Sek',
            'reply_to' => 'sekretariat@schule.example',
            'host' => 'smtp.schule.example',
            'port' => 587,
            'encryption' => 'starttls',
            'username' => 'versand@schule.example',
            'password' => self::PASSWORD,
        ];
    }

    /** @return array<string, mixed> */
    private function logOnly(string $name = 'Nur Protokoll', string $from = 'versand@schule.example'): array
    {
        return ['name' => $name, 'provider' => 'log', 'from_address' => $from];
    }

    private function create(array $input): string
    {
        return (string) $this->postJson(self::BASE, $input)->assertCreated()->json('id');
    }

    public function test_rechte(): void
    {
        $this->getJson(self::BASE)->assertUnauthorized();
        $this->signIn('admin');
        $id = $this->create($this->logOnly());
        $this->postJson(self::BASE.'/'.$id.'/test', ['to' => 'empfang@schule.example'])->assertOk();
        $before = MailConnection::query()->findOrFail($id)->toArray();

        foreach (['reader', 'editor', 'school_head', 'secretariat', 'special_needs'] as $role) {
            $this->signIn($role);
            $this->getJson(self::BASE)->assertForbidden();
            $this->postJson(self::BASE, $this->smtp())->assertForbidden();
            $this->putJson(self::BASE.'/'.$id, $this->logOnly('Fremd'))->assertForbidden();
            $this->deleteJson(self::BASE.'/'.$id)->assertForbidden();
            $this->postJson(self::BASE.'/'.$id.'/default')->assertForbidden();
            $this->postJson(self::BASE.'/'.$id.'/active', ['active' => false])->assertForbidden();
            $this->postJson(self::BASE.'/'.$id.'/test', ['to' => 'empfang@schule.example'])->assertForbidden();
            $this->get('/admin/mail/zweiter-faktor')->assertForbidden();
            $this->get('/admin/mail/verbindungen')->assertForbidden();
        }
        $this->assertSame(1, MailConnection::query()->count());
        $this->assertEquals($before, MailConnection::query()->findOrFail($id)->toArray(), 'unverändert, weiter geprüft');
        $this->assertSame(1, DB::table('security_events')->where('action', 'mail.connection_tested')->count());

        $this->signIn('admin');
        $this->getJson(self::BASE)->assertOk()->assertJsonPath('locked', false)->assertJsonCount(1, 'connections');
    }

    public function test_testmail_nennt_einen_klaren_grund_ohne_serverangaben(): void
    {
        $this->signIn('admin');
        // smtp.schule.example lässt sich im Transport nicht auflösen (ohne echte DNS-Abfrage): Core scheitert, registry
        // nennt den Grund (#143)
        SmtpHost::resolveUsing(fn (string $host): array => []);
        $id = $this->create($this->smtp());
        $response = $this->postJson(self::BASE.'/'.$id.'/test', ['to' => 'empfang@schule.example'])
            ->assertStatus(422)
            ->assertJsonPath('reason', 'connect')
            ->assertJsonPath('errors.to.0', MailFailureReason::message('connect', null));
        $body = (string) $response->getContent();
        foreach (['smtp.schule.example', 'versand@schule.example', self::PASSWORD, 'TransportException'] as $secret) {
            $this->assertStringNotContainsString($secret, $body);
        }
        $event = DB::table('security_events')->where('action', 'mail.connection_test_reason')->first();
        $this->assertNotNull($event);
        foreach (['smtp.schule.example', 'versand@schule.example', 'empfang@schule.example', self::PASSWORD] as $secret) {
            $this->assertStringNotContainsString($secret, json_encode($event) ?: '');
        }
    }

    /**
     * Die Oberfläche ruft die Endpunkte ohne Schrägstrich am Pfadende auf (resources/js/lib/mail-client.ts): Apache
     * (public/.htaccess) leitet `…/` mit 301 um, und aus POST würde GET. Übersicht und Anlegen über den Pfad ohne
     * Schrägstrich.
     */
    public function test_anlegen_ueber_pfad_ohne_schraegstrich(): void
    {
        $this->assertFalse(str_ends_with(self::BASE, '/'));
        $this->assertStringContainsString('R=301', (string) file_get_contents(public_path('.htaccess')), 'Annahme: Umleitung mit 301');

        $this->signIn('admin');
        $this->getJson(self::BASE)->assertOk()->assertJsonPath('connections', []);
        $response = $this->postJson(self::BASE, $this->logOnly())->assertCreated();
        $this->assertSame(1, MailConnection::query()->count());
        $this->assertSame((string) $response->json('id'), MailConnection::query()->value('id'));
        $this->getJson(self::BASE)->assertOk()->assertJsonCount(1, 'connections');
    }

    public function test_aendern_nur_mit_frischer_bestaetigung_lesen_ohne(): void
    {
        $this->signIn('admin');
        $id = $this->create($this->logOnly());

        $this->travel(11)->minutes();
        $this->getJson(self::BASE)->assertOk()->assertJsonCount(1, 'connections');
        $this->postJson(self::BASE, $this->logOnly('Zweite'))->assertStatus(423);
        $this->putJson(self::BASE.'/'.$id, $this->logOnly('Neu'))->assertStatus(423);
        $this->deleteJson(self::BASE.'/'.$id)->assertStatus(423);
        $this->postJson(self::BASE.'/'.$id.'/default')->assertStatus(423);
        $this->postJson(self::BASE.'/'.$id.'/active', ['active' => false])->assertStatus(423);
        $this->postJson(self::BASE.'/'.$id.'/test', ['to' => 'empfang@schule.example'])->assertStatus(423);
        $this->assertSame(1, MailConnection::query()->count());
        $this->assertSame('Nur Protokoll', MailConnection::query()->value('name'));
    }

    public function test_endpunkte_von_core_sind_aus(): void
    {
        $this->signIn('admin');
        $this->get('/admin/mail-connections')->assertNotFound();
        $this->getJson('/admin/mail-connections')->assertNotFound();
        $this->postJson('/admin/mail-connections', $this->smtp())->assertNotFound();
        $this->assertFalse(config('eduksx.mail.routes'));
    }

    public function test_anlegen_aendern_loeschen_mit_protokoll_ohne_adressen_und_geheimnisse(): void
    {
        $this->signIn('admin');
        Cache::forget('illuminate:queue:restart');

        $response = $this->postJson(self::BASE, $this->smtp())->assertCreated();
        $id = (string) $response->json('id');
        $this->assertSame(['password'], $response->json('secrets_set'));
        $this->assertNotNull(Cache::get('illuminate:queue:restart'), 'queue:restart nach dem Anlegen');

        $second = $this->create($this->logOnly());
        $this->putJson(self::BASE.'/'.$id, $this->smtp(['name' => 'Schulverwaltung', 'password' => '']))->assertOk();
        $this->assertSame(self::PASSWORD, MailConnection::query()->findOrFail($id)->secret('password'), 'leeres Passwort behält das bisherige');
        $this->postJson(self::BASE.'/'.$second.'/default')->assertOk();
        $this->postJson(self::BASE.'/'.$id.'/active', ['active' => false])->assertOk();
        $this->deleteJson(self::BASE.'/'.$id)->assertNoContent();

        $actions = DB::table('security_events')->where('action', 'like', 'mail.connection_%')->orderBy('id')->pluck('action')->all();
        $this->assertSame([
            // seit eduksx/core 0.8 von Core protokolliert (#117), nicht mehr doppelt von registry
            'mail.connection_created', 'mail.connection_created', 'mail.connection_updated',
            'mail.connection_default_set', 'mail.connection_deactivated', 'mail.connection_deleted',
        ], $actions);

        // Auflagen 282, 285: keine Adressen, kein Server, kein Benutzer, keine Zugangsdaten in Protokoll, Historie,
        // Antworten und Props
        $forbidden = [self::PASSWORD, 'schule.example', 'smtp.schule', 'versand@'];
        $events = DB::table('security_events')->where('action', 'like', 'mail.connection_%')->pluck('details')->implode(' ');
        $history = DB::table('data_changes')->where('subject_type', 'mail_connections')->pluck('changes')->implode(' ');
        $this->assertNotSame('', $history);
        $overview = $this->getJson(self::BASE)->assertOk()->getContent();
        $page = json_encode($this->get('/admin/mail/verbindungen')->assertOk()->viewData('page'), JSON_THROW_ON_ERROR);
        foreach ($forbidden as $needle) {
            $this->assertStringNotContainsString($needle, $events, 'Sicherheitsprotokoll: '.$needle);
            $this->assertStringNotContainsString($needle, $history, 'Historie: '.$needle);
        }
        $this->assertStringNotContainsString(self::PASSWORD, (string) $overview);
        $this->assertStringNotContainsString(self::PASSWORD, $page);
        $this->assertStringNotContainsString('credentials', (string) $overview);
        $this->assertStringContainsString('"credentials":"changed"', $history);
    }

    public function test_nur_adressen_aus_erlaubten_domains(): void
    {
        $this->signIn('admin');
        $this->postJson(self::BASE, $this->smtp(['from_address' => 'absender@fremd.example']))
            ->assertStatus(422)->assertJsonValidationErrors(['from_address']);
        $this->postJson(self::BASE, $this->smtp(['reply_to' => 'antwort@fremd.example']))
            ->assertStatus(422)->assertJsonValidationErrors(['reply_to']);
        $this->assertSame(0, MailConnection::query()->count());

        $id = $this->create($this->logOnly());
        $this->putJson(self::BASE.'/'.$id, $this->logOnly('Nur Protokoll', 'absender@fremd.example'))
            ->assertStatus(422)->assertJsonValidationErrors(['from_address']);
        // Empfänger der Testmail frei (#320, Auflage 1211)
        $this->postJson(self::BASE.'/'.$id.'/test', ['to' => 'person@fremd.example'])->assertOk();

        $rejected = DB::table('security_events')->where('action', 'mail.connection_rejected')->pluck('details')->implode(' ');
        $this->assertStringContainsString('from_address', $rejected);
        $this->assertStringNotContainsString('fremd.example', $rejected);
    }

    public function test_smtp_server_ohne_interne_adressen_und_nur_bekannte_ports(): void
    {
        $this->signIn('admin');
        foreach (['127.0.0.1', '10.0.0.5', 'localhost', 'mailhog', 'mail.localhost', 'intern.schule.example', 'loopback.schule.example', 'ula.schule.example', 'linklocal.schule.example', 'messnetz.schule.example'] as $host) {
            $this->postJson(self::BASE, $this->smtp(['host' => $host]))->assertStatus(422)->assertJsonValidationErrors(['host']);
        }
        // einzige Quelle für Speichern und Versand (#1037)
        $this->assertSame([25, 465, 587, 2525], SmtpHost::ports());
        foreach ([22, 3306, 2526] as $port) {
            $this->postJson(self::BASE, $this->smtp(['port' => $port]))->assertStatus(422)->assertJsonValidationErrors(['port']);
        }
        $this->assertSame(0, MailConnection::query()->count());

        foreach ([25, 465, 587, 2525] as $port) {
            $this->postJson(self::BASE, $this->smtp(['name' => 'Port '.$port, 'port' => $port]))->assertCreated();
        }

        // vor der Testmail erneut: der Name zeigt inzwischen ins interne Netz
        $id = (string) MailConnection::query()->where('name', 'Port 587')->value('id');
        MailHostGuard::resolveUsing(fn (string $host): array => ['192.168.1.25']);
        $this->postJson(self::BASE.'/'.$id.'/test', ['to' => 'empfang@schule.example'])
            ->assertStatus(422)->assertJsonValidationErrors(['host']);
        $this->assertNull(MailConnection::query()->findOrFail($id)->verified_at);
    }

    public function test_testmail_hoechstens_fuenf_je_minute(): void
    {
        $this->signIn('admin');
        $id = $this->create($this->logOnly());
        for ($i = 1; $i <= 5; $i++) {
            $this->postJson(self::BASE.'/'.$id.'/test', ['to' => 'empfang@schule.example'])->assertOk()->assertJsonPath('id', $id);
        }
        $this->postJson(self::BASE.'/'.$id.'/test', ['to' => 'empfang@schule.example'])->assertStatus(429);
        $this->assertNotNull(MailConnection::query()->findOrFail($id)->verified_at);
        $this->assertSame(5, DB::table('security_events')->where('action', 'mail.connection_tested')->count());
        // Änderungen haben eine eigene Grenze
        $this->putJson(self::BASE.'/'.$id, $this->logOnly('Umbenannt'))->assertOk();
    }

    public function test_testmodus_leitet_jeden_mailer_um(): void
    {
        $this->signIn('admin');
        $default = $this->create($this->logOnly('Standard'));
        $inactive = $this->create($this->logOnly('Ersatz'));
        $this->postJson(self::BASE.'/'.$inactive.'/active', ['active' => false])->assertOk();

        config(['registry.test_mode.enabled' => true, 'app.url' => 'http://localhost']);
        $this->assertTrue(TestMode::configured());
        /** @var list<Email> $sent */
        $sent = [];
        Event::listen(MessageSent::class, function (MessageSent $event) use (&$sent): void {
            $message = $event->sent->getOriginalMessage();
            if ($message instanceof Email) {
                $sent[] = $message;
            }
        });

        // Mailer einer Verbindung (nicht der Standard-Mailer beim Start)
        Mail::mailer('eduksx-'.$default)->raw('Erfundener Inhalt.', fn ($message) => $message
            ->to('klp@schule.example')->cc('kopie@schule.example')->bcc('blind@schule.example')->subject('Zugang'));
        // Testmail über eine inaktive Verbindung (eigener, kurzlebiger Mailer): an die eingegebene Adresse (#320, Auflage 1211)
        $this->postJson(self::BASE.'/'.$inactive.'/test', ['to' => 'empfang@fremd.example'])->assertOk();

        $this->assertCount(2, $sent);
        [$other, $test] = $sent;
        $this->assertSame([TestMode::MAIL_RECIPIENT], array_map(fn ($a) => $a->getAddress(), $other->getTo()));
        $this->assertSame([], $other->getCc());
        $this->assertSame([], $other->getBcc());
        $this->assertStringStartsWith('[Test] ', (string) $other->getSubject());
        $this->assertSame(['empfang@fremd.example'], array_map(fn ($a) => $a->getAddress(), $test->getTo()));
        $this->assertStringStartsNotWith('[Test] ', (string) $test->getSubject());

        // danach leitet der Testmodus wieder um
        Mail::mailer('eduksx-'.$default)->raw('Erfundener Inhalt.', fn ($message) => $message->to('klp@schule.example')->subject('Zugang'));
        $this->assertSame([TestMode::MAIL_RECIPIENT], array_map(fn ($a) => $a->getAddress(), $sent[2]->getTo()));
        $this->assertFalse(MailConnection::query()->findOrFail($inactive)->is_active, 'Verbindung bleibt inaktiv');
    }

    /**
     * Auflage 400: Test-Postfach aus REGISTRY_TEST_MODE_MAIL_TO nur für eine Tester:in aus den erlaubten Domains (Liste
     * nicht leer) und nur auf markierter Testinstanz; die Testmail kommt dort an.
     */
    public function test_testmodus_sendet_an_test_postfach(): void
    {
        $this->signIn('admin');
        $connection = $this->create($this->logOnly('Standard'));
        $mailbox = 'test.postfach@schule.example';
        config([
            'registry.test_mode.enabled' => true,
            'app.url' => 'http://localhost',
            'registry.accounts.allowed_domains' => ['schule.example'],
            'registry.test_mode.testers' => [$mailbox],
        ]);
        TestMode::markInstance(true);

        // ungültig, fremde Domain, Domain der Testpersonen, keine Tester:in: weiter die reservierte Domain
        foreach (['', 'kein-mail', 'jemand@fremd.example', 'x@'.TestMode::PERSONA_DOMAIN, 'andere@schule.example'] as $value) {
            config(['registry.test_mode.mail_to' => $value]);
            $this->assertSame(TestMode::MAIL_RECIPIENT, TestMode::mailRecipient(), $value);
        }
        // leere Liste erlaubter Domains: kein Test-Postfach
        config(['registry.test_mode.mail_to' => $mailbox, 'registry.accounts.allowed_domains' => []]);
        $this->assertSame(TestMode::MAIL_RECIPIENT, TestMode::mailRecipient());
        config(['registry.accounts.allowed_domains' => ['schule.example']]);
        // ohne Markierung als Testinstanz: kein Test-Postfach
        TestMode::markInstance(false);
        $this->assertSame(TestMode::MAIL_RECIPIENT, TestMode::mailRecipient());
        TestMode::markInstance(true);

        config(['registry.test_mode.mail_to' => ' Test.Postfach@Schule.example ']);
        $this->assertSame($mailbox, TestMode::mailRecipient());

        /** @var list<Email> $sent */
        $sent = [];
        Event::listen(MessageSent::class, function (MessageSent $event) use (&$sent): void {
            $message = $event->sent->getOriginalMessage();
            if ($message instanceof Email) {
                $sent[] = $message;
            }
        });
        Mail::mailer('eduksx-'.$connection)->raw('Erfundener Inhalt.', fn ($message) => $message->to('klp@schule.example')->subject('Zugang'));
        // Testmail einer Verbindung: an die eingegebene Adresse, nicht ins Test-Postfach (#320, Auflage 1211)
        $this->postJson(self::BASE.'/'.$connection.'/test', ['to' => 'empfang@fremd.example'])->assertOk();

        $this->assertCount(2, $sent);
        $this->assertSame([$mailbox], array_map(fn ($a) => $a->getAddress(), $sent[0]->getTo()));
        $this->assertStringStartsWith('[Test] ', (string) $sent[0]->getSubject());
        $this->assertSame(['empfang@fremd.example'], array_map(fn ($a) => $a->getAddress(), $sent[1]->getTo()));
        $this->assertNotNull(MailConnection::query()->findOrFail($connection)->verified_at, 'Verbindung geprüft');
    }

    /** @return \ArrayObject<int, array{mailer: string, message: Email}> versandte Mails mit Mailer */
    private function recordSent(): \ArrayObject
    {
        $sent = new \ArrayObject;
        Event::listen(MessageSent::class, function (MessageSent $event) use ($sent): void {
            $message = $event->sent->getOriginalMessage();
            if ($message instanceof Email) {
                $sent[] = ['mailer' => (string) ($event->data['mailer'] ?? ''), 'message' => $message];
            }
        });

        return $sent;
    }

    /**
     * Eine Standard-Verbindung versendet erst nach einer erfolgreichen Testmail (Review PR #129): bis dahin
     * Server-Einstellung (MAIL_*) mit dem Absender der Einstellungen – wie der Hinweis der Komponente sagt.
     */
    public function test_ungepruefte_standard_verbindung_versendet_nicht(): void
    {
        $this->signIn('admin');
        app(Settings::class)->set(['mail.from_address' => 'registry@schule.example', 'mail.from_name' => 'Registry Sek'], null);
        $sent = $this->recordSent();
        $id = $this->create($this->logOnly('Standard', 'versand@schule.example'));

        $this->assertSame('array', config('mail.default'));
        $this->assertNull(MailRouting::activeConnection());
        $this->assertTrue(RegistrySettings::senderFromSettings());
        Mail::raw('Erfundener Inhalt.', fn ($message) => $message->to('klp@schule.example')->subject('Zugang'));
        $this->assertSame('array', $sent[0]['mailer']);
        $this->assertSame('registry@schule.example', $sent[0]['message']->getFrom()[0]->getAddress());
        $this->getJson(self::BASE)->assertOk()->assertJsonPath('configured', false);

        // Testmail über die Verbindung: eigener Absender, nicht der aus den Einstellungen; danach geprüft und verwendet
        $this->postJson(self::BASE.'/'.$id.'/test', ['to' => 'empfang@schule.example'])->assertOk();
        $this->assertSame('eduksx-'.$id, $sent[1]['mailer']);
        $this->assertSame('versand@schule.example', $sent[1]['message']->getFrom()[0]->getAddress());
        $this->assertSame('eduksx-'.$id, config('mail.default'));
        $this->assertFalse(RegistrySettings::senderFromSettings());

        // jede Änderung setzt «geprüft» zurück: wieder die Server-Einstellung
        $this->putJson(self::BASE.'/'.$id, $this->logOnly('Standard neu', 'versand@schule.example'))->assertOk();
        $this->assertSame('array', config('mail.default'));
        $this->assertNotSame('versand@schule.example', config('mail.from.address'));
        Mail::raw('Erfundener Inhalt.', fn ($message) => $message->to('klp@schule.example')->subject('Zugang'));
        $this->assertSame('array', $sent[2]['mailer']);
        $this->assertSame('registry@schule.example', $sent[2]['message']->getFrom()[0]->getAddress());

        // Standard-Verbindung gelöscht: Server-Einstellung (Core setzt mail.default dabei nicht zurück)
        $this->postJson(self::BASE.'/'.$id.'/test', ['to' => 'empfang@schule.example'])->assertOk();
        $this->assertSame('eduksx-'.$id, config('mail.default'));
        $this->deleteJson(self::BASE.'/'.$id)->assertNoContent();
        $this->assertSame('array', config('mail.default'));
    }

    public function test_absender_der_standard_verbindung_ist_massgebend(): void
    {
        $this->signIn('admin');
        app(Settings::class)->set(['mail.from_address' => 'registry@schule.example', 'mail.from_name' => 'Registry Sek'], null);
        $this->assertTrue(RegistrySettings::senderFromSettings());

        $id = $this->create($this->logOnly('Standard', 'versand@schule.example'));
        // ungeprüft: Absender der Einstellungen bleibt änderbar
        $this->get('/admin/mail/verbindungen')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('sender.0.key', 'mail.from_name')
            ->where('sender.0.locked', false)
            ->where('sender.1.value', 'registry@schule.example'));
        $this->postJson(self::BASE.'/'.$id.'/test', ['to' => 'empfang@schule.example'])->assertOk();
        $this->assertFalse(RegistrySettings::senderFromSettings());

        $sent = $this->recordSent();
        Mail::raw('Erfundener Inhalt.', fn ($message) => $message->to('klp@schule.example')->subject('Zugang'));
        $this->assertCount(1, $sent);
        $this->assertSame('versand@schule.example', $sent[0]['message']->getFrom()[0]->getAddress());

        // Einstellungen: Absender schreibgeschützt, ohne «Vorgabe», Eingaben werden übergangen
        $this->get('/admin/mail/verbindungen')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('sender.0.key', 'mail.from_name')
            ->where('sender.0.locked', true)
            ->where('sender.0.hint', fn (string $hint): bool => str_contains($hint, '«Standard»'))
            ->where('sender.1.value', 'versand@schule.example')
            ->where('mail.endpoint', self::BASE)
            ->where('mail.locked', false));
        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        $this->put('/admin/mail/absender', ['values' => ['mail.from_address' => 'neu@schule.example']])->assertSessionHasNoErrors();
        app(Settings::class)->flush();
        $this->assertSame('registry@schule.example', app(Settings::class)->string('mail.from_address'));

        // über die Umgebung gesperrt: wieder die Einstellungen
        config(['eduksx.mail.environment' => true]);
        $this->assertTrue(RegistrySettings::senderFromSettings());
        $this->getJson(self::BASE)->assertOk()->assertJsonPath('locked', true)->assertJsonPath('connections', []);
        $this->postJson(self::BASE, $this->logOnly('Gesperrt'))->assertStatus(409);
    }

    public function test_testmail_bei_gesperrtem_versand_abgewiesen(): void
    {
        $this->signIn('admin');
        $id = $this->create($this->logOnly());
        config(['eduksx.mail.environment' => true]);
        $sent = $this->recordSent();

        $this->postJson(self::BASE.'/'.$id.'/test', ['to' => 'empfang@schule.example'])->assertStatus(409);
        $this->assertCount(0, $sent);
        $this->assertNull(MailConnection::query()->findOrFail($id)->verified_at);
        $this->assertSame(0, DB::table('security_events')->where('action', 'mail.connection_tested')->count());
    }

    public function test_anbieter_log_nur_in_entwicklung_und_test(): void
    {
        $this->signIn('admin');
        $id = $this->create($this->logOnly());

        $this->withoutMiddleware(PreventRequestForgery::class);
        $this->app->detectEnvironment(fn (): string => 'production');
        $this->postJson(self::BASE, $this->logOnly('Zweite'))->assertStatus(422)->assertJsonValidationErrors(['provider']);
        $this->putJson(self::BASE.'/'.$id, $this->logOnly('Umbenannt'))->assertStatus(422)->assertJsonValidationErrors(['provider']);
        $this->assertSame(1, MailConnection::query()->count());
        $this->assertSame('Nur Protokoll', MailConnection::query()->value('name'));
        $this->assertSame(2, DB::table('security_events')->where('action', 'mail.connection_rejected')->count());
        // andere Anbieter weiter erlaubt
        $this->postJson(self::BASE, $this->smtp())->assertCreated();

        // wie Core (#117): nur local und testing; dev (staging) nicht mehr
        $this->app->detectEnvironment(fn (): string => 'staging');
        $this->postJson(self::BASE, $this->logOnly('Protokoll staging'))->assertStatus(422)->assertJsonValidationErrors(['provider']);
        foreach (['local', 'testing'] as $environment) {
            $this->app->detectEnvironment(fn (): string => $environment);
            $this->postJson(self::BASE, $this->logOnly('Protokoll '.$environment))->assertCreated();
        }
    }

    public function test_log_verbindung_in_produktion_nie_aktiv(): void
    {
        $this->signIn('admin');
        $id = $this->create($this->logOnly());
        MailConnection::query()->whereKey($id)->update(['verified_at' => now()]);
        $this->assertSame($id, MailRouting::activeConnection()?->id);

        $this->app->detectEnvironment(fn (): string => 'production');
        $this->assertNull(MailRouting::activeConnection());
    }

    public function test_hinweis_zweiter_faktor_vor_dem_dialog(): void
    {
        $user = $this->signIn('admin');
        $this->get('/admin/mail/verbindungen')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('mail.step_up_fresh', true)
            ->where('mail.step_up_url', '/admin/mail/zweiter-faktor?zurueck=verbindungen')
            ->where('mail.allowed_domains', ['schule.example'])
            ->where('mail.test_recipient', $user->email));
        $this->get('/admin/mail/versand')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('mail.step_up_url', '/admin/mail/zweiter-faktor?zurueck=versand'));
        $this->get('/admin/mail/zweiter-faktor?zurueck=versand')->assertRedirect('/admin/mail/versand');
        $this->get('/admin/mail/zweiter-faktor?zurueck=fremd')->assertRedirect('/admin/mail/verbindungen');
        // alte Adresse führt weiter
        $this->get('/admin/einstellungen/zweiter-faktor')->assertRedirect('/admin/mail/zweiter-faktor');

        $this->travel(11)->minutes();
        $this->get('/admin/mail/verbindungen')->assertInertia(fn (AssertableInertia $page) => $page->where('mail.step_up_fresh', false));
        // Bestätigung, danach zurück über diese Route zur Seite
        $this->get('/admin/mail/zweiter-faktor?zurueck=verbindungen')->assertRedirect(route('admin.step-up'));
        $this->assertSame(url('/admin/mail/zweiter-faktor?zurueck=verbindungen'), session('url.intended'));
    }

    public function test_versandweg_im_mail_protokoll(): void
    {
        $round = TransitionRound::factory()->open()->create();
        $mailable = new class extends Mailable
        {
            public function envelope(): Envelope
            {
                return new Envelope(subject: 'Erfundener Betreff');
            }

            public function content(): Content
            {
                return new Content(htmlString: '<p>Erfundener Inhalt.</p>');
            }
        };
        $first = EmailDispatch::factory()->create(['transition_round_id' => $round->id, 'recipient_email' => 'klp@schule.example', 'status' => 'queued', 'sent_at' => null]);
        (new SendTransitionMail($first->id, $first->organization_id, $mailable))->handle();
        $this->assertSame('array', $first->refresh()->mailer);

        $this->signIn('admin');
        $id = $this->create($this->logOnly('Schulverwaltung Protokoll'));
        // ungeprüft: weiter die Server-Einstellung
        $second = EmailDispatch::factory()->create(['transition_round_id' => $round->id, 'recipient_email' => 'klp2@schule.example', 'status' => 'queued', 'sent_at' => null]);
        (new SendTransitionMail($second->id, $second->organization_id, $mailable))->handle();
        $this->assertSame('array', $second->refresh()->mailer);

        $this->postJson(self::BASE.'/'.$id.'/test', ['to' => 'empfang@schule.example'])->assertOk();
        $third = EmailDispatch::factory()->create(['transition_round_id' => $round->id, 'recipient_email' => 'klp3@schule.example', 'status' => 'queued', 'sent_at' => null]);
        (new SendTransitionMail($third->id, $third->organization_id, $mailable))->handle();
        $this->assertSame('eduksx-'.$id, $third->refresh()->mailer);
        // Verbindung, die es nicht mehr gibt (erfundene ID)
        EmailDispatch::factory()->create(['transition_round_id' => $round->id, 'recipient_email' => 'klp4@schule.example', 'status' => 'sent', 'mailer' => 'eduksx-00000000-0000-4000-8000-000000000000']);

        $this->get('/admin/mail/protokoll')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('mails', fn ($mails): bool => collect($mails)->pluck('mailer')->sort()->values()->all() === ['Schulverwaltung Protokoll', 'Server-Einstellung', 'Server-Einstellung', 'gelöschte Verbindung']));
    }

    public function test_kein_mail_protokoll_von_core(): void
    {
        $this->assertFalse(Schema::hasTable('mail_log'));
        $this->assertFalse(config('eduksx.mail_log.enabled'));
        $this->assertTrue(Schema::hasTable('mail_connections'));
        $this->assertTrue(Schema::hasColumn('email_dispatches', 'mailer'));
        $this->assertFalse(MailConnections::locked());
    }
}
