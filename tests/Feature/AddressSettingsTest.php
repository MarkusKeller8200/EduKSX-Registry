<?php

namespace Tests\Feature;

use App\Access\AccountAdministration;
use App\Models\SendingMunicipality;
use App\Support\RegistrySettings;
use App\Testing\TestMode;
use App\Transition\Access\TeacherEmailDomains;
use App\Transition\Process\SecondTalkPlanning;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/**
 * Adressen und Domains in der Oberfläche statt in der Umgebung (#320, Entscheid Markus 14.12.2026): Einstellungen
 * «Adressen und Domains», E-Mail-Domains der Lehrpersonen je Gemeinde, Übernahme bisheriger Umgebungswerte. Nur
 * erfundene Daten, Adressen unter .example.
 */
final class AddressSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_adressen_und_domains_in_den_einstellungen(): void
    {
        $this->signIn('admin');
        $this->get('/admin/einstellungen')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('groups', fn ($groups): bool => collect($groups)->contains(fn ($group): bool => $group['label'] === RegistrySettings::GROUP_ADDRESSES
                && collect($group['settings'])->pluck('key')->all() === [
                    RegistrySettings::ALLOWED_DOMAINS, RegistrySettings::SECONDARY_TEACHER_DOMAINS,
                    RegistrySettings::OFFICE_EMAIL, RegistrySettings::SCHOOL_HEAD_EMAIL,
                ])));

        $this->put('/admin/einstellungen', ['values' => [
            RegistrySettings::ALLOWED_DOMAINS => 'Schule.example, verwaltung.example',
            RegistrySettings::SECONDARY_TEACHER_DOMAINS => 'sek-lp.example',
            RegistrySettings::OFFICE_EMAIL => 'verwaltung@schule.example',
            RegistrySettings::SCHOOL_HEAD_EMAIL => 'schulleitung@schule.example',
        ]])->assertSessionHasNoErrors();

        $this->assertSame(['schule.example', 'verwaltung.example'], AccountAdministration::allowedDomains());
        $this->assertSame(['sek-lp.example'], SecondTalkPlanning::allowedDomains());
        $this->assertTrue(SecondTalkPlanning::allowsSecondaryEmail('lp@ps.sek-lp.example'));
        $this->assertSame('verwaltung@schule.example', RegistrySettings::officeEmail());
        $this->assertSame('schulleitung@schule.example', RegistrySettings::schoolHeadEmail());
        $this->assertTrue(DB::table('security_events')->where('action', 'settings.updated')->exists());
    }

    public function test_ungueltige_domains_und_fremde_funktionsadressen_abgelehnt(): void
    {
        $this->signIn('admin');
        $this->put('/admin/einstellungen', ['values' => [RegistrySettings::ALLOWED_DOMAINS => 'person@schule.example']])
            ->assertSessionHasErrors(RegistrySettings::ALLOWED_DOMAINS);
        $this->put('/admin/einstellungen', ['values' => [RegistrySettings::SECONDARY_TEACHER_DOMAINS => 'https://schule.example']])
            ->assertSessionHasErrors(RegistrySettings::SECONDARY_TEACHER_DOMAINS);

        app(Settings::class)->set([RegistrySettings::ALLOWED_DOMAINS => 'schule.example']);
        $this->put('/admin/einstellungen', ['values' => [RegistrySettings::OFFICE_EMAIL => 'verwaltung@fremd.example']])
            ->assertSessionHasErrors(RegistrySettings::OFFICE_EMAIL);
    }

    public function test_keine_freemail_und_funktionsadresse_gegen_neue_liste(): void
    {
        $this->signIn('admin');
        $this->put('/admin/einstellungen', ['values' => [RegistrySettings::ALLOWED_DOMAINS => 'schule.example, gmail.com']])
            ->assertSessionHasErrors(RegistrySettings::ALLOWED_DOMAINS);
        $this->put('/admin/einstellungen', ['values' => [RegistrySettings::SECONDARY_TEACHER_DOMAINS => 'bluewin.ch']])
            ->assertSessionHasErrors(RegistrySettings::SECONDARY_TEACHER_DOMAINS);
        // Liste und Adresse im selben Speichern: geprüft gegen die neue Liste
        $this->put('/admin/einstellungen', ['values' => [
            RegistrySettings::ALLOWED_DOMAINS => 'neu.example',
            RegistrySettings::OFFICE_EMAIL => 'verwaltung@neu.example',
        ]])->assertSessionHasNoErrors();
        $this->assertSame('verwaltung@neu.example', RegistrySettings::officeEmail());
        $event = DB::table('security_events')->where('action', 'settings.updated')->latest('id')->value('details');
        $this->assertStringContainsString('"allowed_domains_changed":true', (string) $event);
        $this->assertStringNotContainsString('neu.example', (string) $event);
    }

    public function test_ausnahme_der_testmail_endet_auch_nach_einem_fehler(): void
    {
        config(['registry.test_mode.enabled' => true, 'app.url' => 'http://localhost']);
        try {
            TestMode::withoutRedirect(fn () => throw new \RuntimeException('Versand gescheitert'));
        } catch (\RuntimeException) {
        }
        $message = (new Email)->to('klp@schule.example')->subject('Zugang');
        TestMode::redirectMessage($message);
        $this->assertSame([TestMode::MAIL_RECIPIENT], array_map(fn ($a) => $a->getAddress(), $message->getTo()));
    }

    public function test_demo_faengt_auch_die_testmail_ab(): void
    {
        config(['registry.demo.enabled' => true, 'app.url' => 'http://localhost']);
        $sent = 0;
        Event::listen(MessageSent::class, function () use (&$sent): void {
            $sent++;
        });
        TestMode::withoutRedirect(fn () => Mail::raw('Testmail.', fn ($message) => $message->to('empfang@fremd.example')->subject('Testmail')));
        $this->assertSame(0, $sent);
    }

    public function test_domains_der_lehrpersonen_je_gemeinde_erfassen(): void
    {
        $this->signIn('admin');
        $municipality = SendingMunicipality::query()->create(['name' => 'Gemeinde Beispiel']);
        $payload = fn (string $domains): array => [
            'name' => 'Gemeinde Beispiel', 'contact_email' => 'schulverwaltung@ps-beispiel.example', 'domain' => 'ps-beispiel.example',
            'teacher_email_domains' => $domains, 'contact_phone' => '', 'has_agreement' => false, 'archived' => false,
            'sort_order' => 0, 'lock_version' => $municipality->refresh()->lock_version,
        ];
        $url = '/verwaltung/schulen/'.$municipality->id;

        $this->put($url, $payload('gmail.com'))->assertSessionHasErrors('teacher_email_domains');
        $this->put($url, $payload('lp@schule.example'))->assertSessionHasErrors('teacher_email_domains');
        $this->put($url, $payload(' Schule-Beispiel.example ,lehrpersonen.example '))->assertSessionHasNoErrors();

        $municipality->refresh();
        $this->assertSame('schule-beispiel.example,lehrpersonen.example', $municipality->teacher_email_domains);
        $this->assertSame(['schule-beispiel.example', 'lehrpersonen.example', 'ps-beispiel.example'], TeacherEmailDomains::ofMunicipality($municipality));
        $this->assertTrue(DB::table('security_events')->where('action', 'municipality.teacher_domains_changed')->exists());

        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('municipality.teacher_email_domains', 'schule-beispiel.example, lehrpersonen.example')
            ->where('municipality.teacher_domains_effective', ['schule-beispiel.example', 'lehrpersonen.example', 'ps-beispiel.example']));
    }

    public function test_migration_uebernimmt_werte_aus_der_umgebung(): void
    {
        $settings = app(Settings::class);
        $settings->set(['school.phone' => '000 000 00 00']);
        // Gemeinde ohne eigene Domain erhält die bisherige Liste, Gemeinde mit Funktionsadresse nicht
        $without = SendingMunicipality::query()->create(['name' => 'Ohne Domain']);
        $with = SendingMunicipality::query()->create(['name' => 'Mit Domain']);
        $with->forceFill(['contact_email' => 'verwaltung@ps-mit.example'])->save();
        $env = [
            'REGISTRY_ALLOWED_EMAIL_DOMAINS' => 'schule.example',
            'REGISTRY_TEACHER_EMAIL_DOMAINS' => 'sek-lp.example',
            'REGISTRY_OFFICE_EMAIL' => 'verwaltung@schule.example',
            'REGISTRY_SCHOOL_HEAD_EMAIL' => 'keine-adresse',
            'REGISTRY_SCHOOL_NAME' => 'Sekundarschule Beispiel',
            'REGISTRY_SCHOOL_PHONE' => '111 111 11 11',
            'REGISTRY_SCHOOL_FORM' => 'false',
        ];
        foreach ($env as $name => $value) {
            putenv($name.'='.$value);
            $_ENV[$name] = $_SERVER[$name] = $value;
        }
        try {
            $migration = require database_path('migrations/2026_12_19_032200_move_environment_settings_to_database.php');
            $migration->up();
        } finally {
            foreach (array_keys($env) as $name) {
                putenv($name);
                unset($_ENV[$name], $_SERVER[$name]);
            }
        }
        $settings->flush();

        $this->assertSame(['schule.example'], RegistrySettings::allowedDomains());
        $this->assertSame(['sek-lp.example'], RegistrySettings::secondaryTeacherDomains());
        $this->assertSame('sek-lp.example', $without->refresh()->teacher_email_domains);
        $this->assertNull($with->refresh()->teacher_email_domains);
        $this->assertSame('verwaltung@schule.example', RegistrySettings::officeEmail());
        $this->assertSame('Sekundarschule Beispiel', $settings->string('school.name'));
        $this->assertFalse($settings->bool(RegistrySettings::SCHOOL_FORM));
        // ungültig: übersprungen; schon in der Administration geändert: bleibt
        $this->assertSame('', RegistrySettings::schoolHeadEmail());
        $this->assertSame('000 000 00 00', $settings->string('school.phone'));
    }
}
