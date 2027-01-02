<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\PrivacyNotice;
use App\Support\RegistrySettings;
use App\Support\ReleaseNotes;
use App\Transition\SubjectAccess\SubjectAccessTexts;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Pflichtseiten eines Moduls (#397, EduKSX-Architektur MV8 W1 bis W12). */
final class PublicPagesTest extends TestCase
{
    use RefreshDatabase;

    private const PAGES = ['/versionen' => 'versionen', '/datenschutz' => 'datenschutz', '/impressum' => 'impressum', '/api/docs' => 'api-docs',
        '/entwickler' => 'entwickler', '/ki-hinweise' => 'ki-hinweise'];

    public function test_alle_seiten_ohne_anmeldung_lesbar_und_ohne_personen(): void
    {
        $user = User::factory()->create(['name' => 'Beliebig Muster', 'email' => 'beliebig@schule.example']);
        foreach (self::PAGES as $path => $component) {
            $response = $this->withoutVite()->get($path)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component($component)->where('auth', null));
            $this->assertStringNotContainsString($user->email, (string) $response->getContent(), $path);
        }
    }

    public function test_versionen_nur_veroeffentlichte_mit_hinweisen_ohne_betrieb(): void
    {
        $releases = ReleaseNotes::all();
        $this->assertSame(trim((string) file_get_contents(base_path('VERSION'))), $releases[0]['version']);
        foreach ($releases as $release) {
            $this->assertNotEmpty($release['notes'], '«In Kürze» fehlt im CHANGELOG.md für '.$release['version']);
            foreach ($release['notes'] as $note) {
                $this->assertDoesNotMatchRegularExpression('/#\d|`|\*\*|Vor dem Update/u', $note, $release['version']);
            }
        }
    }

    public function test_datenschutz_kennt_jede_kategorie_der_auskunft(): void
    {
        $shown = array_merge(...array_map('array_keys', array_values(PrivacyNotice::GROUPS)));
        $this->assertEqualsCanonicalizing(SubjectAccessTexts::keys(), [...$shown, ...array_keys(PrivacyNotice::SAME)]);
        $this->withoutVite()->get('/datenschutz')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('notice.groups.0.items.0.label', 'Name, Geburtsdatum, Klasse und Schulhaus')
            ->where('notice.groups.0.items.0.retention', SubjectAccessTexts::for('master')['retention'])
            ->where('notice.staff', ['teacher_months' => 3, 'log_days' => 365, 'log_years' => 5])
            ->missing('school.requests_address'));
    }

    /**
     * Eltern sehen Version und Datum der ausführlichen Fassung (#924). Schlägt der Test fehl, hat sich ihr Text geändert: PrivacyNotice::VERSION
     * und UPDATED anpassen, die Kurzfassung `eltern/datenschutz.tsx` prüfen, danach den Fingerabdruck übernehmen.
     */
    public function test_datenschutz_neuer_inhalt_braucht_neue_version(): void
    {
        // ganze Seite ohne Kommentare, Klassen und Umbrüche; eine reine Codeänderung schlägt auch an, dann nur den Fingerabdruck übernehmen
        $page = (string) file_get_contents(resource_path('js/pages/datenschutz.tsx'));
        $texts = (string) preg_replace(['#/\*.*?\*/#s', '/\sclassName="[^"]*"/', '/\s+/u'], ['', '', ' '], $page);
        $this->assertStringContainsString('Senden Sie keine AHV-Nummern', $texts);
        $content = [$texts, array_diff_key(PrivacyNotice::props(), array_flip(['edition', 'contact', 'school_url', 'glossary']))];

        $this->assertSame(['3.0', '2027-01-02', '9693d700df69d8b3'],
            [PrivacyNotice::VERSION, PrivacyNotice::UPDATED, substr(hash('sha256', (string) json_encode($content)), 0, 16)]);
        $this->withoutVite()->get('/datenschutz')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('notice.edition', ['version' => PrivacyNotice::VERSION, 'updated' => PrivacyNotice::UPDATED]));
    }

    public function test_beigezogene_dritte_bleiben_nicht_oeffentlich(): void
    {
        app(Settings::class)->set([RegistrySettings::PROCESSORS => 'Muster Hosting AG, Betrieb, Schweiz']);
        foreach (array_keys(self::PAGES) as $path) {
            $this->assertStringNotContainsString('Muster Hosting', (string) $this->withoutVite()->get($path)->getContent());
        }
    }

    public function test_impressum_aus_den_einstellungen(): void
    {
        app(Settings::class)->set(['school.name' => 'Sekundarschule Musterhausen', RegistrySettings::PRIVACY_CONTACT => 'datenschutz@schule.example']);
        $this->withoutVite()->get('/impressum')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('school.name', 'Sekundarschule Musterhausen')->where('privacyContact', 'datenschutz@schule.example')->missing('school.requests_address'));
        $this->withoutVite()->get('/datenschutz')->assertInertia(fn (AssertableInertia $page) => $page->where('notice.contact', 'datenschutz@schule.example'));
    }

    public function test_api_beschreibung_als_entwurf_mit_allen_operationen(): void
    {
        /** @var array{paths: array<string, array<string, mixed>>} $spec */
        $spec = json_decode((string) file_get_contents(base_path('openapi/registry-v1.json')), true);
        $count = 0;
        foreach ($spec['paths'] as $item) {
            $count += count(array_intersect(array_keys($item), ['get', 'post', 'put', 'patch', 'delete']));
        }
        $this->withoutVite()->get('/api/docs')->assertInertia(fn (AssertableInertia $page) => $page->where('api.draft', true)
            ->where('api.groups', fn ($groups): bool => collect($groups)->sum(fn (array $g): int => count($g['operations'])) === $count));
    }

    public function test_fusszeile_mit_allen_pflichtlinks_und_abschaltbaren_adressen(): void
    {
        $this->withoutVite()->get('/')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('footer.versionHref', '/versionen')->where('footer.privacyHref', '/datenschutz')->where('footer.imprintHref', '/impressum')
            ->where('footer.apiHref', '/api/docs')->where('footer.developerHref', '/entwickler')->where('footer.aiHref', '/ki-hinweise')
            ->where('footer.dataLicense', 'Daten nicht freigegeben')->where('footer.sponsorUrl', 'https://ko-fi.com/markussxch')
            ->where('footer.pagesUrl', 'https://markuskeller8200.github.io/EduKSX-Registry/'));
        config(['registry.footer.pages' => '', 'registry.footer.sponsor' => '']);
        $this->withoutVite()->get('/')->assertInertia(fn (AssertableInertia $page) => $page->where('footer.pagesUrl', null)->where('footer.sponsorUrl', null));
    }
}
