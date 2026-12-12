<?php

namespace Tests\Feature;

use App\Support\Appearance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Themes der Schule (#251, KONZEPT-DESIGN §5, DS11): Die Administration legt Vorgabe-Theme und wählbare Themes fest;
 * die Seite trägt die Vorgabe schon im HTML (`data-theme`), die Oberfläche bekommt sie als gemeinsame Angabe.
 */
final class AppearanceSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_ohne_einstellung_standard_und_alle_themes(): void
    {
        $this->assertSame(['theme' => 'eduksx', 'themes' => ['eduksx', 'blau', 'violett', 'neutral']], Appearance::current());

        $html = (string) $this->withoutVite()->get('/')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<html lang="de-CH"\s*>/', $html);
    }

    public function test_admin_waehlt_vorgabe_und_sperrt_themes(): void
    {
        $this->signIn('admin');
        $this->get('/admin/einstellungen')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('groups', fn ($groups): bool => collect($groups)->contains(fn ($group): bool => $group['label'] === Appearance::GROUP
                && collect($group['settings'])->pluck('key')->all() === ['appearance.theme', 'appearance.theme_blau', 'appearance.theme_violett', 'appearance.theme_neutral'])));

        $this->put('/admin/einstellungen', ['values' => [
            'appearance.theme' => 'violett',
            'appearance.theme_blau' => 'false',
            'appearance.theme_violett' => 'false',
        ]])->assertSessionHasNoErrors();

        // Vorgabe bleibt wählbar, auch wenn ihr Schalter aus ist; Orange immer
        $this->assertSame(['theme' => 'violett', 'themes' => ['eduksx', 'violett', 'neutral']], Appearance::current());
        $this->get('/admin/einstellungen')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('appearance.theme', 'violett')
            ->where('appearance.themes', ['eduksx', 'violett', 'neutral']));
        $html = (string) $this->withoutVite()->get('/')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<html lang="de-CH"\s+data-theme="violett"\s*>/', $html);
    }

    public function test_unbekanntes_theme_wird_abgewiesen(): void
    {
        $this->signIn('admin');

        $this->put('/admin/einstellungen', ['values' => ['appearance.theme' => 'rot']])->assertSessionHasErrors();
        $this->assertSame('eduksx', Appearance::current()['theme']);
    }
}
