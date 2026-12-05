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

            $this->assertMatchesRegularExpression('#<script id="eduksx-glossary" src="https://glossary\.eduksx\.ch/embed/v\d+\.\d+\.\d+/glossary\.js"#', $html, $path);
            preg_match('#<script id="eduksx-glossary" src="https://glossary\.eduksx\.ch/[^>]*>#', $html, $tag);
            $this->assertNotEmpty($tag, $path);
            $this->assertMatchesRegularExpression('/integrity="sha384-[A-Za-z0-9+\/]{64}"/', $tag[0], $path);
            $this->assertStringContainsString('crossorigin="anonymous"', $tag[0], $path);
            $this->assertStringContainsString('referrerpolicy="no-referrer"', $tag[0], $path);
            // Auflage 99: «async», nie «defer» – sonst blockiert ein hängendes Glossary den Start der Registry
            $this->assertMatchesRegularExpression('/\sasync[\s>]/', $tag[0], $path);
            $this->assertDoesNotMatchRegularExpression('/\sdefer[\s>=]/', $tag[0], $path);
            $this->assertStringContainsString('data-scope="none"', $tag[0], $path);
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

    /** Auflage 101: Die Registry meldet nie etwas an das Glossary (Melden würde den Pfad übertragen). */
    public function test_nie_melden_an_das_glossary(): void
    {
        $files = array_merge(
            glob(resource_path('views/*.blade.php')) ?: [],
            glob(resource_path('js/*.tsx')) ?: [],
            glob(resource_path('js/**/*.tsx')) ?: [],
            glob(resource_path('js/**/**/*.tsx')) ?: [],
        );
        $this->assertNotEmpty($files);
        foreach ($files as $file) {
            $content = (string) file_get_contents($file);
            $this->assertStringNotContainsString('EduksxGlossary.report', $content, $file);
            $this->assertStringNotContainsString('data-report', $content, $file);
        }
    }

    public function test_abschaltbar(): void
    {
        config(['registry.glossary.enabled' => false]);

        $html = (string) $this->withoutVite()->get('/')->assertOk()->getContent();

        $this->assertStringNotContainsString('glossary.eduksx.ch', $html);
    }
}
