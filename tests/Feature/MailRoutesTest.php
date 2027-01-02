<?php

namespace Tests\Feature;

use App\Jobs\SendTransitionMail;
use App\Mail\MailGroup;
use App\Mail\RoutedMail;
use App\Models\AccessLink;
use App\Models\EmailDispatch;
use App\Models\TransitionRound;
use App\Support\MailHostGuard;
use App\Support\MailRoutes;
use App\Support\MailRouting;
use App\Testing\TestMode;
use EduKSX\Core\Mail\MailConnection;
use EduKSX\Core\Settings\Settings;
use Illuminate\Contracts\Mail\Factory as MailFactory;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\SendQueuedMailable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/**
 * Versand nach Mailart (#131, Auflagen 550–559): Mailart → Verbindung, Rückfall, Sperren, Protokoll. Nur erfundene
 * Daten, Adressen unter .example.
 */
final class MailRoutesTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/admin/einstellungen/e-mail-verbindungen';

    private const ROUTES = '/admin/mail/versand';

    protected function setUp(): void
    {
        parent::setUp();
        config(['eduksx.mail.environment' => false, 'registry.accounts.allowed_domains' => ['schule.example']]);
        MailHostGuard::resolveUsing(fn (string $host): array => ['9.9.9.9']);
    }

    protected function tearDown(): void
    {
        MailHostGuard::resolveUsing(null);
        parent::tearDown();
    }

    /** Geprüfte Verbindung «Nur Protokoll» (in Tests erlaubt). */
    private function connection(string $name, string $from): string
    {
        $id = (string) $this->postJson(self::BASE, ['name' => $name, 'provider' => 'log', 'from_address' => $from])->assertCreated()->json('id');
        $this->postJson(self::BASE.'/'.$id.'/test', ['to' => 'empfang@schule.example'])->assertOk();

        return $id;
    }

    /** @return array{0: string, 1: string} Standard- und Zweitverbindung */
    private function twoConnections(): array
    {
        $this->signIn('admin');
        $default = $this->connection('Hauptkonto', 'versand@schule.example');
        $second = $this->connection('Erinnerungskonto', 'erinnerung@schule.example');
        $this->assertTrue(MailConnection::query()->findOrFail($default)->is_default);

        return [$default, $second];
    }

    private function mail(MailGroup $group): Mailable
    {
        return new class($group) extends Mailable
        {
            use RoutedMail;

            public function __construct(private readonly MailGroup $group) {}

            public function mailGroup(): MailGroup
            {
                return $this->group;
            }

            public function envelope(): Envelope
            {
                return new Envelope(subject: 'Erfundener Betreff');
            }

            public function content(): Content
            {
                return new Content(htmlString: '<p>Erfundener Inhalt.</p>');
            }
        };
    }

    /** @return \ArrayObject<int, array{mailer: string, message: Email}> */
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

    private function sendLogged(MailGroup $group): EmailDispatch
    {
        $round = TransitionRound::factory()->open()->create();
        $dispatch = EmailDispatch::factory()->create(['transition_round_id' => $round->id, 'recipient_email' => 'klp@schule.example', 'status' => 'queued', 'sent_at' => null]);
        (new SendTransitionMail($dispatch->id, $dispatch->organization_id, $this->mail($group)))->handle();

        return $dispatch->refresh();
    }

    /** #1071: Eine Mail, die gewartet hat, geht nicht mit ungültigem Link oder an eine geänderte Adresse hinaus. */
    public function test_ueberholte_mail_an_lehrpersonen_wird_verworfen(): void
    {
        $sent = $this->recordSent();
        $link = AccessLink::factory()->create();
        $link->transitionClass->round->forceFill(['status' => 'open'])->save();
        $send = function (array $with) use ($link): ?string {
            $dispatch = EmailDispatch::factory()->create(['transition_round_id' => $link->transitionClass->transition_round_id, 'access_link_id' => $link->id, 'recipient_email' => $link->teacher->email, 'status' => 'queued', 'sent_at' => null, ...$with]);
            (new SendTransitionMail($dispatch->id, $dispatch->organization_id, $this->mail(MailGroup::Reminders)))->handle();

            return $dispatch->refresh()->error_code;
        };
        $this->assertSame('skipped_stale', $send(['recipient_email' => 'alt@schule.example']));
        $this->assertNull($send(['status' => 'sent']));
        $this->assertCount(0, $sent);
        $this->assertNull($send([]));
        $this->assertCount(1, $sent);
        $link->forceFill(['revoked_at' => now()])->save();
        $this->assertSame('skipped_stale', $send([]));
        $this->assertCount(1, $sent);
    }

    public function test_mitteilungen_ueber_zweitverbindung_mit_eigenem_absender_und_protokoll(): void
    {
        [$default, $second] = $this->twoConnections();
        $this->put(self::ROUTES, ['routes' => ['notices' => $second, 'reminders' => $second]])->assertSessionHasNoErrors();
        $sent = $this->recordSent();

        $notice = $this->sendLogged(MailGroup::Notices);
        $this->assertSame('eduksx-'.$second, $notice->mailer, 'Auflage 554: nur die Kennung');
        $this->assertSame('erinnerung@schule.example', $sent[0]['message']->getFrom()[0]->getAddress());
        $this->assertSame('eduksx-'.$default, $this->sendLogged(MailGroup::Invitations)->mailer);
        $this->assertSame('versand@schule.example', $sent[1]['message']->getFrom()[0]->getAddress());
        $this->assertSame('eduksx-'.$second, MailRouting::mailerFor(MailGroup::Reminders), 'in Tests zuordenbar');

        $this->get('/admin/mail/versand')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('mail.routes.3.group', 'notices')
            ->where('mail.routes.3.value', $second)
            ->where('mail.routes.3.effective', 'Verbindung «Erinnerungskonto»')
            ->where('mail.routes.0.routable', false)
            ->where('mail.route_options', fn ($options): bool => collect($options)->pluck('name')->sort()->values()->all() === ['Erinnerungskonto', 'Hauptkonto']));

        // Auflage 553: Gruppe und ID, keine Adressen
        $event = DB::table('security_events')->where('action', 'settings.updated')->latest('id')->first();
        $this->assertNotNull($event);
        $this->assertStringContainsString('mail_route_changed', (string) $event->details);
        $this->assertStringNotContainsString('@', (string) $event->details);
    }

    public function test_anmeldung_und_konto_nie_umgeleitet(): void
    {
        [$default, $second] = $this->twoConnections();
        $this->put(self::ROUTES, ['routes' => ['account' => $second]])->assertSessionHasNoErrors();
        app(Settings::class)->flush();
        $this->assertNull(MailGroup::Account->settingKey());
        $this->assertFalse(MailGroup::Account->routable());
        $this->assertSame('eduksx-'.$default, MailRouting::mailerFor(MailGroup::Account));
        $this->assertSame('eduksx-'.$default, $this->sendLogged(MailGroup::Account)->mailer);
    }

    public function test_linkmails_in_produktion_nicht_zuordenbar(): void
    {
        [, $second] = $this->twoConnections();
        $this->put(self::ROUTES, ['routes' => ['invitations' => $second, 'reminders' => $second]])->assertSessionHasNoErrors();

        $this->app->detectEnvironment(fn (): string => 'production');
        $this->assertFalse(MailGroup::Invitations->routable());
        $this->assertFalse(MailGroup::Parents->routable());
        $this->assertFalse(MailGroup::ParentAccess->routable(), 'Elternzugang wie Linkmails (#224, Auflage 551)');
        $this->assertTrue(MailGroup::Notices->routable());
        // gespeicherte Zuordnung wirkt nicht (in Produktion gilt «Nur Protokoll» ohnehin nie, Auflage 290)
        $fallback = MailRouting::mailerFor(MailGroup::Account);
        $this->assertNotSame('eduksx-'.$second, $fallback);
        $this->assertSame($fallback, MailRouting::mailerFor(MailGroup::Invitations));
        $this->assertSame($fallback, MailRouting::mailerFor(MailGroup::Reminders));
        // ausserhalb von testing greift CSRF: Speichern direkt prüfen (dieselbe Prüfung wie die Route)
        $result = MailRoutes::save(['reminders' => $second], 'test');
        $this->assertArrayHasKey('reminders', $result['errors']);
        $this->assertSame([], $result['changed']);
    }

    public function test_rueckfall_bei_inaktiver_ungepruefter_oder_unerlaubter_verbindung(): void
    {
        [$default, $second] = $this->twoConnections();
        $this->put(self::ROUTES, ['routes' => ['notices' => $second]])->assertSessionHasNoErrors();
        $this->assertSame('eduksx-'.$second, MailRouting::mailerFor(MailGroup::Notices));

        // Auflage 555: Absender ausserhalb der erlaubten Domains
        MailConnection::query()->whereKey($second)->update(['from_address' => 'fremd@anderswo.example']);
        $this->assertSame('eduksx-'.$default, MailRouting::mailerFor(MailGroup::Notices));
        MailConnection::query()->whereKey($second)->update(['from_address' => 'erinnerung@schule.example']);

        // ungeprüft
        MailConnection::query()->whereKey($second)->update(['verified_at' => null]);
        $this->assertSame('eduksx-'.$default, MailRouting::mailerFor(MailGroup::Notices));
        $this->assertTrue(collect(MailRoutes::overview())->firstWhere('group', 'notices')['fallback']);

        // ohne verwendbare Standard-Verbindung: Server-Einstellung
        MailConnection::query()->whereKey($default)->update(['verified_at' => null]);
        $this->assertSame(MailRouting::serverMailer(), MailRouting::mailerFor(MailGroup::Notices));

        // nur aktive, geprüfte Verbindungen wählbar
        $this->put(self::ROUTES, ['routes' => ['notices' => $second]])->assertSessionHasErrors('routes.notices');
        $this->put(self::ROUTES, ['routes' => ['notices' => '00000000-0000-4000-8000-000000000000']])->assertSessionHasErrors('routes.notices');
    }

    public function test_loeschen_leert_zuordnung_mit_protokoll(): void
    {
        [, $second] = $this->twoConnections();
        $this->put(self::ROUTES, ['routes' => ['notices' => $second]])->assertSessionHasNoErrors();
        $this->deleteJson(self::BASE.'/'.$second)->assertNoContent();
        app(Settings::class)->flush();
        $this->assertSame('', app(Settings::class)->string('mail.route.notices'));
        $this->assertSame(1, DB::table('security_events')->where('action', 'settings.updated')->where('details', 'like', '%connection_deleted%')->count());
    }

    public function test_speichern_nur_mit_recht_und_frischer_bestaetigung(): void
    {
        [, $second] = $this->twoConnections();
        $this->travel(11)->minutes();
        $this->put(self::ROUTES, ['routes' => ['notices' => $second]])->assertRedirect();
        app(Settings::class)->flush();
        $this->assertSame('', app(Settings::class)->string('mail.route.notices'));

        $this->signIn('secretariat');
        $this->put(self::ROUTES, ['routes' => ['notices' => $second]])->assertForbidden();
    }

    public function test_demo_und_testmodus(): void
    {
        [$default, $second] = $this->twoConnections();
        $this->put(self::ROUTES, ['routes' => ['notices' => $second]])->assertSessionHasNoErrors();

        // Testmodus: Umleitung auch über die Zweitverbindung (Auflagen 114, 281)
        config(['registry.test_mode.enabled' => true, 'app.url' => 'http://localhost']);
        $this->assertTrue(TestMode::configured());
        $sent = $this->recordSent();
        $this->sendLogged(MailGroup::Notices);
        $this->assertSame('eduksx-'.$second, $sent[0]['mailer']);
        $this->assertSame([TestMode::MAIL_RECIPIENT], array_map(fn ($a) => $a->getAddress(), $sent[0]['message']->getTo()));
        config(['registry.test_mode.enabled' => false]);

        // Demo: keine Zuordnung, immer Server-Einstellung (Auflage 556)
        config(['registry.demo.enabled' => true]);
        $this->assertSame(MailRouting::serverMailer(), MailRouting::mailerFor(MailGroup::Notices));
        $this->assertNotSame('eduksx-'.$default, MailRouting::serverMailer());
    }

    /** Auflage 559: jede Mail von registry hat eine Mailart. */
    public function test_jede_mail_hat_eine_mailart(): void
    {
        foreach (glob(app_path('Mail/*Mail.php')) ?: [] as $file) {
            if (basename($file) === 'RoutedMail.php') {
                continue;
            }
            $class = 'App\\Mail\\'.basename($file, '.php');
            $this->assertContains(RoutedMail::class, class_uses($class), $class);
        }
        $this->assertSame(['invitations', 'reminders', 'notices', 'parents', 'parent_access'], array_map(fn (MailGroup $g): string => $g->value, MailGroup::assignable()));
    }

    /** Mail aus der Warteschlange: Mailer erst beim Ausführen wählen; nicht übernommener Mailer wird nachgeladen. */
    public function test_warteschlange_waehlt_beim_senden(): void
    {
        [$default, $second] = $this->twoConnections();
        $this->put(self::ROUTES, ['routes' => ['notices' => $second]])->assertSessionHasNoErrors();
        Queue::fake();
        Mail::to('klp@schule.example')->queue(new class extends Mailable implements ShouldQueue
        {
            use RoutedMail;

            public function mailGroup(): MailGroup
            {
                return MailGroup::Notices;
            }

            public function envelope(): Envelope
            {
                return new Envelope(subject: 'Erfundener Betreff');
            }

            public function content(): Content
            {
                return new Content(htmlString: '<p>Erfundener Inhalt.</p>');
            }
        });
        $jobs = Queue::pushedJobs()[SendQueuedMailable::class] ?? [];
        $this->assertCount(1, $jobs);
        /** @var SendQueuedMailable $job */
        $job = $jobs[0]['job'];

        // nach dem Einreihen: Zuordnung geleert und Mailer der Standard-Verbindung in diesem Prozess vergessen
        $this->put(self::ROUTES, ['routes' => ['notices' => '']])->assertSessionHasNoErrors();
        config(['mail.mailers.eduksx-'.$default => null]);
        $sent = $this->recordSent();
        $job->handle(app(MailFactory::class));
        $this->assertSame('eduksx-'.$default, $sent[0]['mailer']);
        $this->assertSame('versand@schule.example', $sent[0]['message']->getFrom()[0]->getAddress());
    }
}
