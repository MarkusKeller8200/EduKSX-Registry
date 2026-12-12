<?php

namespace Tests\Concerns;

use App\Demo\DemoMode;
use App\Demo\DemoSandbox;
use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;

/**
 * Demo-Instanz für Tests (#240): Demo-Modus auf localhost, eigene Ablage im Temp-Ordner, Vorlage mit festem Seed (einmal
 * je Testklasse gebaut, dann kopiert) und Einstieg in eine Spielwiese. Nur erfundene Daten.
 */
trait DemoFixtures
{
    private static ?string $demoTemplateCopy = null;

    protected string $demoRoot = '';

    /** @param array<string, mixed> $config */
    protected function enableDemo(array $config = []): void
    {
        $this->demoRoot = sys_get_temp_dir().'/registry-demo-test-'.bin2hex(random_bytes(6));
        config([
            'registry.demo.enabled' => true,
            'registry.demo.code' => '',
            'registry.demo.notify_to' => '',
            'registry.demo.contact' => '',
            'registry.demo.storage' => $this->demoRoot,
            'app.url' => 'http://localhost',
            ...$config,
        ]);
        DemoMode::applyConfig();
        $root = $this->demoRoot;
        $this->beforeApplicationDestroyed(function () use ($root): void {
            DemoSandbox::deactivate();
            File::deleteDirectory($root);
        });
    }

    /** Vorlage bereitstellen: einmal je Testklasse mit festem Seed bauen, danach nur kopieren. */
    protected function prepareTemplate(): void
    {
        if (self::$demoTemplateCopy === null || ! is_file(self::$demoTemplateCopy)) {
            DemoSandbox::buildTemplate(4711, 20);
            self::$demoTemplateCopy = sys_get_temp_dir().'/registry-demo-vorlage-'.getmypid().'-'.bin2hex(random_bytes(4)).'.sqlite';
            copy(DemoSandbox::templatePath(), self::$demoTemplateCopy);
            register_shutdown_function(fn () => @unlink((string) self::$demoTemplateCopy));

            return;
        }
        File::ensureDirectoryExists($this->demoRoot);
        copy(self::$demoTemplateCopy, DemoSandbox::templatePath());
    }

    /** Demo starten (ohne Code); gibt die Kennung der Spielwiese aus der Sitzung zurück. */
    protected function startDemo(): string
    {
        $this->post('/demo')->assertRedirect()->assertSessionHasNoErrors();
        $id = session(DemoSandbox::SESSION_KEY);
        $this->assertIsString($id);

        return $id;
    }

    /** Zweiter Besuch: Sitzung und Anmeldung des ersten vergessen. */
    protected function newVisitor(): void
    {
        Auth::forgetGuards();
        $this->app['session']->flush();
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    protected function inSandbox(string $id, Closure $callback): mixed
    {
        DemoSandbox::activate($id);
        try {
            return $callback();
        } finally {
            DemoSandbox::deactivate();
        }
    }
}
