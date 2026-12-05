<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Abkürzungen aus dem EduKSX-Glossary hervorheben (U37): Script zur Einbindung mit fester Version und SRI-Hash, ohne
 * Referrer, auf allen Seiten; abschaltbar je Umgebung.
 */
final class GlossaryEmbedTest extends TestCase
{
    use RefreshDatabase;

    public function test_script_mit_fester_version_und_sri_auf_allen_seiten(): void
    {
        foreach (['/', '/uebertritt', '/anmelden'] as $path) {
            $html = (string) $this->withoutVite()->get($path)->assertOk()->getContent();

            $this->assertMatchesRegularExpression('#<script src="https://glossary\.eduksx\.ch/embed/v\d+\.\d+\.\d+/glossary\.js"#', $html, $path);
            preg_match('#<script src="https://glossary\.eduksx\.ch/[^>]*>#', $html, $tag);
            $this->assertNotEmpty($tag, $path);
            $this->assertMatchesRegularExpression('/integrity="sha384-[A-Za-z0-9+\/]{64}"/', $tag[0], $path);
            $this->assertStringContainsString('crossorigin="anonymous"', $tag[0], $path);
            $this->assertStringContainsString('referrerpolicy="no-referrer"', $tag[0], $path);
            $this->assertStringContainsString('data-scope="main"', $tag[0], $path);
            // keine Meldungen an das Glossary aus der Registry
            $this->assertStringNotContainsString('data-report', $tag[0], $path);
        }
    }

    public function test_nur_feste_version_nie_v1_ohne_hash(): void
    {
        $src = (string) config('registry.glossary.src');

        $this->assertMatchesRegularExpression('#^https://glossary\.eduksx\.ch/embed/v\d+\.\d+\.\d+/glossary\.js$#', $src);
        $this->assertStringStartsWith('sha384-', (string) config('registry.glossary.integrity'));
    }

    public function test_abschaltbar(): void
    {
        config(['registry.glossary.enabled' => false]);

        $html = (string) $this->withoutVite()->get('/')->assertOk()->getContent();

        $this->assertStringNotContainsString('glossary.eduksx.ch', $html);
    }
}
