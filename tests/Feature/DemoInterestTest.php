<?php

namespace Tests\Feature;

use App\Demo\DemoMailbox;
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
 * Formular «Ich habe Interesse» der Demo (#240, Auflagen 812–815): genau eine Mail an REGISTRY_DEMO_NOTIFY_TO über die
 * Server-Einstellung, ohne Antwortadresse; Angaben weder in Datenbank, Sicherheitsprotokoll, Sitzung noch Demo-Postfach;
 * Lockfeld und Drossel. Erfundene Angaben.
 */
final class DemoInterestTest extends TestCase
{
    use DemoFixtures, RefreshDatabase;

    private const TO = 'interesse@registry-entwicklung.example';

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
        $transport = Mail::mailer('array')->getSymfonyTransport();

        return $transport instanceof ArrayTransport ? array_values($transport->messages()->map(fn ($m) => $m->getOriginalMessage())->all()) : [];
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
        $this->enableDemo(['registry.demo.notify_to' => self::TO]);
        $events = DB::table('security_events')->count();
        $this->get('/demo')->assertInertia(fn ($page) => $page->where('demo.interest', true));
        $this->get('/demo/interesse')->assertOk()->assertInertia(fn ($page) => $page->component('demo/interesse')->where('sent', false)->where('messageMax', 2000));

        $this->post('/demo/interesse', $this->form())->assertRedirect('/demo/interesse/gesendet')->assertSessionHasNoErrors();
        $this->get('/demo/interesse/gesendet')->assertOk()->assertInertia(fn ($page) => $page->where('sent', true));

        $sent = $this->sent();
        $this->assertCount(1, $sent);
        $this->assertSame([self::TO], array_map(fn ($a) => $a->getAddress(), $sent[0]->getTo()));
        $this->assertSame([], $sent[0]->getReplyTo(), 'ohne Antwortadresse');
        $this->assertSame([], $sent[0]->getCc());
        $this->assertStringContainsString('ungeprüft', (string) $sent[0]->getSubject());
        $body = (string) $sent[0]->getTextBody();
        foreach (['Sekundarschule Irgendwo', 'Erika Beispiel', 'Schulleiterin', 'erika.beispiel@schule.example', '+41 00 000 00 00', 'vorgestellt bekommen', 'Angaben ungeprüft', '12 Monate'] as $part) {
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
        $this->enableDemo(['registry.demo.notify_to' => self::TO]);
        $this->prepareTemplate();
        $id = $this->startDemo();
        $this->post('/demo/interesse', $this->form())->assertRedirect('/demo/interesse/gesendet');
        $this->assertCount(1, $this->sent());
        $this->assertSame(0, $this->inSandbox($id, fn (): int => DemoMailbox::count()));
        $this->assertFalse($this->inSandbox($id, fn (): bool => DB::table('security_events')->where('details', 'like', '%Erika%')->exists()));
    }

    public function test_immer_ueber_die_server_einstellung(): void
    {
        $this->enableDemo(['registry.demo.notify_to' => self::TO]);
        // eine andere Standard-Verbindung (z. B. aus der Oberfläche) erhält die Mail nie (Auflage 470)
        config(['mail.default' => 'log']);
        $this->post('/demo/interesse', $this->form())->assertRedirect('/demo/interesse/gesendet');
        $this->assertCount(1, $this->sent());
    }

    public function test_pruefung_ohne_eingaben_in_der_sitzung(): void
    {
        $this->enableDemo(['registry.demo.notify_to' => self::TO]);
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
        $this->enableDemo(['registry.demo.notify_to' => self::TO]);
        $this->post('/demo/interesse', $this->form(['homepage' => 'https://werbung.example']))->assertRedirect('/demo/interesse/gesendet');
        $this->assertSame([], $this->sent());
    }

    public function test_drossel_drei_je_stunde(): void
    {
        $this->enableDemo(['registry.demo.notify_to' => self::TO]);
        for ($i = 0; $i < 3; $i++) {
            $this->post('/demo/interesse', $this->form())->assertRedirect('/demo/interesse/gesendet');
        }
        $this->post('/demo/interesse', $this->form())->assertStatus(429);
        $this->assertCount(3, $this->sent());
    }

    public function test_drossel_gilt_ueber_alle_spielwiesen(): void
    {
        $this->enableDemo(['registry.demo.notify_to' => self::TO]);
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
        $this->enableDemo(['registry.demo.notify_to' => self::TO]);
        app()->instance(MailRouting::SERVER, ['mail.default' => 'gibt-es-nicht']);
        $this->from('/demo/interesse')->post('/demo/interesse', $this->form())->assertRedirect('/demo/interesse')->assertSessionHasErrors('interest');
    }
}
