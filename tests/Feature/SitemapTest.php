<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Demo\DemoMode;
use App\Models\SendingMunicipality;
use App\Models\User;
use EduKSX\Core\Http\SearchIndex;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Sitemap (#238, Regel EduKSX-Architektur#177 S1–S7): Seite für alle Angemeldeten, mit Administration auch dort im Menü; der Inhalt entsteht im Browser aus
 * den Menüdaten (Rechte wie Menü und Route). Vollständigkeit (S7): jede GET-Route mit Seite steht in der Sitemap oder in
 * der Ausnahmeliste unten.
 */
final class SitemapTest extends TestCase
{
    use RefreshDatabase;

    /** Quellen der Sitemap: Menüdaten und Liste der Seiten ohne Menüpunkt */
    private const SOURCES = [
        'resources/js/lib/sitemap.ts',
        'resources/js/lib/registry-nav.ts',
        'resources/js/lib/admin-nav.ts',
    ];

    /**
     * GET-Routen ohne eigene Seite: Weiterleitungen, Downloads, JSON und Technik. Neue Einträge nur mit Grund.
     */
    private const NOT_PAGES = [
        '/uebertritt/gespraeche/{student}/personen',
        '/testmodus/klassen/{class}/eltern',   // Erziehungsberechtigte zur Wahl im Testmodus als JSON (#804)
        // Text einer früheren Fassung als JSON (#642)
        '/admin/mail/dokumente/{key}/fassungen/{version}',
        // Kalenderabo des Terminplans für Outlook und Apple Kalender (#667)
        '/kalender/{token}.ics',
        '/eltern/termin/kalender',             // Kalenderdatei zum Gesprächstermin (#839)
        // Technik und Steckbrief; Suchmaschinen (S5/S6)
        '/robots.txt', '/sitemap.xml', '/.well-known/eduksx-module.json', '/up', '/health', '/openapi/registry-v1.json', '/storage/{path}',
        // Kennzahlen aus eduksx/core ab 0.9.0 (Core #161), keine Seite (#381); siehe CORE_ROUTES
        '/metrics',
        '/_inertia/devtools/entries', '/_inertia/devtools/entries/{id}',
        // Rechteverwaltung aus eduksx/core: nur Halt, Zuweisungen, Überprüfung und Schulpräsidium sind offen, der Rest antwortet mit 404
        // (#415, geprüft in AuditHoldPagesTest::test_uebrige_seiten_der_rechteverwaltung_bleiben_zu)
        '/verwaltung/rechte', '/verwaltung/rechte/zuordnung/{id}', '/verwaltung/rechte/inspektor',
        '/verwaltung/rechte/protokoll', '/verwaltung/rechte/plattform', '/verwaltung/rechte/rollen',
        '/verwaltung/rechte/rollen/{key}', '/verwaltung/rechte/rollen-vergeben',
        '/verwaltung/rechte/protokoll/dienste', '/verwaltung/rechte/uebergabe',
        // Verknüpfen mit EduKSX-Ident abbrechen: Weiterleitung (#430)
        '/anmelden/ident/abbrechen',
        '/notfall',   // nur für die zwei Notfallkonten, die sonst nichts erreichen (#432 R21)
        '/bestaetigen/stand', '/bestaetigen/neuer-tab',   // Stand als JSON und Weiterleitung zu EduKSX-Ident (#584)
        '/konto/zweiter-faktor/{token}', '/konto/zweiter-faktor/codes',   // nur über den Link aus der Mail (#532)
        '/anmelden/ziel',   // leitet nur weiter (#432)
        '/verwaltung/einschulungen/{round}/ze2-anfragen', '/verwaltung/einschulungen/{round}/ze2-lehrpersonen',   // leiten nur weiter (#702)
        '/anmelden/ident/noetig',   // erscheint von selbst, wenn die Anmeldung über Ident fehlt (#432)
        '/verwaltung/uebertritt-zugaenge/rueckkehr',   // Rückkehr von EduKSX-Ident, leitet nur weiter (#510)
        '/schullogo',   // Bilddatei, keine Seite (#578)
        '/titelbild/{image}',   // Bilddatei, keine Seite (#932)
        // JSON beim Öffnen einer Detailansicht, keine Seiten (#633, #634)
        '/verwaltung/klassen/{class}/kinder-ohne-klasse', '/verwaltung/klassen/{class}/lehrpersonen', '/verwaltung/klassen/{class}/lehrpersonen/{teacher}/versand',
        // Vorschau der Erinnerung an fehlende Unterschriften (JSON, #758)
        '/verwaltung/einschulungen/{round}/erinnerungen-unterschriften',
        '/verwaltung/sek-schulhaeuser/{house}/bild',   // Bilddatei, keine Seite (#720)
        '/verwaltung/schulen/{municipality}/bild',   // Bilddatei, keine Seite (#621)
        '/verwaltung/schulen/{municipality}/logo/{purpose}',   // Bilddatei, keine Seite (#812)
        '/primar/gemeinde/logo/{purpose}',   // Bilddatei, keine Seite (#812)
        '/admin/einstellungen/logo/{purpose}',   // Bilddatei, keine Seite (#812)
        // unbekannte Adresse: Seite «Seite nicht gefunden» (#308)
        '/{fallbackPlaceholder}',
        // feste Menüadressen und alte Adressen: Weiterleitung
        '/admin/uebersetzungen/{language}',   // Auswahl auf derselben Seite (#968)
        '/admin/statistik',   // seit #564 /verwaltung/statistik
        '/verwaltung/zuteilung/papier', '/verwaltung/zuteilung/scan',   // seit #707 /verwaltung/zuteilung/dokumenteneingang
        '/uebertritt/klasse',   // seit #673 /uebertritt/uebersicht
        '/verwaltung', '/verwaltung/runden/{pfad?}', '/verwaltung/einschulung/{part}', '/verwaltung/zuteilung/{part}',
        '/verwaltung/einschulungen/{round}/rekurse-wuensche',   // seit #704/#706 zwei Seiten
        '/primar/aktuell/{part}', '/admin/organisationen/{path?}', '/admin/primarschulgemeinden/{path?}',
        '/admin/einstellungen/zweiter-faktor', '/admin/mail', '/admin/mail/zweiter-faktor', '/verwaltung/escola/kinder/{student}/suche',
        '/verwaltung/escola/kinder/{student}/probelauf', '/uebertritt/kinder/{student}/unterschrift-vor-ort/code',
        // JSON für eine Seite (E-Mail-Verbindungen in den Einstellungen)
        '/admin/einstellungen/e-mail-verbindungen',
        // Rücksprung von Microsoft (#1071): leitet immer weiter
        '/admin/einstellungen/e-mail-verbindungen/microsoft/rueckkehr',
        // Downloads
        '/verwaltung/einschulungen/{round}/briefe/{key}.{format}',   // #579
        '/verwaltung/kinder/{student}/schulpflege/entscheid/{guardian}.docx',   // #740
        '/verwaltung/elternzugaenge/{access}', '/verwaltung/elternzugaenge/{access}/verlauf',   // Angaben im Fenster «Zugang ansehen» (#916)
        '/verwaltung/schulen/{municipality}/ident-organisationen',   // JSON im Fenster «Organisation in EduKSX-Ident» (#1045)
        '/verwaltung/schulen/{municipality}/vereinbarung.{format}', '/admin/mail/dokumente/{key}/vorschau.pdf',   // #585
        '/admin/betriebsvertrag/bestaetigen', '/admin/betriebsvertrag/vertrag.{format}',   // Weiterleitung und Download (#1061)
        '/admin/vorabkontrolle/bestaetigen', '/admin/vorabkontrolle/vorabkontrolle.{format}',   // ebenso (#1070)
        '/verwaltung/vorlagen/{template}', '/uebertritt/vorlagen/{template}', '/demo/beispieldateien/{file}',
        '/demo/postfach/{mail}/anhang/{index}', '/uebertritt/terminfenster/kalender/belegt',
        // JSON zum Korrigieren und Vergleichen im Import (#627)
        '/verwaltung/importe/{run}/vorschau/zeilen/{row}', '/primar/importe/{run}/vorschau/zeilen/{row}',
    ];

    /** Ausnahmen für Routen aus eduksx/core, die erst eine neuere Core-Version mitbringt (#381); fehlen sie, ist das kein veralteter Eintrag */
    private const CORE_ROUTES = ['/metrics'];

    /** Menüpunkte, die noch folgen (`ready: false`), ohne Route */
    private const PLANNED = ['/admin/servicekonten'];

    public function test_gast_wird_zur_anmeldung_geleitet(): void
    {
        $this->get('/sitemap')->assertRedirect('/anmelden');
    }

    public function test_angemeldete_sehen_die_seite(): void
    {
        foreach (['admin', 'reader', 'secretariat'] as $role) {
            $this->signIn($role);
            $this->get('/sitemap')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
                ->component('sitemap')
                ->has('auth.can'));
        }
    }

    public function test_schulverwaltung_primar_sieht_die_seite(): void
    {
        $municipality = SendingMunicipality::factory()->create(['name' => 'Primarschule Beispielhausen']);
        $office = User::factory()->withTwoFactor()->make(['email' => 'p.meier@beispielhausen.example', 'role' => 'primary_office']);
        $office->forceFill(['sending_municipality_id' => $municipality->id])->save();
        $this->actingAs($office)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);

        $this->get('/sitemap')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('sitemap')
            ->where('auth.can', fn ($can): bool => ($can['transition_rounds.read'] ?? null) === false));
    }

    public function test_ausserhalb_der_produktion_sperrt_robots_alles(): void
    {
        $this->get('/robots.txt')->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->assertSee("Disallow: /\n", false)
            ->assertDontSee('Sitemap:', false);
        $this->get('/sitemap.xml')->assertNotFound();
        $this->get('/info')->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_in_produktion_nur_oeffentliche_seiten(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');
        config(['app.url' => 'https://registry.schule.example']);

        $this->get('/robots.txt')->assertOk()
            ->assertSee('Allow: /info/eltern$', false)
            ->assertSee('Sitemap: https://registry.schule.example/sitemap.xml', false);

        $xml = $this->get('/sitemap.xml')->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->getContent();
        $this->assertSame(1, preg_match_all('#<loc>https://registry\.schule\.example/</loc>#', (string) $xml));
        $this->assertStringContainsString('<loc>https://registry.schule.example/info/schritte</loc>', (string) $xml);
        // nie: angemeldete Seiten, Zugänge mit Link oder Code, Anmeldung, Sitemap für Angemeldete
        foreach (['/verwaltung', '/admin', '/primar', '/uebertritt', '/eltern', '/anmelden', '/demo', '/sitemap<', '/info/verwaltung', '/info/lehrpersonen/details'] as $path) {
            $this->assertStringNotContainsString('registry.schule.example'.$path, (string) $xml);
        }

        $this->get('/info/eltern')->assertSee('<meta name="robots" content="index, follow">', false)->assertHeaderMissing('X-Robots-Tag');
        // Adressen mit Parametern und alle übrigen Seiten bleiben draussen
        foreach (['/info/eltern?quelle=mail', '/anmelden'] as $path) {
            $this->get($path)->assertSee('<meta name="robots" content="noindex, nofollow">', false)->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        }
    }

    public function test_die_demo_bleibt_gesperrt(): void
    {
        config(['app.url' => 'https://demo.schule.example']);
        foreach (DemoMode::ENVIRONMENTS as $environment) {
            $this->app->detectEnvironment(fn (): string => $environment);
            $this->assertFalse(SearchIndex::enabled(), $environment);
        }
    }

    public function test_in_produktion_abschaltbar_ueber_die_einstellungen(): void
    {
        $this->signIn('admin');
        $this->get('/admin/einstellungen')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('groups', fn ($groups): bool => collect($groups)->contains(fn ($group): bool => $group['label'] === 'Suchmaschinen'
                && collect($group['settings'])->contains('key', 'search_index.enabled'))));
        $this->put('/admin/einstellungen', ['values' => ['search_index.enabled' => 'false']])->assertSessionHasNoErrors();
        auth()->logout();
        $this->app->detectEnvironment(fn (): string => 'production');
        config(['app.url' => 'https://registry.schule.example']);   // sonst sperrt schon die Adresse

        $this->get('/robots.txt')->assertSee("Disallow: /\n", false);
        $this->get('/sitemap.xml')->assertNotFound();
    }

    public function test_jede_seite_steht_in_der_sitemap(): void
    {
        $source = implode("\n", array_map(
            fn (string $file): string => (string) file_get_contents(base_path($file)),
            self::SOURCES,
        ));
        // `${ROUND}` in sitemap.ts steht für die Einschulung
        $source = str_replace('${ROUND}', '/verwaltung/einschulungen/{round}', $source);

        $missing = [];
        /** @var Route $route */
        foreach (RouteFacade::getRoutes()->getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true)) {
                continue;
            }
            $uri = $route->uri() === '/' ? '/' : '/'.$route->uri();
            if (in_array($uri, self::NOT_PAGES, true) || preg_match('/\.(pdf|csv|xlsx)$/', $uri) === 1) {
                continue;
            }
            if (! str_contains($source, "'".$uri."'") && ! str_contains($source, '`'.$uri.'`')) {
                $missing[] = $uri;
            }
        }

        $this->assertSame([], $missing, 'Seiten fehlen in resources/js/lib/sitemap.ts (oder als Ausnahme in diesem Test)');
    }

    /**
     * Gegenrichtung zu oben: jede Adresse in den Quellen der Sitemap gibt es als Route (bzw. als Anfang einer Route, wie
     * die Aliase im Menü). Veraltete Einträge fallen so auf. Ausnahmen: geplante Menüpunkte und Demo-Routen (nur im
     * Demo-Modus registriert).
     */
    public function test_jeder_eintrag_der_sitemap_hat_eine_route(): void
    {
        $source = implode("\n", array_map(
            fn (string $file): string => (string) file_get_contents(base_path($file)),
            self::SOURCES,
        ));
        $source = str_replace('${ROUND}', '/verwaltung/einschulungen/{round}', $source);
        preg_match_all("#['`](/[^'`\\s]*)['`]#", $source, $found);

        $routes = array_values(array_map(
            fn (Route $route): string => $route->uri() === '/' ? '/' : '/'.$route->uri(),
            array_filter(
                RouteFacade::getRoutes()->getRoutes(),
                fn (Route $route): bool => in_array('GET', $route->methods(), true),
            ),
        ));
        // Platzhalter (Route und Sitemap) wie ein Wert behandeln
        $sample = fn (string $uri): string => (string) preg_replace('/\{[^}]+\}/', 'x', $uri);

        $stale = [];
        foreach (array_unique($found[1]) as $path) {
            if (in_array($path, self::PLANNED, true) || str_starts_with($path, '/demo')) {
                continue;
            }
            $probe = $sample($path);
            $hit = false;
            foreach ($routes as $uri) {
                $pattern = '#^'.preg_replace('/\\\{[^}]+\\\}/', '[^/]+', preg_quote($uri, '#')).'$#';
                // ganze Route oder Anfang einer Route (Alias wie /verwaltung/klassen für /verwaltung/klassen/{class})
                if (preg_match($pattern, $probe) === 1 || str_starts_with($sample($uri), $probe.'/')) {
                    $hit = true;
                    break;
                }
            }
            if (! $hit) {
                $stale[] = $path;
            }
        }

        $this->assertSame([], $stale, 'Einträge ohne Route in resources/js/lib/sitemap.ts bzw. den Menüdaten');
    }

    public function test_ausnahmen_gibt_es_noch(): void
    {
        $uris = array_map(
            fn (Route $route): string => '/'.ltrim($route->uri(), '/'),
            RouteFacade::getRoutes()->getRoutes(),
        );
        // Ausnahmen, die es nicht mehr gibt, aus der Liste entfernen (Demo-Routen fehlen ohne Demo-Modus)
        $stale = array_values(array_filter(
            self::NOT_PAGES,
            fn (string $uri): bool => ! in_array($uri, $uris, true) && ! in_array($uri, self::CORE_ROUTES, true) && ! str_starts_with($uri, '/demo/') && ! str_starts_with($uri, '/_inertia/'),
        ));

        $this->assertSame([], $stale);
    }
}
