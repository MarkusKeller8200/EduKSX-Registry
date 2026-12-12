<?php

namespace Tests\Feature;

use App\Demo\DemoMailbox;
use App\Demo\DemoMode;
use App\Demo\DemoSandbox;
use App\Support\MailRouting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Email;
use Tests\Concerns\DemoFixtures;
use Tests\TestCase;

/**
 * Formular «Ich habe Interesse» der Demo (#240, Auflagen 832–835): genau eine Mail an REGISTRY_DEMO_NOTIFY_TO über die
 * Server-Einstellung, ohne Antwortadresse; Angaben weder in Datenbank, Sicherheitsprotokoll, Sitzung noch Demo-Postfach;
 * Lockfeld und Drossel. Erfundene Angaben.
 */
final class DemoInterestTest extends TestCase
{
    use DemoFixtures, RefreshDatabase;

    private const TO = 'interesse@registry-entwicklung.example';

    private const CONTACT = 'Erfundene Stelle Demo, Beispielgasse 2, 9990 Beispielhausen, demo-kontakt@registry-entwicklung.example';

    private ?ArrayTransport $transport = null;

    /**
     * Demo mit Formular: Empfänger und Kontakt gesetzt, Server-Mailer «demo-server», der wirklich versendet (eigener
     * Transport, im Test in den Speicher).
     *
     * @param  array<string, mixed>  $config
     */
    private function enableInterest(array $config = []): void
    {
        $this->enableDemo(['registry.demo.notify_to' => self::TO, 'registry.demo.contact' => self::CONTACT, ...$config]);
        $transport = new ArrayTransport;
        $this->transport = $transport;
        Mail::extend('demo-test', fn () => $transport);
        config(['mail.mailers.demo-server' => ['transport' => 'demo-test']]);
        $this->serverMailer('demo-server');
    }

    private function serverMailer(string $mailer): void
    {
        app()->instance(MailRouting::SERVER, ['mail.default' => $mailer, 'mail.from.address' => 'registry@registry-entwicklung.example', 'mail.from.name' => 'Registry']);
    }

    /** @return array<string, string> */
    private function form(array $override = []): array
    {
        return [...[
            'school' => 'Sekundarschule Irgendwo',
            'name' => 'Erika Beispiel',
            'role' => 'Schulleiterin',
            'email' => 'erika.beispiel@schule.example',
            'phone' => '+41 00 000 00 00',
            'message' => "Wir möchten Registry gern\nvorgestellt bekommen.",
            'homepage' => '',
        ], ...$override];
    }

    /** @return list<Email> */
    private function sent(): array
    {
        $messages = [];
        foreach ([$this->transport, Mail::mailer('array')->getSymfonyTransport()] as $transport) {
            if ($transport instanceof ArrayTransport) {
                foreach ($transport->messages() as $message) {
                    $original = $message->getOriginalMessage();
                    if ($original instanceof Email) {
                        $messages[] = $original;
                    }
                }
            }
        }

        return $messages;
    }

    public function test_ohne_adresse_gibt_es_kein_formular(): void
    {
        $this->enableDemo();
        $this->get('/demo/interesse')->assertNotFound();
        $this->post('/demo/interesse', $this->form())->assertNotFound();
        $this->get('/demo/interesse/gesendet')->assertNotFound();
        $this->get('/demo')->assertInertia(fn ($page) => $page->where('demo.interest', false));
        $this->assertSame([], $this->sent());
    }

    public function test_genau_eine_mail_an_die_adresse_und_nichts_gespeichert(): void
    {
        $this->enableInterest();
        $events = DB::table('security_events')->count();
        $this->get('/demo')->assertInertia(fn ($page) => $page->where('demo.interest', true));
        $this->get('/demo/interesse')->assertOk()->assertInertia(fn ($page) => $page->component('demo/interesse')->where('sent', false)->where('messageMax', 2000)
            ->where('contact', self::CONTACT));

        $this->post('/demo/interesse', $this->form())->assertRedirect('/demo/interesse/gesendet')->assertSessionHasNoErrors();
        $this->get('/demo/interesse/gesendet')->assertOk()->assertInertia(fn ($page) => $page->where('sent', true));

        $sent = $this->sent();
        $this->assertCount(1, $sent);
        $this->assertSame([self::TO], array_map(fn ($a) => $a->getAddress(), $sent[0]->getTo()));
        $this->assertSame([], $sent[0]->getReplyTo(), 'ohne Antwortadresse');
        $this->assertSame([], $sent[0]->getCc());
        $this->assertStringContainsString('ungeprüft', (string) $sent[0]->getSubject());
        $body = (string) $sent[0]->getTextBody();
        foreach (['Sekundarschule Irgendwo', 'Erika Beispiel', 'Schulleiterin', 'erika.beispiel@schule.example', '+41 00 000 00 00', 'vorgestellt bekommen', 'Angaben ungeprüft', '12 Monate', 'Angaben und Links ungeprüft – Links nicht anklicken'] as $part) {
            $this->assertStringContainsString($part, $body);
        }

        // nirgends gespeichert: Datenbank, Sicherheitsprotokoll, Sitzung, Demo-Postfach
        $this->assertSame($events, DB::table('security_events')->count());
        $this->assertFalse(DB::table('users')->where('email', 'erika.beispiel@schule.example')->exists());
        $session = (string) json_encode(session()->all());
        foreach (['Erika', 'Irgendwo', 'Schulleiterin', 'erika.beispiel'] as $part) {
            $this->assertStringNotContainsString($part, $session);
        }
        $this->assertSame(0, DemoMailbox::count());
        $this->assertSame(0, DemoSandbox::count());
    }

    public function test_aus_der_spielwiese_nicht_ins_demo_postfach(): void
    {
        $this->enableInterest();
        $this->prepareTemplate();
        $id = $this->startDemo();
        $this->post('/demo/interesse', $this->form())->assertRedirect('/demo/interesse/gesendet');
        $this->assertCount(1, $this->sent());
        $this->assertSame(0, $this->inSandbox($id, fn (): int => DemoMailbox::count()));
        $this->assertFalse($this->inSandbox($id, fn (): bool => DB::table('security_events')->where('details', 'like', '%Erika%')->exists()));
    }

    public function test_immer_ueber_die_server_einstellung(): void
    {
        $this->enableInterest();
        // eine andere Standard-Verbindung (z. B. aus der Oberfläche) erhält die Mail nie (Auflage 470)
        config(['mail.default' => 'log']);
        $this->post('/demo/interesse', $this->form())->assertRedirect('/demo/interesse/gesendet');
        $this->assertCount(1, $this->sent());
    }

    public function test_pruefung_ohne_eingaben_in_der_sitzung(): void
    {
        $this->enableInterest();
        $this->from('/demo/interesse')->post('/demo/interesse', $this->form(['email' => 'keine-adresse', 'message' => str_repeat('x', 2001), 'role' => '']))
            ->assertRedirect('/demo/interesse')
            ->assertSessionHasErrors(['email', 'message', 'role']);
        $this->assertSame([], $this->sent());
        $session = (string) json_encode(session()->all());
        $this->assertStringNotContainsString('Erika', $session);
        $this->assertStringNotContainsString('Irgendwo', $session);
    }

    public function test_lockfeld_sendet_nichts(): void
    {
        $this->enableInterest();
        $this->post('/demo/interesse', $this->form(['homepage' => 'https://werbung.example']))->assertRedirect('/demo/interesse/gesendet');
        $this->assertSame([], $this->sent());
    }

    public function test_drossel_drei_je_stunde(): void
    {
        $this->enableInterest();
        for ($i = 0; $i < 3; $i++) {
            $this->post('/demo/interesse', $this->form())->assertRedirect('/demo/interesse/gesendet');
        }
        $this->post('/demo/interesse', $this->form())->assertStatus(429);
        $this->assertCount(3, $this->sent());
    }

    public function test_drossel_gilt_ueber_alle_spielwiesen(): void
    {
        $this->enableInterest();
        $this->prepareTemplate();
        for ($i = 0; $i < 3; $i++) {
            $this->startDemo();
            $this->post('/demo/interesse', $this->form())->assertRedirect('/demo/interesse/gesendet');
        }
        // neue Spielwiese umgeht die Drossel je IP nicht
        $this->startDemo();
        $this->post('/demo/interesse', $this->form())->assertStatus(429);
        $this->assertCount(3, $this->sent());
    }

    public function test_fehler_beim_versand_mit_hinweis(): void
    {
        $this->enableInterest();
        $this->serverMailer('gibt-es-nicht');
        $this->from('/demo/interesse')->post('/demo/interesse', $this->form())->assertRedirect('/demo/interesse')->assertSessionHasErrors('interest');
    }

    public function test_ohne_kontakt_kein_formular(): void
    {
        $this->enableInterest(['registry.demo.contact' => '  ']);
        $this->get('/demo')->assertInertia(fn ($page) => $page->where('demo.interest', false));
        $this->get('/demo/interesse')->assertNotFound();
        $this->post('/demo/interesse', $this->form())->assertNotFound();
        $this->assertSame([], $this->sent());
    }

    public function test_kontakt_im_formular_und_auf_der_hilfe_der_demo(): void
    {
        $this->enableInterest();
        $this->get('/demo/interesse/gesendet')->assertOk()->assertInertia(fn ($page) => $page->where('contact', self::CONTACT));
        $this->get('/hilfe')->assertOk()->assertInertia(fn ($page) => $page->component('hilfe')->where('demoContact', self::CONTACT));
    }

    public function test_hilfe_ausserhalb_der_demo_ohne_kontakt_der_demo(): void
    {
        config(['registry.demo.contact' => self::CONTACT]);
        $this->get('/hilfe')->assertOk()->assertInertia(fn ($page) => $page->where('demoContact', null));
    }

    public function test_server_mailer_log_oder_array_schaltet_das_formular_aus(): void
    {
        $this->enableInterest();
        config(['mail.mailers.demo-log' => ['transport' => 'log'], 'mail.mailers.demo-kette' => ['transport' => 'failover', 'mailers' => ['demo-server', 'demo-log']]]);
        foreach (['log', 'array', 'demo-log', 'demo-kette'] as $mailer) {
            $this->serverMailer($mailer);
            $this->assertNull(DemoMode::interestRecipient(), $mailer);
            $this->get('/demo/interesse')->assertNotFound();
        }
        // Senden ebenso abgewiesen (Drossel 3/Stunde zählt mit, deshalb nur einmal)
        $this->post('/demo/interesse', $this->form())->assertNotFound();
        $this->assertSame([], $this->sent());

        $this->serverMailer('demo-server');
        $this->assertSame(self::TO, DemoMode::interestRecipient());
    }
}
