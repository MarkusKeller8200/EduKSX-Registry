<?php

namespace Tests\Feature;

use App\Mail\InvitationMail;
use Dotenv\Dotenv;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Vorlage «eine Schule, eine Instanz» (#126, KONZEPT-MANDANTEN § 4 Stufe 2): `docker/schule.env.example` setzt für
 * weitere Schulen nur die Rückseite, nicht das Sek-Formular (Entscheid 08.12.2026, Auflagen 331, 339), Produktion ohne
 * Testmodus, keine gemeinsame Datenbank, nie MAIL_MAILER=log (Auflage 290) und nichts von der Sek Bülach.
 */
final class SchoolTemplateTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, string|null> */
    private function template(): array
    {
        return Dotenv::parse((string) file_get_contents(base_path('docker/schule.env.example')));
    }

    public function test_vorlage_nur_rueckseite_ohne_sek_formular(): void
    {
        $env = $this->template();

        $this->assertSame('false', $env['REGISTRY_SCHOOL_FORM'] ?? null);
        $this->assertSame('true', $env['REGISTRY_SPECIAL_NEEDS_PAGE'] ?? null);
        $this->assertArrayHasKey('REGISTRY_SPECIAL_NEEDS_KEY', $env);
        $this->assertSame('', $env['REGISTRY_SPECIAL_NEEDS_KEY'], 'Schlüssel trägt die Betreiberin selbst ein');
    }

    public function test_vorlage_produktion_ohne_testmodus_und_ohne_gemeinsame_datenbank(): void
    {
        $env = $this->template();

        $this->assertSame('production', $env['APP_ENV'] ?? null);
        $this->assertSame('false', $env['APP_DEBUG'] ?? null);
        $this->assertSame('stabil', $env['APP_STUFE'] ?? null, 'Versionsanzeige ohne DEV-Stempel');
        $this->assertNotSame('true', $env['REGISTRY_TEST_MODE'] ?? 'false');
        $this->assertArrayNotHasKey('REGISTRY_TEST_MODE_TESTERS', $env);
        $this->assertSame('', $env['REGISTRY_TENANTS'] ?? null);
        $this->assertSame('', $env['APP_KEY'] ?? null, 'APP_KEY entsteht im eigenen Volume');
        $this->assertSame('', $env['REGISTRY_ESCOLA_WRITE_ALLOWLIST'] ?? null);
        $this->assertSame('fake', $env['REGISTRY_SIGNATURE_DRIVER'] ?? null);
        $this->assertSame('fake', $env['REGISTRY_ESCOLA_DRIVER'] ?? null);
    }

    public function test_vorlage_ohne_mail_ins_protokoll(): void
    {
        $env = $this->template();

        $this->assertArrayHasKey('MAIL_MAILER', $env);
        $this->assertNotSame('log', $env['MAIL_MAILER']);
        $this->assertSame('false', $env['EDUKSX_MAIL_ENVIRONMENT'] ?? null);
    }

    public function test_vorlage_ohne_angaben_der_sek_buelach(): void
    {
        $env = $this->template();

        $this->assertSame('', $env['REGISTRY_FORM_LOGO'] ?? null, 'gesetzt und leer: kein Logo der Sek Bülach');
        $this->assertArrayHasKey('REGISTRY_CONTACT', $env);
        foreach (['NAME', 'STREET', 'LOCALITY', 'PHONE', 'EMAIL', 'WEBSITE'] as $key) {
            // Vorgaben «Sekundarschule (Formular)» der Schule statt der Angaben von Bülach
            $this->assertArrayHasKey('REGISTRY_SCHOOL_'.$key, $env);
        }
        $this->assertArrayHasKey('EDUKSX_ORGANIZATION_ID', $env);
        $this->assertNotSame((string) config('registry.organization_id'), $env['EDUKSX_ORGANIZATION_ID']);
        foreach ($env as $name => $value) {
            $this->assertDoesNotMatchRegularExpression('/b(ü|ue)lach|markussx/i', (string) $value, $name);
        }
        $this->assertMatchesRegularExpression('/^<?[a-z0-9-]+>?$/', (string) ($env['REGISTRY_INSTANCE'] ?? ''));
    }

    public function test_mails_nennen_die_schule_aus_den_einstellungen(): void
    {
        app(Settings::class)->set([
            'school.name' => 'Sekundarschule Musterhausen', 'school.street' => 'Schulweg 1', 'school.locality' => '9999 Musterhausen',
            'school.phone' => '', 'school.email' => '', 'school.website' => '',
        ]);
        config(['registry.contact.office' => 'Schulverwaltung Musterhausen, Postfach, 9999 Musterhausen']);   // REGISTRY_CONTACT

        $text = (new InvitationMail('Erika Muster', '6a', 'Schulhaus Linde', 'https://registry.schule.example/x', '31.03.2027', '30.04.2027'))->render();

        $this->assertStringContainsString('Sekundarschule Musterhausen', $text);
        $this->assertStringNotContainsString('Bülach', $text);
        // Signatur der Sek (#315): Angaben der Schule aus den Einstellungen am Schluss
        $this->assertStringEndsWith("Freundliche Grüsse\nSchulverwaltung\nSekundarschule Musterhausen\nSchulweg 1\n9999 Musterhausen", trim($text));
    }
}
