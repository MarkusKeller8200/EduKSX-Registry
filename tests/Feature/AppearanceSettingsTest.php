<?php

namespace Tests\Feature;

use App\Support\Appearance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Erscheinungsbild der Schule (#251, #785, KONZEPT-DESIGN §5, DS11): Die Administration legt alle Vorgaben und die
 * wählbaren Themes fest; die Seite trägt sie schon im HTML (`data-*`), die Oberfläche bekommt sie als gemeinsame Angabe.
 */
final class AppearanceSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const FACTORY = [
        'stil' => 'campus', 'moduleSymbols' => 'stil', 'theme' => 'blau', 'themes' => ['eduksx', 'blau', 'violett', 'neutral'],
        'density' => 'normal', 'align' => 'auto', 'alignInHeader' => true, 'reduceMotion' => false, 'reduceTransparency' => false,
    ];

    public function test_ohne_einstellung_gelten_die_vorgaben_ab_werk(): void
    {
        $this->assertEquals(self::FACTORY, Appearance::current());
        $this->assertHtmlAttributes('data-theme="blau" data-stil="campus"');
    }

    public function test_seite_zeigt_alle_vorgaben(): void
    {
        $this->signIn('admin');
        $this->get('/admin/einstellungen')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('groups', fn ($groups): bool => collect($groups)->contains(fn ($group): bool => $group['label'] === Appearance::GROUP
                && collect($group['settings'])->pluck('key')->all() === [
                    'appearance.style', 'appearance.module_symbols', 'appearance.theme', 'appearance.theme_blau', 'appearance.theme_violett',
                    'appearance.theme_neutral', 'appearance.density', 'appearance.align', 'appearance.align_in_header',
                    'appearance.reduce_motion', 'appearance.reduce_transparency',
                ])));
    }

    public function test_admin_aendert_alle_vorgaben(): void
    {
        $this->signIn('admin');
        $this->put('/admin/einstellungen', ['values' => [
            'appearance.style' => 'buehne',
            'appearance.module_symbols' => 'klar',
            'appearance.theme' => 'neutral',
            'appearance.density' => 'kompakt',
            'appearance.align' => 'start',
            'appearance.align_in_header' => 'false',
            'appearance.reduce_motion' => 'true',
            'appearance.reduce_transparency' => 'true',
        ]])->assertSessionHasNoErrors();

        $expected = [
            'stil' => 'buehne', 'moduleSymbols' => 'klar', 'theme' => 'neutral', 'themes' => ['eduksx', 'blau', 'violett', 'neutral'],
            'density' => 'kompakt', 'align' => 'start', 'alignInHeader' => false, 'reduceMotion' => true, 'reduceTransparency' => true,
        ];
        $this->assertEquals($expected, Appearance::current());
        $this->get('/admin/einstellungen')->assertInertia(fn (AssertableInertia $page) => $page->where('appearance', $expected));
        $this->assertHtmlAttributes('data-theme="neutral" data-stil="buehne" data-symbole="klar" data-dichte="kompakt" data-bewegung="aus" data-transparenz="aus"');
    }

    /** @eduksx/ui 0.18.0: vierter Stil «Clay», Modul-Symbole je Stil, «Campus 3D» entfällt */
    public function test_clay_waehlbar_und_campus_3d_nicht_mehr(): void
    {
        $this->signIn('admin');
        $this->put('/admin/einstellungen', ['values' => ['appearance.style' => 'clay', 'appearance.module_symbols' => 'buehne-flach']])->assertSessionHasNoErrors();
        $this->assertHtmlAttributes('data-theme="blau" data-stil="clay" data-symbole="buehne-flach"');

        $this->put('/admin/einstellungen', ['values' => ['appearance.module_symbols' => 'campus-3d']])->assertSessionHasErrors();
        $this->assertSame('buehne-flach', Appearance::current()['moduleSymbols']);
    }

    /** Grundwerte von @eduksx/ui stehen ohne Attribut */
    public function test_klassisch_und_orange_ohne_attribute(): void
    {
        $this->signIn('admin');
        $this->put('/admin/einstellungen', ['values' => ['appearance.style' => 'klassisch', 'appearance.theme' => 'eduksx']])->assertSessionHasNoErrors();

        $this->assertHtmlAttributes('');
    }

    /** Startskript von @eduksx/ui kennt nur «aus»; das zweite Skript lässt die eigene Wahl «an» vorgehen */
    public function test_eigene_wahl_geht_auch_ohne_fenster_vor(): void
    {
        $html = (string) $this->withoutVite()->get('/anmelden')->assertOk()->getContent();

        $this->assertStringContainsString("['bewegung','transparenz'].forEach", $html);
        $this->assertLessThan((int) strpos($html, '</head>'), (int) strpos($html, "removeAttribute('data-'+n)"));
    }

    public function test_admin_sperrt_themes(): void
    {
        $this->signIn('admin');
        $this->put('/admin/einstellungen', ['values' => [
            'appearance.theme' => 'violett',
            'appearance.theme_blau' => 'false',
            'appearance.theme_violett' => 'false',
        ]])->assertSessionHasNoErrors();

        // Vorgabe bleibt wählbar, auch wenn ihr Schalter aus ist; Orange immer
        $this->assertSame('violett', Appearance::current()['theme']);
        $this->assertSame(['eduksx', 'violett', 'neutral'], Appearance::current()['themes']);
    }

    public function test_unbekannte_werte_werden_abgewiesen(): void
    {
        $this->signIn('admin');

        foreach (['appearance.theme', 'appearance.style', 'appearance.module_symbols', 'appearance.density', 'appearance.align'] as $key) {
            $this->put('/admin/einstellungen', ['values' => [$key => 'rot']])->assertSessionHasErrors();
        }
        $this->assertEquals(self::FACTORY, Appearance::current());
    }

    private function assertHtmlAttributes(string $attributes): void
    {
        $html = (string) $this->withoutVite()->get('/')->assertOk()->getContent();
        $this->assertSame(1, preg_match('/<html lang="de-CH"([^>]*)>/', $html, $match));
        $this->assertSame($attributes, trim($match[1]));
    }
}
