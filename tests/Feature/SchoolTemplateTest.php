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

        // seit #320 in der Oberfläche (Administration › Einstellungen › Übertrittsformular), nicht mehr in der Vorlage
        $this->assertArrayNotHasKey('REGISTRY_SCHOOL_FORM', $env);
        $this->assertArrayNotHasKey('REGISTRY_SPECIAL_NEEDS_PAGE', $env);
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

    /** #333: Betrieb mit Personendaten auf PostgreSQL; das Passwort trägt die Betreiberin selbst ein. */
    public function test_vorlage_nutzt_postgresql_mit_leerem_passwort(): void
    {
        $env = $this->template();

        $this->assertStringContainsString('compose.postgres.yaml', (string) ($env['COMPOSE_FILE'] ?? ''));
        $this->assertSame('', $env['DB_PASSWORD'] ?? null);
        $this->assertArrayNotHasKey('DB_CONNECTION', $env, 'setzt die Compose-Datei');
        $compose = (string) file_get_contents(base_path('docker/compose.postgres.yaml'));
        $this->assertStringContainsString('image: postgres:18', $compose);
        $this->assertStringNotContainsString('ports:', $compose, 'kein Port nach aussen');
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
        $this->assertArrayNotHasKey('REGISTRY_CONTACT', $env, 'ersetzt durch REGISTRY_SCHOOL_* (#314)');
        // seit #320 nur in der Oberfläche: keine Umgebungsvariablen mehr für Angaben und Adressen der Schule
        foreach (['NAME', 'OFFICE', 'STREET', 'LOCALITY', 'PHONE', 'EMAIL', 'WEBSITE', 'HEAD_EMAIL'] as $key) {
            $this->assertArrayNotHasKey('REGISTRY_SCHOOL_'.$key, $env);
        }
        foreach (['REGISTRY_ALLOWED_EMAIL_DOMAINS', 'REGISTRY_TEACHER_EMAIL_DOMAINS', 'REGISTRY_OFFICE_EMAIL'] as $name) {
            $this->assertArrayNotHasKey($name, $env);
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
            'school.name' => 'Sekundarschule Musterhausen', 'school.street' => 'Postfach', 'school.locality' => '9999 Musterhausen',
            'school.phone' => '', 'school.email' => '', 'school.website' => '',
        ]);

        // Textfassung (render() liefert seit #579 die HTML-Fassung derselben Vorlage)
        $content = (new InvitationMail('Erika Muster', '6a', 'Schulhaus Linde', 'https://registry.schule.example/x', '31.03.2027', '30.04.2027'))->content();
        $text = view((string) $content->text, $content->with)->render();

        $this->assertStringContainsString('Sekundarschule Musterhausen', $text);
        // Kontaktzeile aus «Kontakt und Anschrift Sekundarschule» (#314, früher REGISTRY_CONTACT)
        $this->assertStringContainsString('Schulverwaltung Sekundarschule Musterhausen, Postfach, 9999 Musterhausen', $text);
        $this->assertStringNotContainsString('Bülach', $text);
        // Signatur der Sek (#315): Angaben der Schule aus den Einstellungen am Schluss
        $this->assertStringEndsWith("Freundliche Grüsse\nSchulverwaltung\nSekundarschule Musterhausen\nPostfach\n9999 Musterhausen", trim($text));
    }
}
