<?php

namespace Tests\Feature;

use App\Support\AppVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Hinweis «Neue Version verfügbar» (#250, EduKSX-UI DS30): Die Seite nennt die laufende Version im Meta-Element
 * `registry-version`, mit denselben Werten wie `public/version.json` aus docker/entrypoint.sh.
 */
final class AppVersionTest extends TestCase
{
    use RefreshDatabase;

    public function test_version_aus_datei_und_kurzer_commit(): void
    {
        config(['registry.footer.build' => 'ABCDEF1234567890abcdef1234567890abcdef12']);

        $this->assertSame([
            'version' => trim(File::get(base_path('VERSION'))),
            'stage' => 'beta',
            'build' => 'abcdef1',
        ], AppVersion::current());
    }

    public function test_ohne_gueltigen_commit_kein_build(): void
    {
        config(['registry.footer.build' => 'main; rm -rf']);

        $this->assertNull(AppVersion::current()['build']);
    }

    public function test_seite_traegt_meta_und_platz_fuer_das_banner(): void
    {
        config(['registry.footer.build' => 'b01271e']);
        $version = trim(File::get(base_path('VERSION')));

        $html = (string) $this->withoutVite()->get('/')->assertOk()->getContent();

        $this->assertStringContainsString(
            '<meta name="registry-version" content="'.$version.'" data-stage="beta" data-build="b01271e">',
            $html,
        );
        $this->assertStringContainsString('<div id="neue-version"></div>', $html);
    }
}
