<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Inline-Skript gegen das Aufblitzen beim Farbschema (#38, KONZEPT-ADMIN AD21, Datenschutz-Auflage 96): liest nur den
 * festen Wert aus localStorage, setzt kein Cookie und greift nie auf location bzw. das URL-Fragment zu (Token #t= im
 * Zugang der Klassenlehrperson).
 */
final class AppearanceScriptTest extends TestCase
{
    use RefreshDatabase;

    public function test_startseite_enthaelt_skript_vor_den_assets(): void
    {
        $html = $this->withoutVite()->get('/')->assertOk()->getContent();

        $script = $this->inlineScript((string) $html);
        $this->assertStringContainsString("localStorage.getItem('eduksx:farbschema')", $script);
        $this->assertStringContainsString("classList.add('dark')", $script);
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
