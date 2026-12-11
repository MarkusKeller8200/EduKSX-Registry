<?php

namespace Tests\Feature;

use App\Transition\Form\OverlayPdf;
use Tests\TestCase;

/**
 * TCPDF 7 (#174): Vorlagen und Logo auch aus dem Arbeitsordner public/ lesbar (wie im Web-Betrieb), Lesepfade eng
 * gefasst, kein Netzzugriff. Erfundene Werte.
 */
final class TemplatePdfTest extends TestCase
{
    public function test_vorlagen_und_logo_aus_dem_web_arbeitsordner(): void
    {
        $cwd = (string) getcwd();
        chdir(public_path());
        try {
            foreach (['sek-buelach-formular', 'sek-buelach-rueckseite', 'ze1', 'ze2'] as $name) {
                $layout = OverlayPdf::layout($name);
                $values = [];
                foreach ($layout['fields'] as $key => $field) {
                    $values[$key] = $field['type'] === 'image' ? base_path('resources/vorlagen/logo_sek_buelach.png') : 'Muster';
                }
                $this->assertStringStartsWith('%PDF-', (new OverlayPdf)->render($layout, $values), $name);
            }
        } finally {
            chdir($cwd);
        }
    }

    public function test_lesepfade_eng_und_kein_netz(): void
    {
        new OverlayPdf()->fitLine(['type' => 'text', 'x' => 0, 'y' => 0, 'w' => 50], 'Muster');
        $this->assertSame([], defined('K_ALLOWED_HOSTS') ? constant('K_ALLOWED_HOSTS') : [], 'TCPDF darf keine Adressen aus dem Netz laden.');
        $this->assertTrue(defined('K_ALLOWED_PATHS'));
        $paths = (array) constant('K_ALLOWED_PATHS');
        $this->assertContains(resource_path('vorlagen'), $paths);
        $this->assertContains(resource_path('forms'), $paths);
        foreach ($paths as $path) {
            $this->assertNotSame(rtrim(base_path(), '/'), rtrim((string) $path, '/'));
            $this->assertNotSame(rtrim(storage_path(), '/'), rtrim((string) $path, '/'));
        }
    }
}
