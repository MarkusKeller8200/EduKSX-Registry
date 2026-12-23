<?php

namespace Tests\Feature;

use App\Support\AppVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Laufende Version nach dem Core-Schema (Stufe dev | beta | rc | stabil je Umgebung) und Hinweis «Neue Version
 * verfügbar» (#250, EduKSX-UI DS30): Die Seite nennt die laufende Version im Meta-Element `registry-version`, mit
 * denselben Werten wie `public/version.json` aus docker/entrypoint.sh.
 */
final class AppVersionTest extends TestCase
{
    use RefreshDatabase;

    public function test_ohne_stufe_gilt_dev_mit_version_aus_datei_und_kurzer_commit(): void
    {
        config(['registry.footer.build' => 'ABCDEF1234567890abcdef1234567890abcdef12', 'registry.version.stage' => '', 'registry.version.dev' => '']);

        $this->assertSame([
            'version' => trim(File::get(base_path('VERSION'))),
            'stage' => 'dev',
            'build' => 'abcdef1',
        ], AppVersion::current());
    }

    public function test_dev_zeigt_die_kuenftige_version_ohne_build_info(): void
    {
        config(['registry.version.stage' => 'dev', 'registry.version.dev' => '0.5.0-dev.312+20261214.0800']);

        $this->assertSame('0.5.0-dev.312', AppVersion::current()['version']);
        $this->assertSame('dev', AppVersion::current()['stage']);
    }

    public function test_ungueltige_dev_version_und_stufe_fallen_zurueck(): void
    {
        config(['registry.version.stage' => 'PROD"><script>', 'registry.version.dev' => '1.0.0"><b>']);

        $this->assertSame(['version' => trim(File::get(base_path('VERSION'))), 'stage' => 'dev'], array_slice(AppVersion::current(), 0, 2));
    }

    public function test_test_und_prod_zeigen_die_finale_version_aus_der_datei(): void
    {
        File::shouldReceive('get')->with(base_path('VERSION'))->andReturn("0.4.0\n");
        config(['registry.version.dev' => '0.5.0-dev.312']);

        foreach (['beta', 'rc', 'stabil'] as $stage) {
            config(['registry.version.stage' => strtoupper($stage)]);
            $this->assertSame(['version' => '0.4.0', 'stage' => $stage], array_slice(AppVersion::current(), 0, 2));
        }
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function vorabversionen(): iterable
    {
        yield 'beta als stabil' => ['0.5.0-beta.2', 'stabil', 'beta'];
        yield 'rc als beta' => ['0.5.0-rc.1', 'beta', 'rc'];
        yield 'beta als rc' => ['0.5.0-beta.1', 'rc', 'beta'];
        yield 'alpha als stabil' => ['0.5.0-alpha.1', 'stabil', 'dev'];
        yield 'rc mit Build-Info' => ['0.5.0-rc.2+20261214', 'stabil', 'rc'];
    }

    #[DataProvider('vorabversionen')]
    public function test_vorabversion_bestimmt_den_stempel_und_laeuft_nie_als_stabil(string $file, string $stage, string $expected): void
    {
        File::shouldReceive('get')->with(base_path('VERSION'))->andReturn($file."\n");
        config(['registry.version.stage' => $stage]);

        $this->assertSame(['version' => $file, 'stage' => $expected], array_slice(AppVersion::current(), 0, 2));
    }

    public function test_ohne_gueltigen_commit_kein_build(): void
    {
        config(['registry.footer.build' => 'main; rm -rf']);

        $this->assertNull(AppVersion::current()['build']);
    }

    public function test_seite_traegt_meta_und_platz_fuer_das_banner(): void
    {
        config(['registry.footer.build' => 'b01271e', 'registry.version.stage' => 'beta']);
        $version = trim(File::get(base_path('VERSION')));

        $html = (string) $this->withoutVite()->get('/')->assertOk()->getContent();

        $this->assertStringContainsString(
            '<meta name="registry-version" content="'.$version.'" data-stage="beta" data-build="b01271e">',
            $html,
        );
        $this->assertStringContainsString('<div id="neue-version"></div>', $html);
    }

    /** `APP_ENV=prod` ist Betrieb wie im Core (EduKSX-Core #463), nie eine Testumgebung. */
    public function test_prod_gilt_als_production(): void
    {
        $before = getenv('APP_ENV');
        try {
            foreach (['prod' => 'production', 'production' => 'production', 'staging' => 'staging'] as $value => $expected) {
                putenv('APP_ENV='.$value);
                $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = $value;
                $this->assertSame($expected, (require config_path('app.php'))['env']);
            }
        } finally {
            putenv('APP_ENV='.$before);
            $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = $before;
        }
        $this->assertStringContainsString("if [ \"\${APP_ENV:-}\" = \"prod\" ]; then\n    export APP_ENV=production", File::get(base_path('docker/entrypoint.sh')));
    }
}
