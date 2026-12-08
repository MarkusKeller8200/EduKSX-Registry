<?php

namespace Tests\Feature;

use App\Jobs\SendTransitionMail;
use App\Models\EmailDispatch;
use App\Models\TransitionRound;
use App\Support\MailHostGuard;
use App\Support\RegistrySettings;
use App\Testing\TestMode;
use EduKSX\Core\Mail\MailConnection;
use EduKSX\Core\Mail\MailConnections;
use EduKSX\Core\Settings\Settings;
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
            default => ['9.9.9.9'],
        });
    }

    protected function tearDown(): void
    {
        MailHostGuard::resolveUsing(null);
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
        foreach (['reader', 'editor', 'school_head'] as $role) {
            $this->signIn($role);
            $this->getJson(self::BASE)->assertForbidden();
            $this->postJson(self::BASE, $this->smtp())->assertForbidden();
        }
        $this->assertSame(0, MailConnection::query()->count());

        $this->signIn('admin');
        $this->getJson(self::BASE)->assertOk()->assertJsonPath('locked', false)->assertJsonPath('connections', []);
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
            'mail.connection_created', 'mail.connection_created', 'mail.connection_updated',
            'mail.connection_default_changed', 'mail.connection_activation_changed', 'mail.connection_deleted',
        ], $actions);

        // Auflagen 282, 285: keine Adressen, kein Server, kein Benutzer, keine Zugangsdaten in Protokoll, Historie,
        // Antworten und Props
        $forbidden = [self::PASSWORD, 'schule.example', 'smtp.schule', 'versand@'];
        $events = DB::table('security_events')->where('action', 'like', 'mail.connection_%')->pluck('details')->implode(' ');
        $history = DB::table('data_changes')->where('subject_type', 'mail_connections')->pluck('changes')->implode(' ');
        $this->assertNotSame('', $history);
        $overview = $this->getJson(self::BASE)->assertOk()->getContent();
        $page = json_encode($this->get('/admin/einstellungen')->assertOk()->viewData('page'), JSON_THROW_ON_ERROR);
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
        $this->postJson(self::BASE.'/'.$id.'/test', ['to' => 'person@fremd.example'])
            ->assertStatus(422)->assertJsonValidationErrors(['to'])->assertJsonPath('message', '«Empfänger der Testmail»: nur Adressen der Domains schule.example.');

        $rejected = DB::table('security_events')->where('action', 'mail.connection_rejected')->pluck('details')->implode(' ');
        $this->assertStringContainsString('from_address', $rejected);
        $this->assertStringNotContainsString('fremd.example', $rejected);
    }

    public function test_smtp_server_ohne_interne_adressen_und_nur_bekannte_ports(): void
    {
        $this->signIn('admin');
        foreach (['127.0.0.1', '10.0.0.5', 'localhost', 'mailhog', 'mail.localhost', 'intern.schule.example', 'loopback.schule.example', 'ula.schule.example', 'linklocal.schule.example'] as $host) {
            $this->postJson(self::BASE, $this->smtp(['host' => $host]))->assertStatus(422)->assertJsonValidationErrors(['host']);
        }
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
        // Testmail über eine inaktive Verbindung (eigener, kurzlebiger Mailer)
        $this->postJson(self::BASE.'/'.$inactive.'/test', ['to' => 'empfang@schule.example'])->assertOk();

        $this->assertCount(2, $sent);
        foreach ($sent as $message) {
            $this->assertSame([TestMode::MAIL_RECIPIENT], array_map(fn ($a) => $a->getAddress(), $message->getTo()));
            $this->assertSame([], $message->getCc());
            $this->assertSame([], $message->getBcc());
            $this->assertStringStartsWith('[Test] ', (string) $message->getSubject());
        }
        $this->assertFalse(MailConnection::query()->findOrFail($inactive)->is_active, 'Verbindung bleibt inaktiv');
    }

    public function test_absender_der_standard_verbindung_ist_massgebend(): void
    {
        $this->signIn('admin');
        app(Settings::class)->set(['mail.from_address' => 'registry@schule.example', 'mail.from_name' => 'Registry Sek'], null);
        $this->assertTrue(RegistrySettings::senderFromSettings());

        $this->create($this->logOnly('Standard', 'versand@schule.example'));
        $this->assertFalse(RegistrySettings::senderFromSettings());

        /** @var list<Email> $sent */
        $sent = [];
        Event::listen(MessageSent::class, function (MessageSent $event) use (&$sent): void {
            $message = $event->sent->getOriginalMessage();
            if ($message instanceof Email) {
                $sent[] = $message;
            }
        });
        Mail::raw('Erfundener Inhalt.', fn ($message) => $message->to('klp@schule.example')->subject('Zugang'));
        $this->assertCount(1, $sent);
        $this->assertSame('versand@schule.example', $sent[0]->getFrom()[0]->getAddress());

        // Einstellungen: Absender schreibgeschützt, Eingaben werden übergangen
        $this->get('/admin/einstellungen')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('groups.1.settings.0.key', 'mail.from_name')
            ->where('groups.1.settings.0.locked', true)
            ->where('groups.1.settings.0.source', 'connection')
            ->where('groups.1.settings.1.value', 'versand@schule.example')
            ->where('mail.endpoint', self::BASE)
            ->where('mail.locked', false));
        $this->put('/admin/einstellungen', ['values' => ['mail.from_address' => 'neu@schule.example']])->assertSessionHasNoErrors();
        app(Settings::class)->flush();
        $this->assertSame('registry@schule.example', app(Settings::class)->string('mail.from_address'));

        // über die Umgebung gesperrt: wieder die Einstellungen
        config(['eduksx.mail.environment' => true]);
        $this->assertTrue(RegistrySettings::senderFromSettings());
        $this->getJson(self::BASE)->assertOk()->assertJsonPath('locked', true)->assertJsonPath('connections', []);
        $this->postJson(self::BASE, $this->logOnly('Gesperrt'))->assertStatus(409);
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
        $second = EmailDispatch::factory()->create(['transition_round_id' => $round->id, 'recipient_email' => 'klp2@schule.example', 'status' => 'queued', 'sent_at' => null]);
        (new SendTransitionMail($second->id, $second->organization_id, $mailable))->handle();
        $this->assertSame('eduksx-'.$id, $second->refresh()->mailer);

        $this->get('/admin/system')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('mails', fn ($mails): bool => collect($mails)->pluck('mailer')->sort()->values()->all() === ['Schulverwaltung Protokoll', 'array']));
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
