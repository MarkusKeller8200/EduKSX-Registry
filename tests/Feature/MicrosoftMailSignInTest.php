<?php

namespace Tests\Feature;

use App\Jobs\Middleware\HoldMailForSignIn;
use App\Mail\AccountNoticeMail;
use App\Mail\MailWaiting;
use App\Mail\OneTimeCodeMail;
use App\Support\MailRouting;
use EduKSX\Core\Accounts\AccountManagementMail;
use EduKSX\Core\Federation\EmergencyNoticeMail;
use EduKSX\Core\Mail\MailConnection;
use EduKSX\Core\Mail\MailConnections;
use EduKSX\Core\Mail\MicrosoftSignInResult;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;
use Throwable;

/**
 * «Mit Microsoft anmelden» für das Versandkonto (#1071): eigene Routen mit Recht und zweitem Faktor, Mails warten bei abgelaufener
 * Anmeldung, Warnung in der Registry. Microsoft ist nachgestellt; Adressen und Geheimnisse sind erfunden.
 */
final class MicrosoftMailSignInTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/admin/einstellungen/e-mail-verbindungen';

    private const APP = '11111111-2222-3333-4444-555555555555';

    private const TENANT = '99999999-8888-7777-6666-555555555555';

    private const SENDER = 'versand@schule.example';

    protected function setUp(): void
    {
        parent::setUp();
        config(['eduksx.mail.environment' => false, 'registry.accounts.allowed_domains' => ['schule.example'], 'queue.default' => 'database']);
        Http::preventStrayRequests();
    }

    private function connection(): string
    {
        return (string) $this->postJson(self::BASE, ['name' => 'Microsoft 365', 'provider' => 'microsoft', 'auth_method' => 'account', 'from_address' => self::SENDER,
            'client_id' => self::APP, 'client_secret' => 'erfundenes-secret'])->assertCreated()->json('id');
    }

    /** @return array<string, string> Angaben der Adresse bei Microsoft */
    private function begin(string $id, bool $consent = false): array
    {
        $url = (string) $this->postJson(self::BASE.'/'.$id.'/microsoft', ['admin_consent' => $consent])->assertOk()->json('url');
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        /** @var array<string, string> */
        return $query + ['_path' => (string) parse_url($url, PHP_URL_PATH)];
    }

    private function microsoft(string $nonce = '', string $account = self::SENDER): void
    {
        $part = fn (array $data): string => JWT::urlsafeB64Encode((string) json_encode($data));
        Http::fake([
            'login.microsoftonline.com/*' => Http::response(['access_token' => 'zugriff', 'refresh_token' => 'erneuern', 'expires_in' => 3600, 'scope' => 'https://graph.microsoft.com/Mail.Send',
                'id_token' => $part(['alg' => 'RS256']).'.'.$part(['aud' => self::APP, 'tid' => self::TENANT, 'nonce' => $nonce, 'preferred_username' => $account]).'.x']),
            'graph.microsoft.com/*' => Http::response('', 202),
        ]);
    }

    /** Angemeldete, geprüfte Standard-Verbindung, deren Anmeldung Microsoft nicht mehr annimmt. */
    private function expired(int $days = 0): MailConnection
    {
        $connection = MailConnections::find($this->connection());
        MailConnections::connectAccount($connection, self::TENANT, 'erneuern');
        $connection->forceFill(['verified_at' => now()])->save();
        MailRouting::refresh();
        $this->travel(-$days)->days();
        MailConnections::signInExpired(MailConnections::find($connection->id));
        $this->travelBack();

        return $connection;
    }

    private function work(): void
    {
        $this->artisan('queue:work', ['--once' => true, '--tries' => 3, '--sleep' => 0]);
    }

    private function sentMails(): int
    {
        return Http::recorded(fn (HttpRequest $r): bool => str_contains($r->url(), '/me/sendMail'))->count();
    }

    public function test_anmelden_mit_zustimmung_verbindet_das_absenderpostfach(): void
    {
        $this->signIn('admin');
        $id = $this->connection();
        $consent = $this->begin($id, true);
        $this->assertStringEndsWith('/v2.0/adminconsent', $consent['_path']);
        $this->assertSame(url(self::BASE.'/microsoft/rueckkehr'), $consent['redirect_uri']);

        $next = (string) $this->get(self::BASE.'/microsoft/rueckkehr?admin_consent=True&state='.$consent['state'])->assertRedirect()->headers->get('Location');
        $this->assertStringContainsString('/oauth2/v2.0/authorize', $next);
        parse_str((string) parse_url($next, PHP_URL_QUERY), $query);
        $this->microsoft((string) $query['nonce']);
        $this->get(self::BASE.'/microsoft/rueckkehr?code=c1&state='.$query['state'])
            ->assertRedirect(route('admin.mail.verbindungen', ['mail_sign_in' => 'connected', 'connection' => $id]))
            ->assertHeader('Referrer-Policy', 'no-referrer');
        $this->get('/admin/mail/verbindungen?mail_sign_in=connected')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('sign_in', ['ok' => true, 'text' => MicrosoftSignInResult::Connected->text()]));

        // erst die Testmail schaltet den Versand frei
        $this->assertNull(MailRouting::activeConnection());
        $this->postJson(self::BASE.'/'.$id.'/test', ['to' => 'empfang@schule.example'])->assertOk();
        $this->assertSame($id, MailRouting::activeConnection()?->id);

        $this->assertStringNotContainsString('erneuern', (string) $this->getJson(self::BASE)->assertOk()->getContent());
        $this->assertStringNotContainsString('erneuern', DB::table('data_changes')->pluck('changes')->implode(' ').DB::table('security_events')->pluck('details')->implode(' '));

        // Trennen entfernt die Anmeldung, die Verbindung versendet nicht mehr
        $this->deleteJson(self::BASE.'/'.$id.'/microsoft')->assertOk()->assertJsonPath('sign_in_required', true);
        $this->assertNull(MailRouting::activeConnection());
        $this->assertSame('', MailConnections::find($id)->secret('refresh_token'));
    }

    public function test_anderes_konto_und_abbruch_speichern_nichts(): void
    {
        $this->signIn('admin');
        $id = $this->connection();
        $query = $this->begin($id);
        $this->microsoft($query['nonce'], 'andere@schule.example');
        $this->get(self::BASE.'/microsoft/rueckkehr?code=c1&state='.$query['state'])->assertRedirectContains('mail_sign_in=wrong_account');
        $query = $this->begin($id);
        $this->get(self::BASE.'/microsoft/rueckkehr?error=access_denied&state='.$query['state'])->assertRedirectContains('mail_sign_in=denied');
        $this->assertSame('', MailConnections::find($id)->secret('refresh_token'));
        // nur feste Ergebnisse, nie ein Text aus der Adresse
        $this->get('/admin/mail/verbindungen?mail_sign_in=erfunden')->assertInertia(fn (AssertableInertia $page) => $page->where('sign_in', null));
    }

    public function test_recht_und_zweiter_faktor_auf_allen_routen(): void
    {
        $this->signIn('admin');
        $id = $this->connection();
        $state = $this->begin($id)['state'];
        $this->travel(11)->minutes();
        $this->postJson(self::BASE.'/'.$id.'/microsoft')->assertStatus(423);
        $this->deleteJson(self::BASE.'/'.$id.'/microsoft')->assertStatus(423);
        $this->get(self::BASE.'/microsoft/rueckkehr?code=c1&state='.$state)->assertRedirect(route('admin.step-up'));
        $this->assertSame(route('admin.mail.verbindungen'), session('url.intended'));

        $this->signIn('editor');
        $this->postJson(self::BASE.'/'.$id.'/microsoft')->assertForbidden();
        $this->deleteJson(self::BASE.'/'.$id.'/microsoft')->assertForbidden();
        $this->get(self::BASE.'/microsoft/rueckkehr')->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_mails_warten_und_gehen_nach_der_neuen_anmeldung_weg(): void
    {
        $this->signIn('admin');
        $this->microsoft();
        $connection = $this->expired();
        DB::table('jobs')->delete();
        Mail::to('person@schule.example')->queue(new AccountNoticeMail('enabled', 'Anna Muster'));

        for ($i = 0; $i < 5; $i++) {   // mehr als die drei Versuche des Workers
            $this->work();
            $this->assertSame(1, DB::table('jobs')->count());
            $this->assertSame(0, (int) DB::table('jobs')->value('attempts'));
            $this->travel(HoldMailForSignIn::WAIT + 1)->seconds();
        }
        $this->assertSame(0, $this->sentMails());
        $this->assertSame(0, DB::table('failed_jobs')->count());

        // Beim Beheben geht nichts über die Server-Einstellung: trennen, neu anmelden, erst die Testmail gibt frei
        MailConnections::disconnectAccount($connection->id);
        $this->work();
        MailConnections::connectAccount(MailConnections::find($connection->id), self::TENANT, 'erneuern-2');
        $this->travel(HoldMailForSignIn::WAIT + 1)->seconds();
        $this->work();
        $this->assertSame([0, 1], [$this->sentMails(), DB::table('jobs')->count()]);

        // auch ein Einmalcode weicht währenddessen nicht aus
        $this->assertThrows(fn () => Mail::to('person@schule.example')->send(new OneTimeCodeMail('12345678', 10)), TransportException::class);

        $this->flushSession();
        $this->signIn('admin');
        $this->postJson(self::BASE.'/'.$connection->id.'/test', ['to' => 'empfang@schule.example'])->assertOk();
        $this->travel(HoldMailForSignIn::WAIT + 1)->seconds();
        $this->work();
        $this->assertSame(2, $this->sentMails(), 'Testmail und wartende Mail');
        $this->assertNull(MailRouting::outage());
        $this->assertSame(0, DB::table('jobs')->count());
    }

    public function test_waehrend_des_ausfalls_weicht_keine_aenderung_auf_die_server_einstellung_aus(): void
    {
        $this->signIn('admin');
        $this->microsoft();
        $connection = $this->expired();
        $send = fn () => Mail::to('person@schule.example')->sendNow(new AccountNoticeMail('enabled', 'Anna Muster'));
        $core = fn () => Mail::to('sicherheit@schule.example')->sendNow(new EmergencyNoticeMail('created', 1, now()->toIso8601String()));
        $waits = function (string $case) use ($send, $core): void {
            MailRouting::refresh();
            $this->assertThrows($send, MailWaiting::class);
            $this->assertThrows($core, MailWaiting::class);
            $this->assertThrows(fn () => Mail::to('person@schule.example')->sendNow(new AccountManagementMail('locked')), MailWaiting::class);
            // kurz gültiger Link: scheitert, wartet nicht
            $reset = null;
            try {
                Mail::to('person@schule.example')->sendNow(new AccountManagementMail('reset', 'https://registry.example/x'));
            } catch (Throwable $e) {
                $reset = $e;
            }
            $this->assertSame(TransportException::class, $reset !== null ? $reset::class : null, $case);
            $this->assertSame(false, MailRouting::outage()['partial'] ?? null, $case);
        };
        $waits('abgelaufen');

        // anderer Standard, noch ungeprüft
        $other = MailConnection::query()->findOrFail($this->connection());
        MailConnection::query()->whereKey($connection->id)->update(['is_default' => false]);
        MailConnection::query()->whereKey($other->id)->update(['is_default' => true, 'verified_at' => null]);
        $waits('anderer Standard');

        // zurück zum abgelaufenen Konto, dann andere Anmeldeart
        MailConnection::query()->whereKey($other->id)->update(['is_default' => false]);
        MailConnection::query()->whereKey($connection->id)->update(['is_default' => true]);
        $waits('zurück');
        MailConnection::query()->whereKey($connection->id)->update(['auth_method' => 'app', 'verified_at' => null, 'sign_in_required_at' => null]);
        $waits('App-Recht, ungeprüft');

        // ein zweiter Ausfall eines unbenutzten Kontos ändert nichts
        MailConnection::query()->whereKey($other->id)->update(['verified_at' => now()]);
        MailConnections::connectAccount(MailConnections::find($other->id), self::TENANT, 'erneuern-3');
        MailConnections::signInExpired(MailConnections::find($other->id));
        $waits('zweiter Ausfall');

        // bewusst keine Verbindung mehr: Server-Einstellung
        MailConnection::query()->whereKey($connection->id)->update(['is_default' => false, 'is_active' => false]);
        MailRouting::refresh();
        $this->assertNull(MailRouting::outage());
        $this->assertSame(MailRouting::serverMailer(), MailRouting::mailerFor((new AccountNoticeMail('enabled', 'Anna Muster'))->mailGroup()));
        $send();
        $this->assertSame(0, $this->sentMails());
    }

    public function test_ersteinrichtung_ist_kein_ausfall(): void
    {
        $this->signIn('admin');
        $connection = MailConnection::query()->findOrFail($this->connection());
        $this->assertTrue($connection->is_default && $connection->signInRequired());
        MailRouting::refresh();
        $this->assertNull(MailRouting::outage());
        Mail::to('person@schule.example')->sendNow(new AccountNoticeMail('enabled', 'Anna Muster'));
        Mail::to('person@schule.example')->sendNow(new AccountManagementMail('locked'));
        $this->assertSame(MailRouting::serverMailer(), MailRouting::mailerFor((new AccountNoticeMail('enabled', 'Anna Muster'))->mailGroup()));
    }

    public function test_code_steht_nicht_in_der_sitzung(): void
    {
        $url = self::BASE.'/microsoft/rueckkehr?code=geheim&state=x';
        $this->get($url)->assertRedirect();
        $this->assertStringNotContainsString('geheim', (string) json_encode(session()->all()));
        $this->signIn('admin');
        $this->get($url)->assertRedirectContains('mail_sign_in=');
        $this->assertStringNotContainsString('geheim', (string) json_encode(session()->all()));
    }

    public function test_rueckkehr_steht_ohne_abfrage_im_zugriffsprotokoll(): void
    {
        $this->assertStringContainsString('"^'.route('admin.mail.microsoft.callback', absolute: false).'" rueckkehr', (string) file_get_contents(base_path('Dockerfile')));
    }

    public function test_warten_ist_begrenzt(): void
    {
        $this->signIn('admin');
        $this->microsoft();
        $connection = $this->expired(MailRouting::WAIT_DAYS + 1);
        DB::table('jobs')->delete();
        Mail::to('person@schule.example')->queue(new AccountNoticeMail('enabled', 'Anna Muster'));
        for ($i = 0; $i < 3; $i++) {
            $this->work();
            $this->travel(61)->seconds();
        }
        $this->assertSame(1, DB::table('failed_jobs')->count());

        // auch nach der Frist kein Ausweichen auf die Server-Einstellung
        MailConnections::disconnectAccount($connection->id);
        $this->assertThrows(fn () => Mail::to('person@schule.example')->sendNow(new AccountNoticeMail('enabled', 'Anna Muster')), TransportException::class);
        $this->assertSame(0, $this->sentMails());
    }

    public function test_einmalcode_wartet_nicht(): void
    {
        $this->signIn('admin');
        $this->microsoft();
        $this->expired();
        DB::table('jobs')->delete();
        $failed = null;
        try {
            Mail::to('person@schule.example')->send(new OneTimeCodeMail('12345678', 10));
        } catch (Throwable $e) {
            $failed = $e;
        }
        $this->assertNotNull($failed, 'scheitert sofort, statt später einen abgelaufenen Code zu senden');
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(0, $this->sentMails());
    }

    public function test_warnung_nur_fuer_die_administration(): void
    {
        $this->signIn('admin');
        $this->assertNull($this->get('/admin/mail/verbindungen')->inertiaProps('mailSignIn'));
        $connection = $this->expired();
        $notice = $this->get('/admin/mail/verbindungen')->inertiaProps('mailSignIn');
        $this->assertSame('/admin/mail/verbindungen', $notice['url']);
        $this->assertStringNotContainsString(self::SENDER, $notice['text']);
        MailConnection::query()->whereKey($connection->id)->update(['is_default' => false]);
        MailRouting::refresh();
        $this->assertNull($this->get('/admin/mail/verbindungen')->inertiaProps('mailSignIn'), 'nicht mehr verwendet');
        MailConnection::query()->whereKey($connection->id)->update(['is_default' => true]);
        MailRouting::refresh();
        $this->signIn('editor');
        $this->assertNull($this->get('/verwaltung/einschulungen')->assertOk()->inertiaProps('mailSignIn'));
        MailConnections::connectAccount(MailConnections::find($connection->id), self::TENANT, 'erneuern-2');
        $this->signIn('admin');
        $this->assertNull($this->get('/admin/mail/verbindungen')->inertiaProps('mailSignIn'), 'gleiches Konto: ohne neue Testmail');
    }
}
