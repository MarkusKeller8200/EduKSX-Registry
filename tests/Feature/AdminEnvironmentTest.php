<?php

namespace Tests\Feature;

use App\Support\EnvironmentVariables;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Administration › Einstellungen › Umgebungsvariablen (#311, KONZEPT-ADMIN AD12, Auflagen 1160–1169). Nur erfundene
 * Werte; jede gesetzte Variable wird am Ende wieder entfernt.
 */
final class AdminEnvironmentTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Vorherige Werte aus $_SERVER und $_ENV.
     *
     * @var array<string, array{0: mixed, 1: mixed}>
     */
    private array $previous = [];

    /** Wie eine Variable der Umgebung (die Env-Quelle liest $_SERVER und $_ENV); tearDown stellt den alten Stand her. */
    private function setEnv(string $name, string $value): void
    {
        $this->previous[$name] ??= [$_SERVER[$name] ?? null, $_ENV[$name] ?? null];
        $_SERVER[$name] = $value;
        $_ENV[$name] = $value;
    }

    protected function tearDown(): void
    {
        foreach ($this->previous as $name => [$server, $env]) {
            if ($server === null) {
                unset($_SERVER[$name]);
            } else {
                $_SERVER[$name] = $server;
            }
            if ($env === null) {
                unset($_ENV[$name]);
            } else {
                $_ENV[$name] = $env;
            }
        }
        parent::tearDown();
    }

    /** @return array<string, mixed> */
    private function row(string $name): array
    {
        $row = collect(EnvironmentVariables::all())->firstWhere('name', $name);
        $this->assertIsArray($row, $name);

        return $row;
    }

    public function test_nur_admin_mit_frischem_zweitem_faktor_und_nie_in_produktion(): void
    {
        $this->signIn('reader');
        $this->get('/admin/entwickler/umgebung')->assertForbidden();

        $this->signIn('admin');
        $this->get('/admin/entwickler/umgebung')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/einstellungen/umgebung')
            ->has('variables')
            ->where('environment', 'testing'))
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertDatabaseHas('security_events', ['action' => 'developer.environment_viewed']);

        // Bestätigung älter als die Frist → zuerst zweiter Faktor
        $this->travel(11)->minutes();
        $this->get('/admin/entwickler/umgebung')->assertRedirect(route('admin.step-up'));

        $this->app->detectEnvironment(fn (): string => 'production');
        $this->get('/admin/entwickler/umgebung')->assertForbidden();
    }

    public function test_bekannte_variablen_mit_beschreibung_und_vorgabe(): void
    {
        $names = array_column(EnvironmentVariables::all(), 'name');
        foreach (['APP_KEY', 'APP_STUFE', 'DB_PASSWORD', 'MAIL_MAILER', 'REGISTRY_DEMO', 'REGISTRY_TEST_MODE'] as $name) {
            $this->assertContains($name, $names);
        }
        $this->assertNotContains('PATH', $names);
        // auch verschachtelt bzw. über mehrere Zeilen in config/*.php
        $this->assertContains('SESSION_COOKIE', $names);
        $this->assertContains('REGISTRY_EVENTS_SOURCE', $names);

        $stufe = $this->row('APP_STUFE');
        $this->assertStringContainsString('Versionsanzeige', (string) $stufe['description']);
        $this->assertSame('.env.example', $stufe['sources'][0]);
        $this->assertSame('APP', $stufe['group']);
    }

    public function test_geheimnisse_nie_im_klartext(): void
    {
        $this->setEnv('APP_KEY', 'base64:ERFUNDENerfundenERFUNDENerfundenERFUNDEN=');
        $this->setEnv('DB_USERNAME', 'nutzer-erfunden');
        $this->setEnv('LOG_SLACK_WEBHOOK_URL', 'https://hooks.slack.example/services/T0/B0/webhook-erfunden');
        $this->setEnv('REGISTRY_ZUSATZ_PASS', 'pass-erfunden');
        $this->setEnv('REDIS_URL', 'redis://:ab/slash-erfunden@cache.example:6379');
        $this->setEnv('REGISTRY_ISSUES_URL', 'https://issues.example/neu?token=query-erfunden&art=fehler');
        $this->setEnv('DB_PASSWORD', 'erfunden-geheim-123');
        $this->setEnv('DEEPSIGN_WEBHOOK_SECRET', 'whsec-erfunden');
        $this->setEnv('ESCOLA_CONNECTOR_API_KEY', 'key-erfunden');
        $this->setEnv('REGISTRY_DEMO_CODE', 'demo-code-erfunden');
        $this->setEnv('REGISTRY_EVENTS_TARGET_URL', 'https://nutzer:pw-erfunden@connect.example/hook');

        foreach (['DB_PASSWORD', 'DB_USERNAME', 'DEEPSIGN_WEBHOOK_SECRET', 'ESCOLA_CONNECTOR_API_KEY', 'REGISTRY_DEMO_CODE', 'APP_KEY', 'LOG_SLACK_WEBHOOK_URL', 'REGISTRY_ZUSATZ_PASS'] as $name) {
            $row = $this->row($name);
            $this->assertNull($row['value'], $name);
            $this->assertSame('geheim', $row['hidden'], $name);
        }
        $this->assertSame('https://•••@connect.example/hook', $this->row('REGISTRY_EVENTS_TARGET_URL')['value']);
        $this->assertNull($this->row('REDIS_URL')['value']);
        $this->assertSame('geheim', $this->row('REDIS_URL')['hidden']);
        $this->setEnv('DB_URL', 'pgsql://u:ab;semi-erfunden@db.example/x');
        $this->assertSame('pgsql://•••@db.example/x', $this->row('DB_URL')['value']);
        foreach (['pgsql://u:ab,komma-erfunden@db.example:5432/x', 'pgsql://u:ab leer-erfunden@db.example/x'] as $url) {
            $this->setEnv('DB_URL', $url);
            $this->assertNull($this->row('DB_URL')['value'], $url);
        }
        $this->setEnv('DB_URL', 'pgsql://u:p@db.example:5432/registry');
        $this->assertSame('pgsql://•••@db.example:5432/registry', $this->row('DB_URL')['value']);
        $this->assertSame('https://issues.example/neu?token=•••&art=•••', $this->row('REGISTRY_ISSUES_URL')['value']);

        $this->signIn('admin');
        $json = json_encode($this->get('/admin/entwickler/umgebung')->viewData('page'));
        $secrets = ['erfunden-geheim-123', 'whsec-erfunden', 'key-erfunden', 'demo-code-erfunden', 'pw-erfunden', 'nutzer:', 'ERFUNDENerfunden',
            'nutzer-erfunden', 'webhook-erfunden', 'pass-erfunden', 'slash-erfunden', ':ab/', 'query-erfunden', (string) config('app.key')];
        // Schlüssel aus phpunit.xml bzw. der CI-Umgebung
        foreach (['REGISTRY_SPECIAL_NEEDS_KEY', 'REGISTRY_SPECIAL_DETAILS_KEY'] as $name) {
            $value = $_SERVER[$name] ?? $_ENV[$name] ?? getenv($name);
            if (is_string($value) && $value !== '') {
                $secrets[] = $value;
            }
        }
        foreach ($secrets as $secret) {
            $this->assertStringNotContainsString($secret, (string) $json);
        }
    }

    public function test_personenadressen_verborgen_funktionsadressen_sichtbar(): void
    {
        $this->setEnv('REGISTRY_TEST_MODE_TESTERS', 'anna.muster@schule.example,ben@schule.example');
        $this->setEnv('REGISTRY_OFFICE_EMAIL', 'sekretariat@schule.example');
        $this->setEnv('REGISTRY_DEMO_CONTACT', 'Anna Muster, Beispielweg 1');

        $this->setEnv('REGISTRY_ESCOLA_FOLDER_ERFUNDEN', 'Kontakt ben.beispiel@schule.example');

        $this->assertNull($this->row('REGISTRY_TEST_MODE_TESTERS')['value']);
        $this->assertSame('person', $this->row('REGISTRY_TEST_MODE_TESTERS')['hidden']);
        $this->assertSame('Kontakt •••@schule.example', $this->row('REGISTRY_ESCOLA_FOLDER_ERFUNDEN')['value']);
        $this->assertSame('sekretariat@schule.example', $this->row('REGISTRY_OFFICE_EMAIL')['value']);
        $this->assertNull($this->row('REGISTRY_DEMO_CONTACT')['value']);
        $this->assertSame('person', $this->row('REGISTRY_DEMO_CONTACT')['hidden']);
    }

    public function test_herkunft_gesetzt_leer_vorgabe(): void
    {
        $this->setEnv('REGISTRY_DEMO_LINK', '');
        $this->setEnv('REGISTRY_ZUSATZ_ERFUNDEN', 'wert');

        $this->assertSame('leer', $this->row('REGISTRY_DEMO_LINK')['state']);
        $extra = $this->row('REGISTRY_ZUSATZ_ERFUNDEN');
        $this->assertSame('gesetzt', $extra['state']);
        $this->assertSame('wert', $extra['value']);
        $this->assertSame(['nur gesetzt'], $extra['sources']);
    }
}
