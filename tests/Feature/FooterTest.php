<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Fusszeile auf allen Seiten (#93, EduKSX-UI GUIDELINE §4.1). */
final class FooterTest extends TestCase
{
    use RefreshDatabase;

    private const REPO = 'https://github.com/MarkusKeller8200/EduKSX-Registry';

    private function version(): string
    {
        return trim((string) file_get_contents(base_path('VERSION')));
    }

    public function test_fusszeile_mit_version_und_pflichtlinks(): void
    {
        config(['registry.footer.build' => '']);
        $version = $this->version();

        $this->withoutVite()->get('/')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('footer.version', $version)
            ->where('footer.versionHref', self::REPO.'/blob/v'.$version.'/CHANGELOG.md')
            ->where('footer.helpHref', '/hilfe')
            ->where('footer.privacyHref', self::REPO.'/blob/main/docs/DATENSCHUTZ.md')
            ->where('footer.legalHref', '/rechtliches')
            ->where('footer.imprintHref', '/rechtliches#impressum')
            // Quellcode der laufenden Version (AGPL-3.0 §13): ohne Commit der Tag der Version
            ->where('footer.sourceUrl', self::REPO.'/tree/v'.$version)
            ->where('footer.issuesUrl', self::REPO.'/issues/new/choose'));
    }

    public function test_stufe_als_stempel_nur_stabil_ohne_stempel_und_commit(): void
    {
        config(['registry.footer.build' => 'b01271e', 'registry.version.stage' => 'dev', 'registry.version.dev' => '0.5.0-dev.312+20261214.0800']);
        $this->withoutVite()->get('/')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('footer.version', '0.5.0-dev.312')
            ->where('footer.stage', 'dev')
            ->where('footer.build', 'b01271e')
            // DEV-Versionen haben keinen Tag: Links auf den Commit
            ->where('footer.sourceUrl', self::REPO.'/tree/b01271e'));

        config(['registry.version.stage' => 'rc']);
        $this->withoutVite()->get('/')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('footer.version', $this->version())
            ->where('footer.build', 'b01271e'));

        config(['registry.version.stage' => 'stabil', 'registry.footer.build' => '']);
        $this->withoutVite()->get('/')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('footer.version', $this->version())
            ->where('footer.build', null)
            ->where('footer.versionHref', self::REPO.'/blob/v'.$this->version().'/CHANGELOG.md'));
    }

    public function test_quellcode_zeigt_auf_den_commit_des_images(): void
    {
        config(['registry.footer.build' => '8E95F27aaaabbbbccccddddeeeeffff000011112']);

        $this->withoutVite()->get('/')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('footer.sourceUrl', self::REPO.'/tree/8e95f27aaaabbbbccccddddeeeeffff000011112')
            ->where('footer.versionHref', self::REPO.'/blob/8e95f27aaaabbbbccccddddeeeeffff000011112/CHANGELOG.md'));
    }

    public function test_ungueltiger_build_wert_faellt_auf_den_tag_zurueck(): void
    {
        config(['registry.footer.build' => 'main/../../evil']);

        $this->withoutVite()->get('/')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('footer.sourceUrl', self::REPO.'/tree/v'.$this->version()));
    }

    public function test_fehler_melden_je_umgebung(): void
    {
        config(['registry.footer.issues' => 'mailto:support@schule.example']);
        $this->withoutVite()->get('/')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('footer.issuesUrl', 'mailto:support@schule.example'));

        config(['registry.footer.issues' => '']);
        $this->withoutVite()->get('/')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('footer.issuesUrl', null));
    }

    public function test_glossary_link_nur_wenn_eingebunden(): void
    {
        config(['registry.glossary.enabled' => true, 'registry.glossary.origin' => 'https://glossary.eduksx.ch']);
        $this->withoutVite()->get('/')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('footer.links', [['label' => 'Glossary', 'href' => 'https://glossary.eduksx.ch', 'external' => true]]));

        config(['registry.glossary.enabled' => false]);
        $this->withoutVite()->get('/')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('footer.links', []));
    }

    public function test_fusszeile_auch_in_anmeldung_und_verwaltung(): void
    {
        $this->withoutVite()->get('/anmelden')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('footer.version', $this->version()));

        $this->signIn('admin');
        $this->withoutVite()->get('/admin')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('footer.version', $this->version()));
    }
}
