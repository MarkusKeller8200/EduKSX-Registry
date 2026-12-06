<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Inline-Skript gegen das Aufblitzen beim Farbschema (#38, KONZEPT-ADMIN AD21, Datenschutz-Auflage 96): wörtlich
 * `colorSchemeInitScript()` aus @eduksx/ui; liest nur feste Werte aus localStorage, setzt kein Cookie und greift nie
 * auf location bzw. das URL-Fragment zu (Token #t= im Zugang der Klassenlehrperson).
 */
final class AppearanceScriptTest extends TestCase
{
    use RefreshDatabase;

    public function test_skript_steht_im_kopf_vor_titel_und_assets(): void
    {
        $html = (string) $this->withoutVite()->get('/')->assertOk()->getContent();

        $script = $this->inlineScript($html);
        $this->assertStringContainsString("localStorage.getItem('eduksx:farbschema')", $script);
        $this->assertStringContainsString("classList.toggle('dark',d)", $script);
        // @vite steht im Blade direkt nach dem Skript und vor dem Titel; im Test ohne Vite dient der Titel als Marke
        $position = strpos($html, $script);
        $this->assertNotFalse($position);
        $this->assertLessThan((int) strpos($html, '<title'), $position);
        $this->assertLessThan((int) strpos($html, '</head>'), $position);
    }

    /**
     * Gilt eine Content-Security-Policy mit script-src, muss das Inline-Skript deren Nonce tragen – sonst blockiert der
     * Browser es. Ohne script-src darf es keinen leeren Nonce tragen.
     */
    public function test_nonce_passt_zur_script_csp(): void
    {
        foreach (['/', '/uebertritt'] as $path) {
            $response = $this->withoutVite()->get($path)->assertOk();
            $html = (string) $response->getContent();
            preg_match('/<script([^>]*)>\(function\(\)\{try\{var s=localStorage/s', $html, $tag);
            $this->assertNotEmpty($tag, $path);
            $csp = (string) $response->headers->get('Content-Security-Policy');

            if (str_contains($csp, 'script-src')) {
                $this->assertMatchesRegularExpression('/nonce="([^"]+)"/', $tag[1], $path);
                preg_match('/nonce="([^"]+)"/', $tag[1], $nonce);
                $this->assertStringContainsString("'nonce-".$nonce[1]."'", $csp, $path);
            } else {
                $this->assertStringNotContainsString('nonce=""', $tag[1], $path);
            }
        }
    }

    public function test_skript_im_zugang_liest_weder_location_noch_cookie(): void
    {
        $html = (string) $this->withoutVite()->get('/uebertritt')->assertOk()->getContent();

        $script = $this->inlineScript($html);
        $this->assertStringNotContainsString('location', $script);
        $this->assertStringNotContainsString('hash', $script);
        $this->assertStringNotContainsString('cookie', $script);
        $this->assertStringNotContainsString('setItem', $script);
    }

    /**
     * Das Skript entspricht wörtlich `colorSchemeInitScript()` aus dem installierten @eduksx/ui. Ohne node_modules (z. B.
     * Job PostgreSQL) übersprungen; der Job mit `composer setup` prüft es.
     */
    public function test_skript_entspricht_eduksx_ui(): void
    {
        $bundle = base_path('node_modules/@eduksx/ui/dist/index.js');
        if (! is_file($bundle)) {
            $this->markTestSkipped('@eduksx/ui nicht installiert.');
        }
        $this->assertSame(1, preg_match('/var \w+ = "(\(function\(\)\{try\{var s=localStorage\.getItem\(\'eduksx:farbschema\'\).*?)";\n/', (string) file_get_contents($bundle), $m));

        $html = (string) $this->withoutVite()->get('/')->assertOk()->getContent();
        $this->assertSame(stripcslashes($m[1]), $this->inlineScript($html));
    }

    public function test_keine_kopfzeile_set_cookie_fuer_das_farbschema(): void
    {
        $response = $this->withoutVite()->get('/uebertritt')->assertOk();

        foreach ($response->headers->getCookies() as $cookie) {
            $this->assertNotSame('appearance', $cookie->getName());
            $this->assertStringNotContainsString('farbschema', $cookie->getName());
        }
    }

    /** Erstes Inline-Skript im Kopf (ohne src), das den Farbschema-Schlüssel liest. */
    private function inlineScript(string $html): string
    {
        preg_match_all('/<script(?![^>]*\bsrc=)[^>]*>(.*?)<\/script>/s', $html, $matches);
        foreach ($matches[1] as $body) {
            if (str_contains($body, 'eduksx:farbschema')) {
                return $body;
            }
        }
        $this->fail('Inline-Skript für das Farbschema fehlt.');
    }
}
